<?php

namespace Database\Seeders;

use App\Models\AttendanceSession;
use App\Models\ClassOffering;
use App\Models\SchoolActivity;
use App\Models\Term;
use Carbon\CarbonPeriod;
use Illuminate\Database\Seeder;

/**
 * FAKE second sections for the demo: BSIT 1-B and BSCS 1-B, with the same subjects as section A, taught by the same
 * teachers at times that do not clash with their section A classes. Never runs in production.
 * Run with: php artisan db:seed --class=DemoSectionBSeeder (DemoDataSeeder also calls it).
 *
 * Only adds: the section B classes with their meetings, and attendance sheets on every meeting from the first
 * week of classes until yesterday (holidays and no-class days skipped). DemoClassmatesSeeder then gives each
 * section B class 25 students, with their attendance on those sheets. Nothing existing is changed; safe to run again.
 */
class DemoSectionBSeeder extends Seeder
{
    /** Section B schedule: program => subject => [[day (1 = Monday), start, end, room], ...]. */
    private const SCHEDULE = [
        'BSIT' => [
            'DCIT 21' => [[1, '13:00', '14:30', 'Room 101'], [3, '13:00', '14:30', 'Room 101']],
            'DCIT 22' => [[2, '13:00', '14:30', 'Lab 1'], [4, '13:00', '14:30', 'Lab 1']],
            'GNED 02' => [[5, '13:00', '16:00', 'Room 105']],
        ],
        'BSCS' => [
            'DCIT 21' => [[1, '13:00', '14:30', 'Room 202'], [3, '13:00', '14:30', 'Room 202']],
            'COSC 50' => [[2, '10:00', '11:30', 'Room 203'], [4, '10:00', '11:30', 'Room 203']],
            'GNED 05' => [[1, '15:00', '16:30', 'Room 204'], [3, '15:00', '16:30', 'Room 204']],
            'FITT 1' => [[6, '10:30', '12:30', 'Gym']],
        ],
    ];

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->warn('Skipped: demo data is never created in production.');

            return;
        }

        $term = Term::current();
        if (! $term) {
            $this->command?->warn('No current term found.');

            return;
        }

        // Each section A class of the current term that has a section B schedule gets its section B twin.
        $sectionA = ClassOffering::with(['program', 'subject'])->where('term_id', $term->id)->where('section', 'A')
            ->whereNotNull('program_id')->where('status', ClassOffering::STATUS_OPEN)->orderBy('class_code')->get();

        $made = 0;
        foreach ($sectionA as $a) {
            $meetings = self::SCHEDULE[$a->program->code][$a->subject->code] ?? null;
            if (! $meetings) {
                continue;
            }

            $b = ClassOffering::where('term_id', $term->id)->where('subject_id', $a->subject_id)
                ->where('program_id', $a->program_id)->where('year_level', $a->year_level)->where('section', 'B')->first();
            if (! $b) {
                $b = ClassOffering::create([
                    'term_id' => $term->id, 'subject_id' => $a->subject_id, 'program_id' => $a->program_id,
                    'year_level' => $a->year_level, 'section' => 'B', 'class_code' => $this->nextClassCode($term),
                    'teacher_id' => $a->teacher_id, 'capacity' => $a->capacity, 'status' => ClassOffering::STATUS_OPEN,
                ]);
                foreach ($meetings as [$day, $start, $end, $room]) {
                    $b->meetings()->create(['day_of_week' => $day, 'start_time' => $start, 'end_time' => $end, 'room' => $room]);
                }
                // Made before classes began, like the section A classes.
                ClassOffering::whereKey($b->id)->update(['created_at' => $a->created_at, 'updated_at' => $a->created_at]);
                $made++;
            }

            $this->sheets($b->load('meetings'), $term);
        }

        $this->command?->info("Section B: {$made} new classes.");

        // 25 students for each new section, enrolled, with their attendance on the sheets above.
        $this->call(DemoClassmatesSeeder::class);
    }

    /** The next free schedule code of the term (the codes are numbers, e.g. 202610009). */
    private function nextClassCode(Term $term): string
    {
        $max = (int) ClassOffering::where('term_id', $term->id)->max('class_code');

        return (string) ($max + 1);
    }

    /**
     * An attendance sheet for every meeting from the second week of the term (when section A's sheets begin)
     * until yesterday, skipping days with no classes. Existing sheets are left alone.
     */
    private function sheets(ClassOffering $class, Term $term): void
    {
        $from = $term->start_date->copy()->addWeek()->startOfWeek();
        $until = min(today()->subDay(), $term->end_date->copy());
        if ($from->gt($until)) {
            return;
        }
        $days = $class->meetings->pluck('day_of_week')->unique()->all();

        foreach (CarbonPeriod::create($from, $until) as $date) {
            if (! in_array($date->dayOfWeekIso, $days, true) || SchoolActivity::noClassOn($date)) {
                continue;
            }
            if (! AttendanceSession::where('class_offering_id', $class->id)->whereDate('session_date', $date)->exists()) {
                AttendanceSession::create(['class_offering_id' => $class->id, 'session_date' => $date->toDateString(), 'taken_by' => $class->teacher_id]);
            }
        }
    }
}
