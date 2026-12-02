<?php

namespace App\Services;

use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\GradeSheet;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The grade submission deadline of a term (Term::grades_due_on): classes whose grades are not submitted yet are
 * "due soon" in the week before it and "late" after it.
 */
class GradeDeadline
{
    public const REMIND_DAYS = 7;

    /** A class's grades still have to be sent (no sheet, a draft, or returned). */
    public static function outstanding(?GradeSheet $sheet): bool
    {
        return ! $sheet || $sheet->isEditable();
    }

    public static function isLate(ClassOffering $class): bool
    {
        $due = $class->term?->grades_due_on;

        return $due !== null && $due->lt(today()) && self::outstanding($class->gradeSheet);
    }

    /**
     * Classes with enrolled students whose grades are due within a week or overdue, and not submitted yet
     * (for one teacher, or every teacher). Terms that are closed are left out.
     *
     * @return Collection<int, ClassOffering>
     */
    public static function pending(?int $teacherId = null): Collection
    {
        return ClassOffering::with(['subject', 'term', 'gradeSheet', 'teacher'])
            ->whereHas('term', fn ($q) => $q->whereNull('closed_at')->whereNotNull('grades_due_on')
                ->whereDate('grades_due_on', '<=', today()->addDays(self::REMIND_DAYS)->toDateString()))
            ->where('status', '!=', ClassOffering::STATUS_CANCELLED)
            ->when($teacherId, fn ($q) => $q->where('teacher_id', $teacherId))
            ->whereHas('enrollments', fn ($q) => $q->where('status', Enrollment::STATUS_ENROLLED))
            ->get()
            ->filter(fn ($class) => self::outstanding($class->gradeSheet))
            ->values();
    }

    /** "Dec 20" (or "Dec 20, 2027" in another year). */
    public static function day(Carbon $date): string
    {
        return $date->format($date->year === today()->year ? 'M j' : 'M j, Y');
    }
}
