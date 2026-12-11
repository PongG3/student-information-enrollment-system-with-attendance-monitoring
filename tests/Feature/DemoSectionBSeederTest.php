<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\Student;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\DemoSectionBSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The demo's second sections (BSIT 1-B, BSCS 1-B): same subjects and teachers, no time clash, 25 students each. */
class DemoSectionBSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_section_b_mirrors_section_a_with_its_own_students_and_attendance(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DemoDataSeeder::class);   // calls the section B seeder, then the classmates seeder

        $b = ClassOffering::with(['program', 'subject', 'meetings'])->where('section', 'B')->get();
        $this->assertSame(['BSCS' => 4, 'BSIT' => 3], $b->groupBy(fn ($c) => $c->program->code)->map->count()->sortKeys()->all());

        foreach ($b as $class) {
            // The same subject and teacher as its section A twin, and a full section of its own.
            $a = ClassOffering::where('section', 'A')->where('program_id', $class->program_id)->where('subject_id', $class->subject_id)->firstOrFail();
            $this->assertSame($a->teacher_id, $class->teacher_id, $class->subject->code);
            $this->assertNotEmpty($class->meetings);
            $enrolled = Student::whereIn('id', $class->enrollments()->where('status', Enrollment::STATUS_ENROLLED)->select('student_id'))->get();
            $this->assertCount(25, $enrolled, $class->class_code);
            $this->assertSame(['B'], $enrolled->pluck('section')->unique()->values()->all());

            // Attendance sheets with every student's record on them.
            $sheet = AttendanceSession::where('class_offering_id', $class->id)->first();
            $this->assertNotNull($sheet, $class->class_code);
            $this->assertSame(25, AttendanceRecord::where('attendance_session_id', $sheet->id)->count());
        }

        // No teacher is in two places at once.
        $meetings = ClassMeeting::with('classOffering')->get();
        foreach ($meetings as $x) {
            foreach ($meetings as $y) {
                if ($x->id < $y->id && $x->classOffering->teacher_id === $y->classOffering->teacher_id && $x->day_of_week === $y->day_of_week) {
                    $this->assertFalse(substr($x->start_time, 0, 5) < substr($y->end_time, 0, 5) && substr($y->start_time, 0, 5) < substr($x->end_time, 0, 5),
                        "{$x->classOffering->class_code} clashes with {$y->classOffering->class_code}");
                }
            }
        }

        // Every student has their own name (the name lists repeat every 50 students).
        $this->assertSame(0, Student::selectRaw('first_name, last_name, count(*) as c')->groupBy('first_name', 'last_name')->havingRaw('count(*) > 1')->get()->count());

        // Running again adds nothing.
        $before = [ClassOffering::count(), ClassMeeting::count(), AttendanceSession::count(), AttendanceRecord::count(), Student::count(), Enrollment::count()];
        $this->seed(DemoSectionBSeeder::class);
        $this->assertSame($before, [ClassOffering::count(), ClassMeeting::count(), AttendanceSession::count(), AttendanceRecord::count(), Student::count(), Enrollment::count()]);
    }
}
