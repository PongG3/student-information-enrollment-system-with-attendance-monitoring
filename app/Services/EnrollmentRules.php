<?php

namespace App\Services;

use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\Requirement;
use App\Models\Setting;
use App\Models\Student;
use App\Models\StudentRequirement;
use Illuminate\Support\Collection;

/**
 * The rules a student must pass to ask for, or be approved for, a class.
 * Every check returns readable messages; an empty list means "allowed".
 */
class EnrollmentRules
{
    /**
     * Facts about the student in one term, loaded once and reused for many classes.
     *
     * @return array{holding: Collection, requested: Collection, units: float, maxUnits: float, unverified: string[]}
     */
    public static function context(Student $student, int $termId, ?int $ignoreEnrollmentId = null): array
    {
        $rows = Enrollment::with(['classOffering.subject', 'classOffering.meetings'])
            ->where('student_id', $student->id)
            ->whereIn('status', [Enrollment::STATUS_PENDING, Enrollment::STATUS_APPROVED, Enrollment::STATUS_ENROLLED])
            ->when($ignoreEnrollmentId, fn ($q) => $q->where('id', '!=', $ignoreEnrollmentId))
            ->whereHas('classOffering', fn ($q) => $q->where('term_id', $termId))
            ->get();

        $holding = $rows->whereIn('status', [Enrollment::STATUS_APPROVED, Enrollment::STATUS_ENROLLED])
            ->map(fn ($row) => $row->classOffering)->values();

        // Subjects the student has completed: officially enrolled in a class of a term that began before this one,
        // and not failed. Once the registrar approves a class's grades, only a passing grade (1.00–3.00) counts;
        // 5.00, INC and DRP do not. Before the grades are approved the subject still counts, so enrollment for the
        // next term can start while grades are being finished.
        $termStart = \App\Models\Term::whereKey($termId)->value('start_date');
        $earlier = Enrollment::where('student_id', $student->id)
            ->where('status', Enrollment::STATUS_ENROLLED)
            ->whereHas('classOffering.term', fn ($q) => $q->where('start_date', '<', $termStart))
            ->with(['classOffering:id,subject_id', 'classOffering.gradeSheet:id,class_offering_id,status', 'grade'])->get();
        $official = fn ($row) => $row->hasOfficialGrade();
        $completed = $earlier->toBase()
            ->filter(fn ($row) => ! $official($row) || $row->grade->passed())
            ->map(fn ($row) => (int) $row->classOffering->subject_id)->unique()->values()->all();
        $failed = $earlier->toBase()->filter(fn ($row) => $official($row) && ! $row->grade->passed())
            ->map(fn ($row) => (int) $row->classOffering->subject_id)->unique()->diff($completed)->values()->all();
        // Subjects already passed with an official grade: not taken again (subject id => grade).
        $passed = $earlier->toBase()->filter(fn ($row) => $official($row) && $row->grade->passed())
            ->mapWithKeys(fn ($row) => [(int) $row->classOffering->subject_id => $row->grade->mark()])->all();

        // Subjects credited from another school (transferees) also count as completed.
        $credited = \App\Models\CreditedSubject::where('student_id', $student->id)->pluck('school', 'subject_id')->all();
        $completed = array_values(array_unique(array_merge($completed, array_map('intval', array_keys($credited)))));

        $verified = StudentRequirement::where('student_id', $student->id)
            ->where('status', StudentRequirement::STATUS_VERIFIED)
            ->pluck('requirement_id')->all();

        return [
            'holding' => $holding,
            'requested' => $rows->map(fn ($row) => $row->classOffering)->values(),
            'units' => (float) $holding->sum(fn ($class) => (float) $class->subject->units),
            'maxUnits' => (float) Setting::get('max_units_per_term', '24'),
            'completed' => $completed,
            'failed' => $failed,      // subjects not passed (official 5.00, INC or DRP)
            'passed' => $passed,      // subject id => official passing grade
            'credited' => $credited,   // subject id => school
            'unverified' => Requirement::where('is_active', true)->where('is_required', true)
                ->whereNotIn('id', $verified ?: [0])->orderBy('name')->pluck('name')->all(),
        ];
    }

    /** Convenience wrapper that builds its own context. */
    public static function check(Student $student, ClassOffering $class, bool $forApproval = false, ?Enrollment $ignore = null): array
    {
        return self::problems($student, $class, self::context($student, $class->term_id, $ignore?->id), $forApproval);
    }

