<?php

namespace App\Http\Controllers;

use App\Exceptions\EnrollmentRuleException;
use App\Models\AttendanceRecord;
use App\Models\ClassOffering;
use App\Models\DropReport;
use App\Models\Enrollment;
use App\Notifications\Notice;
use App\Services\AttendanceStats;
use App\Services\EnrollmentWorkflow;
use App\Support\AuditLogger;
use App\Support\Notify;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Drop reports: a teacher reports that an enrolled student is dropping their class; the registrar (or an
 * administrator) confirms it, which drops the enrollment, or declines it, which leaves the student enrolled.
 */
class DropReportController extends Controller
{
    /** The teacher (or an administrator) reports a student of the class. */
    public function store(Request $request, ClassOffering $classOffering)
    {
        Gate::authorize('view', $classOffering);
        $user = $request->user();
        abort_unless($user->role === 'admin' || (int) $classOffering->teacher_id === (int) $user->id, 403);

        $data = $request->validate([
            'enrollment_id' => ['required', 'integer'],
            'drop_reason' => ['required', Rule::in(DropReport::REASONS)],
            'drop_note' => ['nullable', 'string', 'max:255'],
        ], [
            'drop_reason.required' => 'Choose why the student is dropping.',
        ]);

        $enrollment = Enrollment::with('student')->where('class_offering_id', $classOffering->id)
            ->where('status', Enrollment::STATUS_ENROLLED)->find($data['enrollment_id']);
        if (! $enrollment) {
            return back()->with('error', 'That student is not enrolled in this class.');
        }
        if (DropReport::where('enrollment_id', $enrollment->id)->where('status', DropReport::PENDING)->exists()) {
            return back()->with('warning', "{$enrollment->student->full_name} was already reported. The registrar's office will decide.");
        }

        $report = DropReport::create([
            'enrollment_id' => $enrollment->id, 'reported_by' => $user->id, 'status' => DropReport::PENDING,
            'reason' => $data['drop_reason'], 'note' => trim((string) ($data['drop_note'] ?? '')) ?: null,
        ]);
        AuditLogger::log('drop.reported', $report, "Reported {$enrollment->student->student_number} as dropping {$classOffering->class_code}: {$report->summary()}");

        return back()->with('success', "Reported. The registrar's office will confirm the drop of {$enrollment->student->full_name}.");
    }

    /** The registrar's list: reports waiting for a decision, and the latest decided ones. */
    public function index()
    {
        $waiting = DropReport::waiting()
            ->with(['enrollment.student.program', 'enrollment.classOffering.subject', 'enrollment.classOffering.term', 'reporter'])
            ->oldest()->get();

        // Each student's attendance in that class, to judge the report.
        $rules = AttendanceStats::rules();
        $attendance = $waiting->mapWithKeys(function (DropReport $report) use ($rules) {
            $raw = AttendanceRecord::where('student_id', $report->enrollment->student_id)
                ->whereHas('session', fn ($q) => $q->where('class_offering_id', $report->enrollment->class_offering_id))
                ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all();
            $counts = AttendanceStats::counts($raw);

            return [$report->id => ['counts' => $counts, 'percentage' => AttendanceStats::percentage($counts, $rules)]];
        });

        return view('drop-reports.index', [
            'waiting' => $waiting,
            'attendance' => $attendance,
            'decided' => DropReport::whereIn('status', [DropReport::CONFIRMED, DropReport::DECLINED])
                ->with(['enrollment.student', 'enrollment.classOffering.subject', 'reporter', 'decider'])
                ->latest('decided_at')->limit(15)->get(),
        ]);
    }

    public function confirm(Request $request, DropReport $dropReport)
    {
        return $this->confirmMany($request->merge(['reports' => [$dropReport->id]]));
    }

    /** Confirm one or several reports: each enrollment is dropped, and the student is emailed. */
    public function confirmMany(Request $request)
    {
        $data = $request->validate(['reports' => ['required', 'array', 'min:1', 'max:200'], 'reports.*' => ['integer']],
            ['reports.required' => 'Tick at least one report first.']);

        $reports = DropReport::waiting()->with(['enrollment.student', 'enrollment.classOffering.subject', 'reporter'])
            ->whereIn('id', $data['reports'])->get();
        $user = $request->user();

        try {
            DB::transaction(function () use ($reports, $user) {
                foreach ($reports as $report) {
                    EnrollmentWorkflow::cancel($report->enrollment, $user,
                        "Dropped: {$report->summary()} (reported by {$report->reporter->name})");
                    $report->update(['status' => DropReport::CONFIRMED, 'decided_by' => $user->id, 'decided_at' => now()]);
                    AuditLogger::log('drop.confirmed', $report, "Confirmed drop of {$report->enrollment->student->student_number} from {$report->enrollment->classOffering->class_code}");
                }
            });
        } catch (EnrollmentRuleException $e) {
            return back()->withErrors(['drop' => $e->messages]);
        }

        // One email per student, listing every class dropped.
        foreach ($reports->groupBy(fn ($r) => $r->enrollment->student_id) as $group) {
            $student = $group->first()->enrollment->student;
            Notify::student($student, new Notice(
                'You were dropped from ' . trans_choice('{1}a class|[2,*]:count classes', $group->count()),
                array_merge(["After your teacher's report, the registrar's office dropped you from:"],
                    $group->map(fn ($r) => '- ' . $r->enrollment->classOffering->subject->code . ' · ' . $r->enrollment->classOffering->subject->title . " ({$r->reason})")->all(),
                    ['If this is a mistake, please contact the registrar\'s office.']),
                'View my enrollments', route('student.enrollments'),
            ));
        }

        $n = $reports->count();

        return back()->with($n ? 'success' : 'warning', $n
            ? trans_choice('{1}Drop confirmed. The student was emailed.|[2,*]:count drops confirmed. The students were emailed.', $n)
            : 'Those reports were already decided.');
    }

    /** Decline: the student stays enrolled; the teacher sees it was declined (with the note). */
    public function decline(Request $request, DropReport $dropReport)
    {
        $data = $request->validate(['decision_note' => ['nullable', 'string', 'max:255']]);
        abort_unless($dropReport->status === DropReport::PENDING, 404);

        $dropReport->update([
            'status' => DropReport::DECLINED, 'decided_by' => $request->user()->id, 'decided_at' => now(),
            'decision_note' => trim((string) ($data['decision_note'] ?? '')) ?: null,
        ]);
        $dropReport->load('enrollment.student', 'enrollment.classOffering');
        AuditLogger::log('drop.declined', $dropReport, "Declined drop report for {$dropReport->enrollment->student->student_number} in {$dropReport->enrollment->classOffering->class_code}"
            . ($dropReport->decision_note ? ": {$dropReport->decision_note}" : ''));

        return back()->with('success', 'Report declined. The student stays enrolled.');
    }
}
