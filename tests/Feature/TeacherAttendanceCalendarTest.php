<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Teachers see their classes' attendance as a month calendar; staff keep the sheets table. */
class TeacherAttendanceCalendarTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    private ClassOffering $class;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-11 10:00:00');   // a Wednesday

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => '2026-08-01', 'end_date' => '2027-05-31', 'is_current' => true]);
        $term = Term::create(['academic_year_id' => $year->id, 'name' => '1st Semester', 'start_date' => '2026-08-03', 'end_date' => '2026-12-18', 'is_current' => true, 'enrollment_open' => true]);
        $program = Program::create(['code' => 'BSCS', 'name' => 'BS Computer Science']);
        $this->teacher = User::factory()->create();
        $this->teacher->forceFill(['role' => 'teacher', 'is_active' => true, 'must_change_password' => false])->save();

        $subject = Subject::create(['code' => 'CS101', 'title' => 'Intro', 'units' => 3]);
        $this->class = ClassOffering::create(['term_id' => $term->id, 'subject_id' => $subject->id, 'program_id' => $program->id, 'year_level' => 1, 'section' => 'B', 'class_code' => 'CL-1', 'teacher_id' => $this->teacher->id, 'capacity' => 40]);
        $this->class->meetings()->create(['day_of_week' => 1, 'start_time' => '08:00', 'end_time' => '09:30', 'room' => 'R1']);   // Mondays
        $this->class->meetings()->create(['day_of_week' => 3, 'start_time' => '08:00', 'end_time' => '09:30', 'room' => 'R1']);   // Wednesdays

        $ana = Student::create(['student_number' => '2026-0001', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'gender' => 'Female', 'birth_date' => '2006-01-01', 'program_id' => $program->id, 'year_level' => 1, 'status' => 'active']);
        Enrollment::create(['student_id' => $ana->id, 'class_offering_id' => $this->class->id, 'status' => 'enrolled', 'requested_at' => '2026-08-05', 'enrolled_at' => '2026-08-05']);

        // Mon Nov 2: recorded, present. Wed Nov 4: marked "No class". Mon Nov 9: not recorded.
        $sheet = AttendanceSession::create(['class_offering_id' => $this->class->id, 'session_date' => '2026-11-02', 'taken_by' => $this->teacher->id]);
        AttendanceRecord::create(['attendance_session_id' => $sheet->id, 'student_id' => $ana->id, 'status' => 'present', 'recorded_by' => $this->teacher->id]);
        AttendanceSession::create(['class_offering_id' => $this->class->id, 'session_date' => '2026-11-04', 'taken_by' => $this->teacher->id, 'no_class_reason' => 'Typhoon']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_each_meeting_of_the_month_is_a_chip_coloured_by_what_is_left_to_do(): void
    {
        $response = $this->actingAs($this->teacher)->get(route('attendance.index'))->assertOk()
            ->assertSee('November 2026')
            ->assertDontSee('Attendance sheets')
            ->assertDontSee('name="from"', false);

        $calendar = $response->viewData('calendar');
        $chips = collect($calendar['weeks'])->flatten(1)->filter(fn ($d) => $d['inMonth'])
            ->mapWithKeys(fn ($d) => [$d['date']->toDateString() => $d['entries']->pluck('status')->implode(',')]);

        $this->assertSame('recorded', $chips['2026-11-02']);
        $this->assertSame('noclass', $chips['2026-11-04']);
        $this->assertSame('missing', $chips['2026-11-09']);
        $this->assertSame('today', $chips['2026-11-11']);
        $this->assertSame('upcoming', $chips['2026-11-16']);
        $this->assertSame('', $chips['2026-11-03']);   // Tuesday: the class does not meet

        $recorded = collect($calendar['weeks'])->flatten(1)->firstWhere(fn ($d) => $d['date']->toDateString() === '2026-11-02')['entries'][0];
        $this->assertSame('1/1', $recorded['count']);
        $this->assertSame('CS101 · B', $recorded['code']);
        $this->assertSame(route('attendance.sheet', ['class_offering' => $this->class->id, 'date' => '2026-11-02']), $recorded['url']);

        // The numbers cover the month shown.
        $this->assertSame(1, $response->viewData('counts')['present']);
    }

    public function test_the_month_arrows_stay_inside_the_term(): void
    {
        $calendar = $this->actingAs($this->teacher)->get(route('attendance.index', ['month' => '2026-08']))->assertOk()->viewData('calendar');
        $this->assertNull($calendar['prev']);
        $this->assertSame('2026-09', $calendar['next']);

        // A month outside the term falls back to this month.
        $calendar = $this->actingAs($this->teacher)->get(route('attendance.index', ['month' => '2027-03']))->assertOk()->viewData('calendar');
        $this->assertSame('2026-11', $calendar['month']->format('Y-m'));
        $this->assertSame(0, $this->actingAs($this->teacher)->get(route('attendance.index', ['month' => '2026-08']))->viewData('counts')['present']);
    }

    public function test_staff_keep_the_sheets_table(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => 'admin', 'is_active' => true, 'must_change_password' => false])->save();

        $this->actingAs($admin)->get(route('attendance.index', ['range' => 'month']))->assertOk()
            ->assertSee('Attendance sheets')
            ->assertSee('name="from"', false)
            ->assertViewHas('calendar', null);
    }
}
