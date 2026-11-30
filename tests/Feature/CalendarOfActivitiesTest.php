<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\SchoolActivity;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\DashboardStats;
use App\Services\MissingSheets;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Calendar of Activities (planned days, entered in advance by the registrar or administrator) and "No class" on the
 * attendance sheet (sudden suspensions, marked by the teacher). Together they replace the old Holidays page.
 */
class CalendarOfActivitiesTest extends TestCase
{
    use RefreshDatabase;

    private const TODAY = '2026-11-12';   // a Thursday; the class meets on Mondays and Wednesdays

    private Term $term;
    private User $teacher;
    private User $registrar;
    private User $admin;
    private User $studentUser;
    private Student $student;
    private ClassOffering $class;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(self::TODAY . ' 10:00:00');

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => '2026-08-01', 'end_date' => '2027-05-31', 'is_current' => true]);
        $this->term = Term::create(['academic_year_id' => $year->id, 'name' => '1st Semester', 'start_date' => '2026-11-02', 'end_date' => '2026-12-18', 'is_current' => true]);
        $program = Program::create(['code' => 'BSCS', 'name' => 'BS Computer Science']);
        $this->teacher = $this->makeUser('teacher');
        $this->registrar = $this->makeUser('registrar');
        $this->admin = $this->makeUser('admin');

        $subject = Subject::create(['code' => 'CS101', 'title' => 'Intro', 'units' => 3]);
        $this->class = ClassOffering::create(['term_id' => $this->term->id, 'subject_id' => $subject->id, 'section' => 'A',
            'class_code' => 'CL-1', 'teacher_id' => $this->teacher->id, 'capacity' => 40]);
        foreach ([1, 3] as $day) {
            $this->class->meetings()->create(['day_of_week' => $day, 'start_time' => '08:00', 'end_time' => '09:30', 'room' => 'Room 101']);
        }

        $this->studentUser = $this->makeUser('student');
        $this->student = Student::create(['student_number' => '2026-0001', 'first_name' => 'Ana', 'last_name' => 'Reyes', 'status' => 'active',
            'gender' => 'Female', 'birth_date' => '2006-01-01', 'program_id' => $program->id, 'year_level' => 1, 'user_id' => $this->studentUser->id]);
        Enrollment::create(['student_id' => $this->student->id, 'class_offering_id' => $this->class->id, 'status' => 'enrolled',
            'requested_at' => '2026-11-01', 'enrolled_at' => '2026-11-01']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'is_active' => true, 'must_change_password' => false])->save();

        return $user;
    }

    private function missing(): array
    {
        return MissingSheets::find(collect([$this->class->load(['term', 'meetings'])]))
            ->map(fn ($row) => $row['date']->toDateString())->all();
    }

    // ---------- Calendar of Activities ----------

    public function test_everyone_sees_the_calendar_but_only_the_registrar_and_admin_change_it(): void
    {
        SchoolActivity::create(['title' => 'Foundation Day', 'type' => 'event', 'start_date' => '2026-11-20', 'end_date' => '2026-11-20']);

        foreach ([$this->admin, $this->registrar, $this->teacher, $this->studentUser] as $user) {
            $this->actingAs($user)->get(route('calendar.index'))->assertOk()->assertSee('Foundation Day');
        }
        $this->actingAs($this->registrar)->get(route('calendar.index'))->assertSee('Add activity');
        $this->actingAs($this->teacher)->get(route('calendar.index'))->assertDontSee('Add activity');

        $activity = ['title' => 'Intramurals', 'type' => 'event', 'start_date' => '2026-11-25', 'end_date' => '2026-11-27'];
        $this->actingAs($this->teacher)->post(route('calendar.store'), $activity)->assertForbidden();
        $this->actingAs($this->studentUser)->post(route('calendar.store'), $activity)->assertForbidden();
        $this->actingAs($this->registrar)->post(route('calendar.store'), $activity)
            ->assertRedirect(route('calendar.index', ['month' => '2026-11']));
        $this->assertDatabaseHas('audit_logs', ['action' => 'activity.created']);
    }

    public function test_a_no_classes_activity_covers_every_day_of_it_and_an_ordinary_one_changes_nothing(): void
    {
        // Wed Nov 4 to Mon Nov 9: two meetings off. Mon Nov 2 and Wed Nov 11 are still expected.
        SchoolActivity::create(['title' => 'Typhoon break', 'type' => 'other', 'start_date' => '2026-11-04', 'end_date' => '2026-11-09', 'no_classes' => true]);
        SchoolActivity::create(['title' => 'Sports fest', 'type' => 'event', 'start_date' => '2026-11-11', 'end_date' => '2026-11-11', 'no_classes' => false]);

        $this->assertSame(['2026-11-02', '2026-11-11'], $this->missing());
        $this->assertNotEmpty(AttendanceService::dateProblems($this->class, Carbon::parse('2026-11-09')));
        $this->assertEmpty(AttendanceService::dateProblems($this->class, Carbon::parse('2026-11-11')));
        $this->assertSame(['2026-11-11', '2026-11-02'], array_map(fn ($d) => $d['date']->toDateString(), AttendanceService::classDays($this->class)));
    }

    public function test_the_calendar_shows_a_teachers_classes_but_not_on_days_without_classes(): void
    {
        SchoolActivity::create(['title' => 'Holiday', 'type' => 'holiday', 'start_date' => '2026-11-30', 'end_date' => '2026-11-30', 'no_classes' => true]);

        $html = $this->actingAs($this->teacher)->get(route('calendar.index', ['month' => '2026-11']))->assertOk()->getContent();
        $this->assertGreaterThanOrEqual(8, substr_count($html, '8:00 CS101'));   // Mon/Wed meetings in the month grid
        $this->assertStringContainsString('1st Semester starts', $html);

        // Nov 30 is a Monday but has no classes: the class is not listed that day.
        preg_match('/<div class="cal-date">30<\/div>(.*?)<\/div>\s*<\/div>/s', $html, $cell);
        $this->assertStringNotContainsString('CS101', $cell[1] ?? '');
    }

    // ---------- "No class" on the attendance sheet ----------

    public function test_the_teacher_marks_a_sudden_suspension_and_it_is_not_a_missed_sheet(): void
    {
        $this->assertContains('2026-11-11', $this->missing());

        $this->actingAs($this->teacher)->get(route('attendance.sheet', ['class_offering' => $this->class->id, 'date' => '2026-11-11']))
            ->assertOk()->assertSee('No class this day')->assertSee('id="noClassModal"', false);

        $this->actingAs($this->teacher)->post(route('attendance.no-class'), [
            'class_offering' => $this->class->id, 'date' => '2026-11-11', 'no_class_reason' => 'Class suspension', 'no_class_note' => 'Typhoon signal no. 2',
        ])->assertRedirect()->assertSessionHas('success');

        $session = AttendanceSession::firstOrFail();
        $this->assertSame('Class suspension: Typhoon signal no. 2', $session->no_class_reason);
        $this->assertSame(0, $session->records()->count());
        $this->assertNotContains('2026-11-11', $this->missing());
        $this->assertDatabaseHas('audit_logs', ['action' => 'attendance.no_class']);

        // The sheet, the attendance list and the student's page all say so.
        $this->actingAs($this->teacher)->get(route('attendance.sheet', ['class_offering' => $this->class->id, 'date' => '2026-11-11']))
            ->assertSee('No class on Wednesday, November 11')->assertSee('Typhoon signal no. 2')->assertSee('The class met after all');
        $this->actingAs($this->studentUser)->get(route('student.attendance.show', $this->class))->assertOk()
            ->assertSee('No class')->assertSee('Typhoon signal no. 2');
    }

    public function test_no_class_counts_for_nobody_and_is_not_a_sheet_in_reports(): void
    {
        AttendanceService::markNoClass($this->teacher, $this->class, Carbon::parse('2026-11-11'), 'Teacher absent');
        $this->actingAs($this->teacher)->post(route('attendance.save'), [
            'class_offering' => $this->class->id, 'date' => '2026-11-09', 'rows' => [$this->student->id => ['status' => 'present']],
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, AttendanceRecord::count());
        $this->assertSame(1, AttendanceSession::held()->count());

        $report = \App\Services\ReportService::build('class-summary', $this->admin, ['term_id' => $this->term->id]);
        $row = collect($report->rows)->firstWhere(0, 'CL-1');
        $this->assertSame(1, $row[4]);   // Sheets: the held meeting only
        $this->assertSame(1, $row[5]);   // Present
    }

    public function test_it_can_be_undone_or_replaced_by_taking_attendance(): void
    {
        $date = ['class_offering' => $this->class->id, 'date' => '2026-11-11'];
        $this->actingAs($this->teacher)->post(route('attendance.no-class'), $date + ['no_class_reason' => 'Holiday']);

        // Undo: the meeting is waiting for its sheet again.
        $this->actingAs($this->teacher)->delete(route('attendance.no-class.undo'), $date)->assertSessionHas('success');
        $this->assertSame(0, AttendanceSession::count());
        $this->assertContains('2026-11-11', $this->missing());

        // Marked again, then attendance is taken after all: the mark goes and the sheet is a normal one.
        $this->actingAs($this->teacher)->post(route('attendance.no-class'), $date + ['no_class_reason' => 'Holiday']);
        $this->actingAs($this->teacher)->post(route('attendance.save'), $date + ['rows' => [$this->student->id => ['status' => 'late']]])
            ->assertSessionHasNoErrors();
        $session = AttendanceSession::firstOrFail();
        $this->assertNull($session->no_class_reason);
        $this->assertSame('late', $session->records()->value('status'));
    }

    public function test_it_is_refused_once_attendance_is_recorded_and_for_the_registrar(): void
    {
        $date = ['class_offering' => $this->class->id, 'date' => '2026-11-11'];
        $this->actingAs($this->teacher)->post(route('attendance.save'), $date + ['rows' => [$this->student->id => ['status' => 'present']]]);

        $this->actingAs($this->teacher)->post(route('attendance.no-class'), $date + ['no_class_reason' => 'Holiday'])
            ->assertSessionHasErrors('sheet');
        $this->assertNull(AttendanceSession::firstOrFail()->no_class_reason);

        $this->actingAs($this->registrar)->post(route('attendance.no-class'), ['class_offering' => $this->class->id, 'date' => '2026-11-09', 'no_class_reason' => 'Holiday'])
            ->assertForbidden();
    }

    public function test_today_marked_no_class_counts_as_handled_on_the_dashboard(): void
    {
        Carbon::setTestNow('2026-11-11 10:00:00');
        AttendanceService::markNoClass($this->teacher, $this->class, today(), 'Class suspension');

        $today = DashboardStats::today($this->term, $this->teacher->id);
        $this->assertSame(1, $today['expected']);
        $this->assertSame(1, $today['recorded']);
        $this->assertTrue($today['classes']->first()['no_class']);
    }
}
