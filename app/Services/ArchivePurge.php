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
 * everything that belongs to them: enrollments, grades, attendance, documents, uploads and the portal account.
 * Restoring a record before then keeps it. Without the scheduler, runIfDue() does the same once a day.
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

    /** Erase an archived student and everything that belongs to them. */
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
        $history = [
            'enrollments' => Enrollment::where('student_id', $student->id)->count(),
            'attendance_records' => AttendanceRecord::where('student_id', $student->id)->count(),
        ];

        DB::transaction(function () use ($student, $account) {
            // These block the delete in the database, so they go first (grades and drop reports go with the enrollments).
            AttendanceRecord::where('student_id', $student->id)->delete();
            Enrollment::where('student_id', $student->id)->delete();
            $student->forceDelete();   // guardians, documents, excuse letters and credits go with it
            $account?->delete();       // their portal account has nothing left to open
        });
        Storage::disk('local')->delete($files);

        AuditLogger::log('student.deleted', null, "{$why} archived student {$number} ({$name})", ['student_number' => $number, 'name' => $name] + $history, null);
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

    /** Delete every archived student past the DAYS limit. Returns how many. */
    public static function run(): int
    {
        $due = Student::onlyTrashed()->where('deleted_at', '<', today()->subDays(self::DAYS - 1)->startOfDay())->get();
        foreach ($due as $student) {
            self::delete($student, 'Automatically deleted (archived over ' . self::DAYS . ' days)');
        }

        return $due->count();
    }
}
