<?php

namespace App\Http\Controllers;

use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeSheet;
use App\Models\Term;
use App\Notifications\Notice;
use App\Support\AuditLogger;
use App\Support\GradeScale;
use App\Support\Notify;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Grades: the teacher fills in a class's grade sheet (midterm and final, 1.00–5.00 or a percentage, or INC / DRP)
 * and submits it; the registrar (or an administrator) approves it, which makes the grades official and visible to
 * the students, or returns it with a note. An approved sheet is changed only by returning it with a reason.
 */
class GradeController extends Controller
{
    /** Teachers: their classes and where each grade sheet stands. Registrar and administrator: every class. */
    public function index(Request $request)
    {
        $request->validate(['term' => ['nullable', 'integer'], 'status' => ['nullable', 'string', 'max:20'], 'search' => ['nullable', 'string', 'max:100']]);
        $user = $request->user();
        $isTeacher = $user->role === 'teacher';

        $terms = Term::with('academicYear')->orderByDesc('start_date')->get();
        $termId = $request->integer('term') ?: Term::current()?->id ?? $terms->first()?->id;
        $status = $request->input('status', $isTeacher ? '' : GradeSheet::SUBMITTED);

        $classes = ClassOffering::with(['subject', 'teacher', 'program', 'gradeSheet.reviewer'])
            ->withCount(['enrollments as enrolled_count' => fn ($q) => $q->where('status', Enrollment::STATUS_ENROLLED)])
            ->where('term_id', $termId)
            ->where('status', '!=', ClassOffering::STATUS_CANCELLED)
            ->when($isTeacher, fn ($q) => $q->where('teacher_id', $user->id))
            ->whereHas('enrollments', fn ($q) => $q->where('status', Enrollment::STATUS_ENROLLED))
            ->orderBy('class_code')->get();

        $classes->each(fn ($class) => $class->setRelation('term', $terms->firstWhere('id', $class->term_id)));

        // Search: class code, subject code or title, teacher, or block section (e.g. "BSIT 1-A").
        $search = trim((string) $request->input('search'));
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $classes = $classes->filter(fn ($class) => collect([$class->class_code, $class->subject?->code, $class->subject?->title, $class->teacher?->name, $class->block_label])
                ->contains(fn ($text) => $text !== null && str_contains(mb_strtolower((string) $text), $needle)))->values();
        }
        $counts = $classes->countBy(fn ($class) => $class->gradeSheet?->status ?? GradeSheet::DRAFT);
        $counts['late'] = $classes->filter(fn ($class) => \App\Services\GradeDeadline::isLate($class))->count();
        $dueOn = $terms->firstWhere('id', (int) $termId)?->grades_due_on;

        if ($status === 'late') {
            $classes = $classes->filter(fn ($class) => \App\Services\GradeDeadline::isLate($class))->values();
        } elseif ($status !== '' && array_key_exists($status, GradeSheet::LABELS)) {
            $classes = $classes->filter(fn ($class) => ($class->gradeSheet?->status ?? GradeSheet::DRAFT) === $status)->values();
        } else {
            $status = '';
        }

