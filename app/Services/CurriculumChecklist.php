<?php

namespace App\Services;

use App\Models\CreditedSubject;
use App\Models\Enrollment;
use App\Models\GradeSheet;
use App\Models\Student;
use App\Models\Subject;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A student's progress through their program's curriculum (the "checklist" used for advising): every subject of
 * the curriculum, year by year and semester by semester, with where the student stands in it.
 *
 * Statuses: passed (official grade 1.00–3.00), credited (from another school), taking (enrolled, grade not yet
 * approved), requested (pending or approved request), failed / inc / drp (official, not passed since),
 * not_taken. Not-taken subjects say whether the student can take them now (prerequisites and year standing met).
 */
class CurriculumChecklist
{
    public const LABELS = [
        'passed' => 'Passed', 'credited' => 'Credited', 'taking' => 'Taking', 'requested' => 'Requested',
        'failed' => 'Failed', 'inc' => 'Incomplete', 'drp' => 'Dropped', 'not_taken' => 'Not taken',
    ];

    /** Badge colour of each status (see the status-badge component). */
    public const TONES = [
        'passed' => 'enrolled', 'credited' => 'approved', 'taking' => 'current', 'requested' => 'pending',
        'failed' => 'rejected', 'inc' => 'pending', 'drp' => 'rejected', 'not_taken' => 'inactive',
    ];

    /**
     * @return array{years: Collection, totals: array, program: ?\App\Models\Program}
     */
    public static function for(Student $student): array
    {
        $student->loadMissing('program');
        $program = $student->program;
        if (! $program) {
            return ['years' => collect(), 'totals' => self::totals(collect()), 'program' => null];
        }

        $subjects = $program->subjects()->with('prerequisites:id,code')->get();

        // Prerequisites as this curriculum has them (its own where set, otherwise the subject's).
        $own = DB::table('curriculum_prerequisites as cp')->join('subjects as s', 's.id', '=', 'cp.prerequisite_id')
            ->where('cp.program_id', $program->id)->get(['cp.subject_id', 's.id', 's.code'])->groupBy('subject_id');

        // Every class the student took or asked for, by subject, oldest term first.
        $attempts = Enrollment::with(['classOffering.term.academicYear', 'classOffering.gradeSheet', 'grade'])
            ->where('student_id', $student->id)
            ->whereIn('status', [Enrollment::STATUS_PENDING, Enrollment::STATUS_APPROVED, Enrollment::STATUS_ENROLLED])
            ->get()
            ->sortBy(fn ($e) => $e->classOffering->term->start_date)
            ->groupBy(fn ($e) => (int) $e->classOffering->subject_id);

        $credited = CreditedSubject::where('student_id', $student->id)->get()->keyBy('subject_id');

        $rows = $subjects->map(function (Subject $subject) use ($attempts, $credited, $own) {
            $values = $subject->curriculumValues();
            $prerequisites = $subject->pivot->own_prerequisites
                ? ($own->get($subject->id) ?? collect())->map(fn ($p) => ['id' => (int) $p->id, 'code' => $p->code])
                : $subject->prerequisites->map(fn ($p) => ['id' => (int) $p->id, 'code' => $p->code]);

            return [
                'subject' => $subject,
                'year' => $subject->pivot->year_level,
                'semester' => $subject->pivot->semester,
                'order' => $subject->pivot->sort_order,
                'units' => $values['units'],
                'standing_year' => $values['standing_year'],
                'prerequisites' => $prerequisites->values(),
            ] + self::standing($attempts->get($subject->id) ?? collect(), $credited->get($subject->id));
        });

        // What counts as done for prerequisites: passed, credited, or finished in an earlier term while the grade
        // is not yet approved (as in EnrollmentRules).
        $done = $rows->filter(fn ($r) => in_array($r['status'], ['passed', 'credited'], true) || ($r['status'] === 'taking' && $r['ended']))
            ->map(fn ($r) => $r['subject']->id)->all();

        $rows = $rows->map(function (array $row) use ($done, $student) {
            $missing = $row['prerequisites']->reject(fn ($p) => in_array($p['id'], $done, true))->pluck('code');
            $standingShort = $row['standing_year'] && (int) $student->year_level < (int) $row['standing_year'];
            $row['missing'] = $missing->all();
            $row['can_take'] = in_array($row['status'], ['not_taken', 'failed', 'inc', 'drp'], true) && $missing->isEmpty() && ! $standingShort;
            $row['needs'] = $missing->when($standingShort, fn ($c) => $c->push(Subject::ordinal((int) $row['standing_year']) . ' year standing'))->implode(', ');

            return $row;
        });

        $years = $rows
            ->sortBy(fn ($r) => sprintf('%02d-%d-%04d-%s', $r['year'] ?? 99, $r['semester'] ?? 9, $r['order'], $r['subject']->code))
            ->groupBy(fn ($r) => $r['year'] ?? 0)
            ->map(fn (Collection $inYear) => $inYear->groupBy(fn ($r) => $r['semester'] ?? 0));

        return ['years' => $years, 'totals' => self::totals($rows), 'program' => $program];
    }

