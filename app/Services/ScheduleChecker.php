<?php

namespace App\Services;

use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use Carbon\Carbon;

class ScheduleChecker
{
    /** Do two meetings overlap? Each is ['day' => 1-7, 'start' => 'HH:MM', 'end' => 'HH:MM']. */
    public static function overlap(array $a, array $b): bool
    {
        return (int) $a['day'] === (int) $b['day']
            && $a['start'] < $b['end']
            && $b['start'] < $a['end'];
    }

    /**
     * The same room written in different ways gives the same key, so "Room 101", "room101", "Rm. 101", "RM-101"
     * and "101" are one room, and "Lab 1", "LAB1" and "lab-1" are one room. Letter case, spaces and punctuation
     * are ignored, and a leading "Room"/"Rm" before a number is dropped. Empty means no room was given.
     */
    public static function roomKey(?string $room): string
    {
        $key = mb_strtolower(trim((string) $room));
        $key = preg_replace('/^(room|rm)[\s.\-_#:]*(no|number)?[\s.\-_#:]*(?=\p{N})/u', '', $key);

        return preg_replace('/[^\p{L}\p{N}]+/u', '', $key);
    }

    public static function time(string $value): string
    {
        $value = strlen($value) === 5 ? $value . ':00' : $value;

        return Carbon::createFromFormat('H:i:s', $value)->format('g:i A');
    }

    /**
     * Problems with a class schedule: overlapping meetings inside the class,
     * the teacher teaching two classes at once, or a room used twice.
     *
     * @param  array<int, array{day:int,start:string,end:string,room:?string}>  $meetings
     * @return string[]
     */
    public static function classConflicts(int $termId, int $teacherId, array $meetings, ?int $ignoreClassId = null): array
    {
        $messages = [];

        foreach ($meetings as $i => $a) {
            foreach ($meetings as $j => $b) {
                if ($j > $i && self::overlap($a, $b)) {
                    $messages[] = 'Two meeting times of this class overlap on ' . ClassMeeting::DAYS[(int) $a['day']] . '.';
                }
            }
        }

        // A room is booked by one class at a time: any other class of the term (not cancelled) in the same room
        // with an overlapping time blocks the save. Meetings that only touch (one ends at 9:30, the next starts
        // at 9:30) do not overlap.

        $others = ClassMeeting::with('classOffering.subject')
            ->whereHas('classOffering', function ($query) use ($termId, $ignoreClassId) {
                $query->where('term_id', $termId)
                    ->where('status', '!=', ClassOffering::STATUS_CANCELLED)
                    ->when($ignoreClassId, fn ($q) => $q->where('id', '!=', $ignoreClassId));
            })
            ->get();

        foreach ($others as $other) {
            $otherMeeting = [
                'day' => $other->day_of_week,
                'start' => substr($other->start_time, 0, 5),
                'end' => substr($other->end_time, 0, 5),
            ];

            foreach ($meetings as $meeting) {
                if (! self::overlap($meeting, $otherMeeting)) {
                    continue;
                }

                $when = ClassMeeting::DAYS[$other->day_of_week] . ' ' . self::time($other->start_time) . ' to ' . self::time($other->end_time);

                if ((int) $other->classOffering->teacher_id === $teacherId) {
                    $messages[] = "This teacher already teaches {$other->classOffering->class_code} on {$when}.";
                }

                $room = trim((string) ($meeting['room'] ?? ''));
                $key = self::roomKey($room);
                if ($key !== '' && $key === self::roomKey($other->room)) {
                    $subject = $other->classOffering->subject?->code;
                    $label = preg_match('/^\p{N}/u', $room) ? "Room {$room}" : $room;   // "101" → "Room 101"; "Lab 1" as is
                    $messages[] = "{$label} is already booked for {$other->classOffering->class_code}"
                        . ($subject ? " ({$subject})" : '') . " on {$when}"
                        . (strcasecmp($room, (string) $other->room) !== 0 ? " (entered as \"{$other->room}\")" : '') . '.';
                }
            }
        }

        return array_values(array_unique($messages));
    }
}
