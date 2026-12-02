<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\GradeSheet;
use App\Models\Student;
use App\Support\GradeScale;
use Illuminate\Support\Collection;

/**
 * A student's official grades (approved by the registrar), term by term, with the general weighted average (GWA):
 * the sum of rating × units over the units, counting 5.00 but not INC or DRP.
 */
class StudentGrades
{
    /**
     * @return Collection<int, array{term: \App\Models\Term, rows: Collection, gwa: ?float, units: float, earned: float}>
     */
    public static function terms(Student $student, ?int $termId = null): Collection
    {
        $enrollments = Enrollment::with(['grade', 'classOffering.subject', 'classOffering.teacher', 'classOffering.term.academicYear'])
            ->where('student_id', $student->id)
            ->where('status', Enrollment::STATUS_ENROLLED)
            ->whereHas('grade')
            ->whereHas('classOffering.gradeSheet', fn ($q) => $q->where('status', GradeSheet::APPROVED))
            ->when($termId, fn ($q) => $q->whereHas('classOffering', fn ($c) => $c->where('term_id', $termId)))
            ->get();

        return $enrollments
            ->groupBy(fn ($e) => $e->classOffering->term_id)
            ->map(function (Collection $group) {
                $rows = $group->map(fn (Enrollment $e) => [
                    'code' => $e->classOffering->subject->code,
                    'title' => $e->classOffering->subject->title,
                    'units' => (float) $e->classOffering->subject->units,
                    'class_code' => $e->classOffering->class_code,
                    'teacher' => $e->classOffering->teacher?->name ?? 'TBA',
                    'midterm' => $e->grade->special ? null : $e->grade->midterm,
                    'final' => $e->grade->special ? null : $e->grade->final,
                    'rating' => $e->grade->rating,
                    'special' => $e->grade->special,
                    'mark' => $e->grade->mark(),
                    'remark' => $e->grade->remark(),
                    'passed' => $e->grade->passed(),
                ])->sortBy('code')->values();

                return ['term' => $group->first()->classOffering->term] + self::totals($rows) + ['rows' => $rows];
            })
            ->sortByDesc(fn ($t) => $t['term']->start_date)
            ->values();
    }

    /** @return array{gwa: ?float, units: float, earned: float} */
    public static function totals(Collection $rows): array
    {
        $rated = $rows->filter(fn ($r) => $r['special'] === null && $r['rating'] !== null);
        $units = (float) $rated->sum('units');

        return [
            'gwa' => $units > 0 ? round($rated->sum(fn ($r) => $r['rating'] * $r['units']) / $units, 4) : null,
            'units' => (float) $rows->sum('units'),
            'earned' => (float) $rows->where('passed', true)->sum('units'),
        ];
    }

    /** GWA for display: "1.8125" becomes "1.81". */
    public static function gwa(?float $gwa): string
    {
        return $gwa === null ? '—' : number_format($gwa, 2);
    }

    /** Subject ids the student failed officially (5.00, INC or DRP) and has not passed since. */
    public static function notPassedSubjectIds(Student $student): array
    {
        $grades = Enrollment::with(['grade', 'classOffering:id,subject_id'])
            ->where('student_id', $student->id)
            ->whereHas('grade')
            ->whereHas('classOffering.gradeSheet', fn ($q) => $q->where('status', GradeSheet::APPROVED))
            ->get()
            ->groupBy(fn ($e) => (int) $e->classOffering->subject_id);

        return $grades->filter(fn ($group) => ! $group->contains(fn ($e) => GradeScale::passed($e->grade->rating, $e->grade->special)))
            ->keys()->map(fn ($id) => (int) $id)->all();
    }
}