        return view('grades.index', compact('terms', 'termId', 'classes', 'counts', 'status', 'isTeacher', 'dueOn', 'search'));
    }

    /** One class's grade sheet. The teacher edits it while it is a draft or returned; everyone else reads it. */
    public function show(Request $request, ClassOffering $classOffering)
    {
        Gate::authorize('view', $classOffering);
        $classOffering->load(['subject', 'teacher', 'term.academicYear', 'program', 'gradeSheet.submitter', 'gradeSheet.reviewer']);

        $sheet = $classOffering->gradeSheet ?? new GradeSheet(['status' => GradeSheet::DRAFT]);
        $rows = $this->rows($classOffering);
        $user = $request->user();

        // Each student's attendance in this class: those over the absence limit are flagged (DRP is suggested).
        $rules = \App\Services\AttendanceStats::rules();
        $raw = DB::table('attendance_records as r')->join('attendance_sessions as s', 's.id', '=', 'r.attendance_session_id')
            ->where('s.class_offering_id', $classOffering->id)->whereIn('r.student_id', $rows->pluck('student_id'))
            ->select('r.student_id', 'r.status', DB::raw('count(*) as total'))->groupBy('r.student_id', 'r.status')->get()
            ->groupBy('student_id');
        $attendance = $rows->mapWithKeys(function ($e) use ($raw, $rules) {
            $counts = \App\Services\AttendanceStats::counts(($raw->get($e->student_id) ?? collect())->pluck('total', 'status')->all());

            return [$e->id => [
                'absent' => $counts['absent'],
                'rate' => \App\Services\AttendanceStats::absenceRate($counts, $rules),
                'flagged' => \App\Services\AttendanceStats::isFlagged($counts, $rules),
            ]];
        });

        return view('grades.show', [
            'class' => $classOffering,
            'sheet' => $sheet,
            'rows' => $rows,
            'attendance' => $attendance,
            'threshold' => $rules['threshold'],
            'canEdit' => (int) $classOffering->teacher_id === (int) $user->id && $sheet->isEditable(),
            'canReview' => in_array($user->role, ['admin', 'registrar'], true),
            'summary' => $this->summary($rows),
        ]);
    }

    /** Save the teacher's grades as a draft, or save and submit them to the registrar. */
    public function save(Request $request, ClassOffering $classOffering)
    {
        Gate::authorize('view', $classOffering);
        abort_unless((int) $classOffering->teacher_id === (int) $request->user()->id, 403);

        $sheet = GradeSheet::firstOrNew(['class_offering_id' => $classOffering->id], ['status' => GradeSheet::DRAFT]);
        if (! $sheet->isEditable()) {
            return back()->with('error', 'These grades were already submitted. The registrar can return them to you if something needs to change.');
        }

        $request->validate(['grades' => ['nullable', 'array'], 'action' => ['nullable', 'in:save,submit']]);
        $submit = $request->input('action') === 'submit';
        $input = (array) $request->input('grades', []);

        $enrollments = $classOffering->enrollments()->with('student')->where('status', Enrollment::STATUS_ENROLLED)->get();
        $parsed = [];
        $errors = [];

        foreach ($enrollments as $enrollment) {
            $row = (array) ($input[$enrollment->id] ?? []);
            $special = strtoupper(trim((string) ($row['special'] ?? '')));
            $special = array_key_exists($special, GradeScale::SPECIALS) ? $special : null;
            $values = [];

            foreach (['midterm', 'final'] as $field) {
                $value = GradeScale::parse($row[$field] ?? null);
                if ($value === false) {
                    $errors["grades.{$enrollment->id}.{$field}"] = "{$enrollment->student->full_name}: the {$field} grade must be 1.00 to 3.00 in steps of .25, 5.00, or a percentage (e.g. 88).";
                    $value = null;
                }
                $values[$field] = $value;
            }

            if ($submit && ! $special && ($values['midterm'] === null || $values['final'] === null)) {
                $errors["grades.{$enrollment->id}.final"] ??= "{$enrollment->student->full_name} needs a midterm and a final grade, or INC / DRP.";
            }

            $parsed[$enrollment->id] = [
                'midterm' => $values['midterm'],
                'final' => $values['final'],
                'special' => $special,
                'rating' => $special ? null : GradeScale::rating($values['midterm'], $values['final']),
            ];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        if ($submit && $enrollments->isEmpty()) {
            return back()->with('error', 'This class has no enrolled students to grade.');
        }

        DB::transaction(function () use ($parsed, $sheet, $classOffering, $submit, $request) {
            foreach ($parsed as $enrollmentId => $values) {
                Grade::updateOrCreate(['enrollment_id' => $enrollmentId], $values);
            }

            $sheet->fill($submit
                ? ['status' => GradeSheet::SUBMITTED, 'submitted_by' => $request->user()->id, 'submitted_at' => now()]
                : ['status' => $sheet->status ?: GradeSheet::DRAFT]);
            $sheet->save();

            AuditLogger::log($submit ? 'grades.submitted' : 'grades.saved', $sheet,
                ($submit ? 'Submitted' : 'Saved') . " grades of {$classOffering->class_code} ({$classOffering->subject->code}) for " . count($parsed) . ' ' . str('student')->plural(count($parsed)));
        });

        return redirect()->route('grades.show', $classOffering)->with('success', $submit
            ? "Grades submitted. The registrar's office will review and approve them."
            : 'Grades saved as a draft. Submit them when every student has a midterm and a final grade.');
    }

    /** Registrar / administrator: the grades become official; students see them and prerequisites count them. */
    public function approve(Request $request, GradeSheet $gradeSheet)
    {
        if ($gradeSheet->status !== GradeSheet::SUBMITTED) {
            return back()->with('warning', 'Only submitted grades can be approved.');
        }

        $gradeSheet->update(['status' => GradeSheet::APPROVED, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'return_note' => null]);
        $class = $gradeSheet->classOffering()->with('subject')->first();
        AuditLogger::log('grades.approved', $gradeSheet, "Approved grades of {$class->class_code} ({$class->subject->code})");

        return back()->with('success', "Grades of {$class->subject->code} approved. They are now official and the students can see them.");
    }

    /**
     * Send the grades back to the teacher with a note. Works on submitted grades and on approved ones (to correct
     * an official grade); either way a reason is required and logged.
     */
    public function returnToTeacher(Request $request, GradeSheet $gradeSheet)
    {
        $data = $request->validate(['return_note' => ['required', 'string', 'max:255']],
            ['return_note.required' => 'Say what the teacher needs to change.']);

        if (! in_array($gradeSheet->status, [GradeSheet::SUBMITTED, GradeSheet::APPROVED], true)) {
            return back()->with('warning', 'These grades are already with the teacher.');
        }

        $wasApproved = $gradeSheet->status === GradeSheet::APPROVED;
        $gradeSheet->update(['status' => GradeSheet::RETURNED, 'reviewed_by' => $request->user()->id, 'reviewed_at' => now(), 'return_note' => trim($data['return_note'])]);
        $class = $gradeSheet->classOffering()->with(['subject', 'teacher'])->first();
        AuditLogger::log($wasApproved ? 'grades.reopened' : 'grades.returned', $gradeSheet,
            ($wasApproved ? 'Reopened approved' : 'Returned') . " grades of {$class->class_code} ({$class->subject->code}): {$gradeSheet->return_note}");

        if ($class->teacher) {
            Notify::user($class->teacher, new Notice(
                "Grades of {$class->subject->code} were returned to you",
                ["The registrar's office returned the grades of {$class->subject->code} · {$class->subject->title} ({$class->class_code}).",
                    "Note: {$gradeSheet->return_note}", 'Correct them and submit them again.'],
                'Open the grade sheet', route('grades.show', $class),
            ));
        }

        return back()->with('success', 'Grades returned to the teacher with your note.');
    }

    /** Enrolled students of the class, by name, each with their grade (or a blank one). */
    private function rows(ClassOffering $class): Collection
    {
        return $class->enrollments()->with(['student.program', 'grade'])
            ->where('status', Enrollment::STATUS_ENROLLED)->get()
            ->sortBy(fn ($e) => mb_strtolower($e->student->last_name . ' ' . $e->student->first_name))->values()
            ->each(fn ($e) => $e->setRelation('grade', $e->grade ?? new Grade(['enrollment_id' => $e->id])));
    }

    /** @return array{students: int, graded: int, passed: int, failed: int, inc: int, drp: int} */
    private function summary(Collection $rows): array
    {
        $grades = $rows->map->grade;

        return [
            'students' => $rows->count(),
            'graded' => $grades->filter->isComplete()->count(),
            'passed' => $grades->filter->passed()->count(),
            'failed' => $grades->filter(fn ($g) => $g->special === null && $g->rating !== null && ! $g->passed())->count(),
            'inc' => $grades->where('special', GradeScale::INC)->count(),
            'drp' => $grades->where('special', GradeScale::DRP)->count(),
        ];
    }
}
