<?php

namespace App\Services;

use App\Models\AbsenceExcuse;
use App\Models\AttendanceRecord;
use App\Models\Enrollment;
use App\Models\Student;
use App\Models\StudentRequirement;
use App\Models\User;
use App\Support\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Archived records are deleted for good DAYS days after they were archived (sies:purge-archive, every night), with
 * their documents, uploads and portal account. Restoring a record before then keeps it. Without the scheduler,
 * runIfDue() does the same once a day.
 *
 * A student with enrollment or attendance history is never deleted: grades and enrollments are permanent school
 * records (the basis of the transcript), so they stay archived until someone restores them.
 */
final class ArchivePurge
{
    public const DAYS = 30;

    /** When an archived record is deleted for good. */
    public static function deletesOn(CarbonInterface $archivedAt): CarbonInterface
    {
        return $archivedAt->copy()->addDays(self::DAYS)->startOfDay();
    }

    /** Whole days left before the record is deleted (0 means tonight). */
    public static function daysLeft(CarbonInterface $archivedAt): int
    {
        return max(0, (int) today()->diffInDays(self::deletesOn($archivedAt), false));
    }

    /** Of these student ids, the ones with enrollment or attendance history (kept for good). */
    public static function withHistory(array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        return Enrollment::whereIn('student_id', $studentIds)->distinct()->pluck('student_id')
            ->merge(AttendanceRecord::whereIn('student_id', $studentIds)->distinct()->pluck('student_id'))
            // Payments and fee adjustments are financial records: kept like grades.
            ->merge(\App\Models\Payment::whereIn('student_id', $studentIds)->distinct()->pluck('student_id'))
            ->merge(\App\Models\FeeAdjustment::whereIn('student_id', $studentIds)->distinct()->pluck('student_id'))
            ->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public static function hasHistory(Student $student): bool
    {
        return self::withHistory([$student->id]) !== [];
    }

    /** Erase an archived student without academic history, with their documents, uploads and portal account. */
    public static function delete(Student $student, string $why): void
    {
        $name = trim($student->first_name . ' ' . $student->last_name);
        $number = $student->student_number;
        $files = array_filter(array_merge(
            [$student->photo_path, $student->pending_photo_path],
            StudentRequirement::where('student_id', $student->id)->pluck('file_path')->all(),
            AbsenceExcuse::where('student_id', $student->id)->pluck('file_path')->all(),
        ));
        $account = $student->user_id ? User::where('id', $student->user_id)->where('role', 'student')->first() : null;

        DB::transaction(function () use ($student, $account) {
            $student->forceDelete();   // guardians, documents, excuse letters and credits go with it
            $account?->delete();       // their portal account has nothing left to open
        });
        Storage::disk('local')->delete($files);

        AuditLogger::log('student.deleted', null, "{$why} archived student {$number} ({$name})", ['student_number' => $number, 'name' => $name], null);
    }

    /**
     * The same as the nightly command, at most once a day, for computers where Laravel's scheduler is not running.
     * Called when the Archive or a staff dashboard opens, so overdue records still go on time.
     */
    public static function runIfDue(): void
    {
        if (Cache::add('archive-purge:' . today()->toDateString(), true, today()->addDay())) {
            self::run();
        }
    }

    /** Delete every archived student past the DAYS limit that has no academic history. Returns how many. */
    public static function run(): int
    {
        $due = Student::onlyTrashed()->where('deleted_at', '<', today()->subDays(self::DAYS - 1)->startOfDay())->get();
        $kept = self::withHistory($due->pluck('id')->all());

        $deleted = 0;
        foreach ($due as $student) {
            if (! in_array((int) $student->id, $kept, true)) {
                self::delete($student, 'Automatically deleted (archived over ' . self::DAYS . ' days)');
                $deleted++;
            }
        }

        return $deleted;
    }
}