    /**
     * Where the student stands in one subject, from their attempts (oldest first) and any credit.
     *
     * @return array{status: string, grade: ?string, when: ?string, ended: bool, history: array}
     */
    private static function standing(Collection $attempts, ?CreditedSubject $credit): array
    {
        $termName = fn ($e) => $e->classOffering->term->name . ' · ' . $e->classOffering->term->academicYear->name;
        $official = fn ($e) => $e->status === Enrollment::STATUS_ENROLLED && $e->grade
            && $e->classOffering->gradeSheet?->status === GradeSheet::APPROVED;

        // Earlier official grades, shown under the subject ("5.00 · 1st Semester 2026-2027").
        $history = $attempts->filter($official)->map(fn ($e) => ['grade' => $e->grade->mark(), 'when' => $termName($e), 'passed' => $e->grade->passed()])->values()->all();

        $base = ['grade' => null, 'when' => null, 'ended' => false, 'history' => $history];

        if ($credit) {
            return ['status' => 'credited', 'when' => $credit->school] + $base;
        }

        $passed = $attempts->filter(fn ($e) => $official($e) && $e->grade->passed())->last();
        if ($passed) {
            return ['status' => 'passed', 'grade' => $passed->grade->mark(), 'when' => $termName($passed)] + $base;
        }

        // Enrolled, the grade not official yet (this term, or an earlier one still being graded).
        $taking = $attempts->filter(fn ($e) => $e->status === Enrollment::STATUS_ENROLLED && ! $official($e))->last();
        if ($taking) {
            $ended = $taking->classOffering->term->end_date?->isPast() ?? false;

            return ['status' => 'taking', 'when' => $termName($taking), 'ended' => $ended] + $base;
        }

        $requested = $attempts->whereIn('status', [Enrollment::STATUS_PENDING, Enrollment::STATUS_APPROVED])->last();
        if ($requested) {
            return ['status' => 'requested', 'when' => $termName($requested)] + $base;
        }

        $last = $attempts->filter($official)->last();
        if ($last) {
            $status = match ($last->grade->special) { 'INC' => 'inc', 'DRP' => 'drp', default => 'failed' };

            return ['status' => $status, 'grade' => $last->grade->mark(), 'when' => $termName($last)] + $base;
        }

        return ['status' => 'not_taken'] + $base;
    }

    /** Units earned out of the curriculum's units (credit subjects placed in a year and semester), and counts. */
    public static function totals(Collection $rows): array
    {
        $placed = $rows->filter(fn ($r) => $r['year'] && $r['semester'] && $r['subject']->is_credit);
        $units = (float) $placed->sum('units');
        $earned = (float) $placed->whereIn('status', ['passed', 'credited'])->sum('units');
        $counts = $rows->countBy('status');

        return [
            'units' => $units,
            'earned' => $earned,
            'percent' => $units > 0 ? (int) floor($earned / $units * 100) : 0,
            'subjects' => $rows->count(),
            'done' => ($counts['passed'] ?? 0) + ($counts['credited'] ?? 0),
            'taking' => ($counts['taking'] ?? 0) + ($counts['requested'] ?? 0),
            'not_passed' => ($counts['failed'] ?? 0) + ($counts['inc'] ?? 0) + ($counts['drp'] ?? 0),
            'remaining' => $counts['not_taken'] ?? 0,
            'can_take' => $rows->where('can_take', true)->count(),
        ];
    }
}
