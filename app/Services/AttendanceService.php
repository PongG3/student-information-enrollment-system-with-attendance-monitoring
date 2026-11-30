<?php

namespace App\Services;

use App\Exceptions\AttendanceException;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\SchoolActivity;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use App\Support\AuditLogger;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AttendanceService
{
    public static function windowDays(): int
    {
        return max(0, (int) Setting::get('attendance_edit_window_days', '7'));
    }

    /** Why attendance cannot be recorded for this class on this date (empty list = fine). */
    public static function dateProblems(ClassOffering $class, Carbon $date): array
    {
        $class->loadMissing(['term', 'meetings']);
        $problems = [];

        if ($class->term->isClosed()) {
            $problems[] = 'This term is closed and its records are locked.';
        }
        if ($class->status === ClassOffering::STATUS_CANCELLED) {
            $problems[] = 'This class is cancelled.';
        }
        if ($date->gt(today())) {
            $problems[] = 'Attendance cannot be recorded for a future date.';
        }
        if ($date->lt($class->term->start_date) || $date->gt($class->term->end_date)) {
            $problems[] = 'This date is outside the term (' . $class->term->start_date->format('M j, Y') . ' to ' . $class->term->end_date->format('M j, Y') . ').';
        }

        $activity = SchoolActivity::noClassOn($date);
        if ($activity) {
            $problems[] = "No classes on this day: {$activity->title}.";
        }

        if (! $class->meetings->contains('day_of_week', $date->dayOfWeekIso)) {
            $problems[] = 'This class does not meet on ' . ClassMeeting::DAYS[$date->dayOfWeekIso] . 's.';
        }

        return $problems;
    }

    /**
     * What this user may do with the sheet.
     *  - registrar: read only.
     *  - teacher (owner): edit inside the edit window.
     *  - admin: edit any date; a reason is needed outside the window.
     *
     * @return array{mode: string, needsReason: bool, messages: string[]}
     */
    public static function access(User $user, ClassOffering $class, Carbon $date): array
    {
        if ($user->role === 'registrar') {
            return ['mode' => 'view', 'needsReason' => false, 'messages' => []];
        }

        $problems = self::dateProblems($class, $date);
        if ($problems !== []) {
            return ['mode' => 'view', 'needsReason' => false, 'messages' => $problems];
        }

        $window = self::windowDays();
        $outsideWindow = $date->lt(today()->subDays($window));

        if ($user->role === 'admin') {
            return ['mode' => 'edit', 'needsReason' => $outsideWindow, 'messages' => []];
        }

        if ((int) $class->teacher_id !== (int) $user->id) {
            return ['mode' => 'view', 'needsReason' => false, 'messages' => ['This is not your class.']];
        }

        if ($outsideWindow) {
            return ['mode' => 'view', 'needsReason' => false, 'messages' => [
                "Teachers can change attendance only within {$window} days. Ask an administrator to correct older records.",
            ]];
        }

        return ['mode' => 'edit', 'needsReason' => false, 'messages' => []];
    }

    /**
     * Students who belong on the sheet: officially enrolled on or before the date,
     * plus anyone who already has a record on it.
     *
     * @param  int[]  $alsoIds
     */
    public static function eligible(ClassOffering $class, Carbon $date, array $alsoIds = []): Collection
    {
        $ids = Enrollment::where('class_offering_id', $class->id)
            ->where(fn ($q) => $q
                // Enrolled now, and joined on or before this date.
                ->where(fn ($e) => $e->where('status', Enrollment::STATUS_ENROLLED)
                    ->where(fn ($d) => $d->whereNull('enrolled_at')->orWhereDate('enrolled_at', '<=', $date)))
                // Dropped later: still belongs on class days between joining and leaving.
                ->orWhere(fn ($e) => $e->where('status', Enrollment::STATUS_CANCELLED)
                    ->whereNotNull('enrolled_at')->whereNotNull('dropped_at')
                    ->whereDate('enrolled_at', '<=', $date)->whereDate('dropped_at', '>=', $date)))
            ->pluck('student_id')
            ->merge($alsoIds)
            ->unique()
            ->values();

        return Student::withTrashed()->with('program')->whereIn('id', $ids)
            ->orderBy('last_name')->orderBy('first_name')->get();
    }

    /**
     * Recent days this class met, newest first, with whether a sheet exists and whether the teacher marked the
     * day "No class". Days the calendar marks "No classes" are left out.
     *
     * @return array<int, array{date: Carbon, recorded: bool, no_class: ?string}>
     */
    public static function classDays(ClassOffering $class, int $limit = 10): array
    {
        $class->loadMissing(['term', 'meetings']);

        $weekdays = $class->meetings->pluck('day_of_week')->unique()->all();
        $start = $class->term->start_date->copy();
        $end = min(today(), $class->term->end_date->copy());

        $offDays = SchoolActivity::noClassDays($start, $end);

        $sheets = AttendanceSession::where('class_offering_id', $class->id)->get(['session_date', 'no_class_reason'])
            ->mapWithKeys(fn ($s) => [$s->session_date->toDateString() => $s->no_class_reason ?? '']);

        $days = [];
        for ($day = $end->copy(); $day->gte($start) && count($days) < $limit; $day->subDay()) {
            if (in_array($day->dayOfWeekIso, $weekdays, true) && ! isset($offDays[$day->toDateString()])) {
                $sheet = $sheets->get($day->toDateString());
                $days[] = ['date' => $day->copy(), 'recorded' => $sheet !== null, 'no_class' => $sheet ?: null];
            }
        }

        return $days;
    }

    /**
     * The teacher marks a meeting "No class" (sudden suspension, teacher absent...): the sheet is saved without
     * student records, so the meeting is not a missed sheet and nobody is counted present or absent.
     * Only for a meeting without a recorded sheet; pending excuse letters for it are no longer needed.
     */
    public static function markNoClass(User $user, ClassOffering $class, Carbon $date, string $reason): AttendanceSession
    {
        return DB::transaction(function () use ($user, $class, $date, $reason) {
            $session = AttendanceSession::where('class_offering_id', $class->id)
                ->whereDate('session_date', $date)->lockForUpdate()->first();

            if ($session && $session->records()->exists()) {
                throw new AttendanceException(['Attendance is already recorded for this day. Change the students\' statuses instead.']);
            }

            $session ??= new AttendanceSession(['class_offering_id' => $class->id, 'session_date' => $date->toDateString()]);
            $session->forceFill(['taken_by' => $user->id, 'no_class_reason' => $reason])->save();

            AuditLogger::log('attendance.no_class', $session, "Marked {$class->class_code} on {$date->toDateString()} as no class: {$reason}");

            return $session;
        });
    }

    /** Undo "No class": the meeting counts as a class day again, waiting for its attendance sheet. */
    public static function undoNoClass(ClassOffering $class, Carbon $date): void
    {
        DB::transaction(function () use ($class, $date) {
            $session = AttendanceSession::where('class_offering_id', $class->id)
                ->whereDate('session_date', $date)->lockForUpdate()->first();

            if (! $session || ! $session->isNoClass() || $session->records()->exists()) {
                throw new AttendanceException(['This day is not marked "No class".']);
            }

            $reason = $session->no_class_reason;
            $session->delete();
            AuditLogger::log('attendance.no_class_undone', null, "Undid no class for {$class->class_code} on {$date->toDateString()} (was: {$reason})",
                ['no_class_reason' => $reason]);
        });
    }

    /**
     * Save a whole sheet in one transaction.
     *
     * @param  array<int|string, array{status: string, remarks?: ?string}>  $rows  keyed by student id
     * @return array{new: bool, changes: int, counts: array}
     */
    public static function save(User $user, ClassOffering $class, Carbon $date, array $rows, ?string $reason): array
    {
        return DB::transaction(function () use ($user, $class, $date, $rows, $reason) {
            $session = AttendanceSession::where('class_offering_id', $class->id)
                ->whereDate('session_date', $date)->lockForUpdate()->first();
            // A day marked "No class" that is recorded after all: the class met, so the mark goes and this is a new sheet.
            $wasNoClass = $session?->isNoClass() && ! $session->records()->exists();
            if ($wasNoClass) {
                $session->forceFill(['no_class_reason' => null, 'taken_by' => $user->id])->save();
            }
            $isNew = $session === null || $wasNoClass;

            $existing = $isNew ? collect() : $session->records()->get()->keyBy('student_id');
            $eligible = self::eligible($class, $date, $existing->keys()->all())->keyBy('id');

            $problems = [];
            foreach ($eligible as $id => $student) {
                if (! isset($rows[$id])) {
                    $problems[] = "Choose a status for {$student->full_name}.";
                }
            }
            foreach ($rows as $id => $row) {
                $student = $eligible->get((int) $id);

                if (! $student) {
                    $problems[] = "Student #{$id} is not on this class sheet.";
                } elseif (($row['status'] ?? '') === AttendanceRecord::EXCUSED && mb_strlen(trim((string) ($row['remarks'] ?? ''))) < 3) {
                    $problems[] = "Add a remark explaining the excused absence of {$student->full_name}.";
                }
            }
            if ($problems !== []) {
                throw new AttendanceException($problems);
            }

            if ($session === null) {
                try {
                    $session = AttendanceSession::create([
                        'class_offering_id' => $class->id,
                        'session_date' => $date->toDateString(),
                        'taken_by' => $user->id,
                    ]);
                } catch (QueryException $e) {
                    // Only a duplicate (class, date) means someone else got there first; anything else is a real fault.
                    if ((string) $e->getCode() !== '23000') {
                        throw $e;
                    }
                    throw new AttendanceException(['Someone else just saved this sheet. Reload the page and try again.']);
                }
            }

            $old = [];
            $new = [];

            foreach ($rows as $id => $row) {
                $student = $eligible[(int) $id];
                $status = $row['status'];
                $remarks = trim((string) ($row['remarks'] ?? '')) ?: null;
                $record = $existing->get((int) $id);

                if (! $record) {
                    AttendanceRecord::create([
                        'attendance_session_id' => $session->id,
                        'student_id' => $student->id,
                        'status' => $status,
                        'remarks' => $remarks,
                        'recorded_by' => $user->id,
                    ]);

                    if (! $isNew) {
                        $old[$student->student_number] = 'none';
                        $new[$student->student_number] = $status;
                    }

                    continue;
                }

                if ($record->status !== $status || $record->remarks !== $remarks) {
                    $old[$student->student_number] = $record->status . ($record->remarks ? " ({$record->remarks})" : '');
                    $new[$student->student_number] = $status . ($remarks ? " ({$remarks})" : '');

                    $record->update(['status' => $status, 'remarks' => $remarks, 'updated_by' => $user->id]);
                }
            }

            $counts = AttendanceStats::counts(array_count_values(array_column($rows, 'status')));
            $summary = "{$counts['present']} present, {$counts['late']} late, {$counts['absent']} absent, {$counts['excused']} excused";

            if ($isNew) {
                AuditLogger::log('attendance.recorded', $session,
                    "Recorded attendance for {$class->class_code} on {$date->toDateString()} ({$summary})", null, ['counts' => $counts]);
            } elseif ($old !== []) {
                AuditLogger::log('attendance.corrected', $session,
                    "Corrected attendance for {$class->class_code} on {$date->toDateString()} (" . count($old) . ' change' . (count($old) === 1 ? '' : 's') . ')',
                    $old, $new + array_filter(['reason' => $reason]));
            }

            return ['new' => $isNew, 'changes' => $isNew ? 0 : count($old), 'counts' => $counts];
        });
    }
}
