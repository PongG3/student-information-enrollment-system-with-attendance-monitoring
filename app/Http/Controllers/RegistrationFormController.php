<?php

namespace App\Http\Controllers;

use App\Models\ClassMeeting;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\Term;
use App\Services\ScheduleChecker;
use App\Support\AuditLogger;
use App\Support\SchoolBranding;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/**
 * The Certificate of Registration (study load): one term's officially enrolled classes for a student, with
 * schedule, room, teacher and units, as a printable PDF. Only "enrolled" classes appear; pending and approved
 * requests are not yet official. Below them, the assessment of fees for the term and when it is due.
 */
class RegistrationFormController extends Controller
{
    /** Registrar / administrator: any student's form. */
    public function staff(Request $request, Student $student)
    {
        return $this->make($request, $student, route('students.show', $student));
    }

    /** A student: their own form only (the record comes from the signed-in account). */
    public function mine(Request $request)
    {
        $student = $request->attributes->get('student') ?? Student::where('user_id', $request->user()->id)->firstOrFail();

        return $this->make($request, $student, route('student.schedule'));
    }

    private function make(Request $request, Student $student, string $back)
    {
        $request->validate(['term' => ['nullable', 'integer']]);

        $term = $this->term($student, $request->integer('term') ?: null);
        if (! $term) {
            return redirect($back)->with('error', 'There is no term with enrolled classes for a registration form yet.');
        }

        $enrollments = Enrollment::with(['classOffering.subject', 'classOffering.teacher', 'classOffering.meetings', 'classOffering.program'])
            ->where('student_id', $student->id)
            ->where('status', Enrollment::STATUS_ENROLLED)
            ->whereHas('classOffering', fn ($q) => $q->where('term_id', $term->id))
            ->get()
            ->sortBy(fn ($e) => $e->classOffering->subject->code)->values();

        if ($enrollments->isEmpty()) {
            return redirect($back)->with('error', "No officially enrolled classes in {$term->name} · {$term->academicYear->name}, so there is no registration form yet.");
        }

        // Lecture / laboratory units and hours as in the student's own curriculum (else the subject's own).
        $entries = \Illuminate\Support\Facades\DB::table('program_subject')->where('program_id', $student->program_id)
            ->whereIn('subject_id', $enrollments->pluck('classOffering.subject_id'))->get()->keyBy('subject_id');

        $rows = $enrollments->map(function (Enrollment $enrollment) use ($entries) {
            $class = $enrollment->classOffering;
            $subject = $class->subject;
            $entry = $entries->get($subject->id);
            $meetings = $class->meetings->sortBy(['day_of_week', 'start_time'])->values();
            $lec = (float) ($entry?->lec_units ?? $subject->lec_units);
            $lab = (float) ($entry?->lab_units ?? $subject->lab_units);

            return [
                'code' => $class->class_code,
                'subject' => $subject->code,
                'title' => $subject->title,
                'units' => (float) $subject->units,
                'lec' => $lec,
                'lab' => $lab,
                'hours' => (int) ($entry?->lec_hours ?? $subject->lec_hours) + (int) ($entry?->lab_hours ?? $subject->lab_hours),
                'block' => $class->block_label,
                'section' => $class->section,
                // One line per meeting: "Mon 8:00 AM–9:30 AM".
                'times' => $meetings->map(fn (ClassMeeting $m) => substr(ClassMeeting::DAYS[$m->day_of_week], 0, 3) . ' ' . ScheduleChecker::time($m->start_time) . '–' . ScheduleChecker::time($m->end_time))->all(),
                'rooms' => $meetings->map(fn (ClassMeeting $m) => $m->room ?: 'TBA')->all(),
                'teacher' => $class->teacher?->name ?? 'TBA',
            ];
        });

        $student->loadMissing('program');
        // Validation: who made the enrollment official and when (the latest class enrolled), and a number for the form.
        $last = $enrollments->sortBy('enrolled_at')->last();
        $last->loadMissing('reviewer');
        $data = [
            'student' => $student,
            'term' => $term,
            'rows' => $rows,
            'totalUnits' => $rows->sum('units'),
            'totalHours' => $rows->sum('hours'),
            // The fees of the term (assessment, payments, the two dues), as on the Statement of Account.
            'account' => \App\Services\Assessment::for($student, $term),
            'enrolledOn' => $enrollments->min('enrolled_at'),
            'validatedOn' => $last->enrolled_at,
            'validatedBy' => $last->reviewer?->name ?? 'Registrar',
            'validationNo' => str_pad((string) $enrollments->min('id'), 4, '0', STR_PAD_LEFT),
            'semester' => $this->semesterLabel($term->name),
            'contact' => trim((string) \App\Models\Setting::get('registrar_contact', '')),
            'copy' => $request->user()->role === 'student' ? 'STUDENT COPY' : 'REGISTRAR COPY',
            'school' => SchoolBranding::hasRealName() ? SchoolBranding::name() : 'SIES Campus Portal',
            'address' => SchoolBranding::address(),
            'logo' => SchoolBranding::logoDataUri(),
            'generatedAt' => now(),
            'generatedBy' => $request->user()->name,
        ];

        AuditLogger::log('student.registration_form', $student,
            "Registration form of {$student->full_name} ({$student->student_number}) for {$term->name} · {$term->academicYear->name} printed by {$request->user()->name}");

        return Pdf::loadView('registration.form', $data)->setPaper('a4')
            ->download('registration-form-' . $student->student_number . '-' . str($term->academicYear->name . ' ' . $term->name)->slug() . '.pdf');
    }

    /** "1st Semester" → FIRST, "2nd Semester" → SECOND, "Mid-Year" / "Summer" → MID-YEAR; otherwise the name. */
    private function semesterLabel(string $name): string
    {
        $n = strtolower($name);

        return match (true) {
            str_contains($n, '1st') || str_contains($n, 'first') => 'FIRST',
            str_contains($n, '2nd') || str_contains($n, 'second') => 'SECOND',
            str_contains($n, 'mid') || str_contains($n, 'summer') => 'MID-YEAR',
            default => mb_strtoupper($name),
        };
    }

    /** The chosen term, else the current one, else the latest term in which the student was enrolled. */
    private function term(Student $student, ?int $termId): ?Term
    {
        if ($termId) {
            return Term::with('academicYear')->find($termId);
        }

        $current = Term::with('academicYear')->where('is_current', true)->first();
        $hasCurrent = $current && Enrollment::where('student_id', $student->id)->where('status', Enrollment::STATUS_ENROLLED)
            ->whereHas('classOffering', fn ($q) => $q->where('term_id', $current->id))->exists();

        return $hasCurrent ? $current : Term::with('academicYear')
            ->whereHas('classOfferings.enrollments', fn ($q) => $q->where('student_id', $student->id)->where('status', Enrollment::STATUS_ENROLLED))
            ->orderByDesc('start_date')->first() ?? $current;
    }
}