    /**
     * @param  Collection<int, ClassOffering>|null  $extra  other classes chosen in the same request
     * @return string[]
     */
    public static function problems(Student $student, ClassOffering $class, array $context, bool $forApproval = false, ?Collection $extra = null): array
    {
        $class->loadMissing(['term', 'subject.programs', 'subject.prerequisites', 'meetings']);
        $extra = ($extra ?? collect())->reject(fn ($other) => $other->id === $class->id)->values();
        $problems = [];

        if ($student->trashed() || $student->status !== Student::STATUS_ACTIVE) {
            $problems[] = 'The student is not active.';
        }

        // Curriculum: the subject must belong to the student's program (general subjects are open to all).
        if (! $class->subject->isOpenTo($student->program_id)) {
            $problems[] = "{$class->subject->code} is a major subject for {$class->subject->programsLabel()} students only.";
        }

        // Already credited from another school: no need to take it again.
        if (isset($context['credited'][$class->subject_id])) {
            $problems[] = "{$class->subject->code} is already credited (taken at {$context['credited'][$class->subject_id]}).";
        }

        // Already passed here with an official grade: it is not taken again.
        if (isset($context['passed'][$class->subject_id])) {
            $problems[] = "{$class->subject->code} is already passed (grade {$context['passed'][$class->subject_id]}).";
        }

        // Prerequisites and year standing of the student's own program (its curriculum may differ from another's).
        $needs = $class->subject->requirementsFor($student->program_id);

        // Prerequisites: every one must be completed in an earlier term (taking both in the same term is not enough).
        $missing = $needs['prerequisites']->reject(fn ($pre) => in_array((int) $pre->id, $context['completed'] ?? [], true));
        if ($missing->isNotEmpty()) {
            $failed = $missing->filter(fn ($pre) => in_array((int) $pre->id, $context['failed'] ?? [], true));
            $problems[] = $failed->isNotEmpty()
                ? "{$class->subject->code} needs " . $missing->pluck('code')->implode(' and ') . ' passed first (' . $failed->pluck('code')->implode(' and ') . ' was not passed).'
                : "{$class->subject->code} needs " . $missing->pluck('code')->implode(' and ') . ' completed first.';
        }

        // Year standing, e.g. Methods of Research needs a 3rd year student.
        if ($needs['standing_year'] && (int) $student->year_level < (int) $needs['standing_year']) {
            $problems[] = "{$class->subject->code} needs " . \App\Models\Subject::ordinal((int) $needs['standing_year'])
                . " year standing (the student is in year {$student->year_level}).";
        }

        if ($class->term->isClosed()) {
            $problems[] = 'This term is closed and its records are locked.';
        } elseif (! $class->term->enrollment_open) {
            $problems[] = 'Enrollment is not open for this term.';
        }

        if ($class->status !== ClassOffering::STATUS_OPEN) {
            $problems[] = "This class is {$class->status} and takes no new students.";
        }

        if ($class->seatsTaken() >= $class->capacity) {
            $problems[] = 'This class is full.';
        }

        // One class per subject in a term.
        foreach ($context['requested']->merge($extra) as $other) {
            if ($other->id !== $class->id && $other->subject_id === $class->subject_id) {
                $problems[] = "The student already has {$other->class_code} for the same subject.";
                break;
            }
        }

        // No two classes at the same time.
        foreach ($context['holding']->merge($extra) as $other) {
            $other->loadMissing(['meetings', 'subject']);

            foreach ($class->meetings as $mine) {
                foreach ($other->meetings as $theirs) {
                    if (ScheduleChecker::overlap(self::slot($mine), self::slot($theirs))) {
                        $when = ClassMeeting::DAYS[$theirs->day_of_week] . ' ' . ScheduleChecker::time($theirs->start_time) . ' to ' . ScheduleChecker::time($theirs->end_time);
                        $problems[] = "Schedule conflict with {$other->class_code} ({$other->subject->code}) on {$when}.";
                        continue 3;
                    }
                }
            }
        }

        // Unit limit for the term.
        $extraUnits = (float) $extra->sum(fn ($other) => (float) $other->subject->units);
        $total = $context['units'] + $extraUnits + (float) $class->subject->units;
        if ($total > $context['maxUnits']) {
            $problems[] = sprintf(
                'Unit limit exceeded: %s units would be more than the %s allowed per term.',
                \App\Support\Num::number($total),
                \App\Support\Num::number($context['maxUnits']),
            );
        }

        if ($forApproval && $context['unverified'] !== []) {
            $problems[] = 'Required documents are not verified: ' . implode(', ', $context['unverified']) . '.';
        }

        return array_values(array_unique($problems));
    }

    private static function slot(ClassMeeting $meeting): array
    {
        return [
            'day' => $meeting->day_of_week,
            'start' => substr($meeting->start_time, 0, 5),
            'end' => substr($meeting->end_time, 0, 5),
        ];
    }
}
