<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ClassOffering;
use App\Models\DropReport;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Notifications\Notice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Ending enrollments without doing it class by class: the registrar cancels all of a student's open classes in one
 * step (with or without archiving), and teachers report students who are dropping, for the registrar to confirm.
 */
class DropAndCancelTest extends TestCase
{
    use RefreshDatabase;

    private User $registrar;
    private User $teacher;
    private User $otherTeacher;
    private Student $student;
    private ClassOffering $math;
    private ClassOffering $prog;
    private Enrollment $enrolled;
    private Enrollment $pending;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => '2026-08-01', 'end_date' => '2027-05-31', 'is_current' => true]);
        $term = Term::create(['academic_year_id' => $year->id, 'name' => '1st Semester', 'start_date' => '2026-08-03', 'end_date' => '2026-12-18', 'is_current' => true]);
        $program = Program::create(['code' => 'BSCS', 'name' => 'BS Computer Science']);
        $this->registrar = $this->makeUser('registrar');
        $this->teacher = $this->makeUser('teacher');
        $this->otherTeacher = $this->makeUser('teacher');

        $this->math = $this->makeClass($term, 'MATH101', $this->teacher);
        $this->prog = $this->makeClass($term, 'CS102', $this->otherTeacher);

        $studentUser = $this->makeUser('student', 'ana@sies.test');
        $this->student = Student::create(['student_number' => '2026-0001', 'first_name' => 'Ana', 'last_name' => 'Reyes', 'status' => 'active',
            'gender' => 'Female', 'birth_date' => '2006-01-01', 'program_id' => $program->id, 'year_level' => 1, 'user_id' => $studentUser->id]);
        $this->enrolled = Enrollment::create(['student_id' => $this->student->id, 'class_offering_id' => $this->math->id, 'status' => 'enrolled',
            'requested_at' => now()->subMonth(), 'enrolled_at' => now()->subMonth()]);
        $this->pending = Enrollment::create(['student_id' => $this->student->id, 'class_offering_id' => $this->prog->id, 'status' => 'pending', 'requested_at' => now()]);
    }

    private function makeUser(string $role, ?string $email = null): User
    {
        $user = User::factory()->create($email ? ['email' => $email] : []);
        $user->forceFill(['role' => $role, 'is_active' => true, 'must_change_password' => false])->save();

        return $user;
    }

    private function makeClass(Term $term, string $code, User $teacher): ClassOffering
    {
        $subject = Subject::create(['code' => $code, 'title' => $code . ' title', 'units' => 3]);

        return ClassOffering::create(['term_id' => $term->id, 'subject_id' => $subject->id, 'section' => 'A', 'class_code' => 'C-' . $code, 'teacher_id' => $teacher->id, 'capacity' => 40]);
    }

    // ---------- Cancel all open classes ----------

    public function test_archive_lists_the_open_classes_and_cancels_them_all_in_one_step(): void
    {
        $this->actingAs($this->registrar)->get(route('students.show', $this->student))->assertOk()
            ->assertSee('id="cancelClassesModal"', false)->assertSee('Cancel 2 classes')->assertSee('Cancel all open classes (2)');

        // A reason is required.
        $this->actingAs($this->registrar)->post(route('students.cancel-open-classes', $this->student), ['cancel_reason' => '', 'archive' => 1])
            ->assertSessionHasErrors('cancel_reason');
        $this->assertSame('enrolled', $this->enrolled->fresh()->status);

        $this->actingAs($this->registrar)->post(route('students.cancel-open-classes', $this->student), ['cancel_reason' => 'Transferred to another school', 'archive' => 1])
            ->assertRedirect(route('students.index'))
            ->assertSessionHas('success', '2 classes cancelled. Student archived. Their grades and enrollments are kept, and you can restore them from the Archive.');

        $enrolled = $this->enrolled->fresh();
        $this->assertSame('cancelled', $enrolled->status);
        $this->assertNotNull($enrolled->dropped_at);                 // was enrolled: dropped as of today
        $this->assertNull($this->pending->fresh()->dropped_at);      // was only requested
        $this->assertSame('Transferred to another school', $this->pending->fresh()->status_reason);
        $this->assertTrue($this->student->fresh()->trashed());
        $this->assertSame(2, \App\Models\AuditLog::where('action', 'enrollment.cancelled')->count());

        // One email listing both, not one per class.
        $mails = collect(Notification::sentNotifications())->flatten(3)->filter(fn ($n) => ($n['notification'] ?? null) instanceof Notice
            && str_contains($n['notification']->subject ?? '', 'cancelled'));
        $this->assertCount(1, $mails);
    }

    public function test_cancel_all_without_archiving_keeps_the_record(): void
    {
        $this->actingAs($this->registrar)->post(route('students.cancel-open-classes', $this->student), ['cancel_reason' => 'Leave of absence this term'])
            ->assertRedirect(route('students.show', $this->student))->assertSessionHas('success');

        $this->assertFalse($this->student->fresh()->trashed());
        $this->assertSame(0, Enrollment::whereIn('status', ['pending', 'approved', 'enrolled'])->count());

        // With nothing open, Archive is the plain confirmation again.
        $this->actingAs($this->registrar)->get(route('students.show', $this->student))->assertDontSee('id="cancelClassesModal"', false);
        $this->actingAs($this->registrar)->delete(route('students.archive', $this->student))->assertRedirect(route('students.index'));
    }

    // ---------- Teacher drop reports ----------

    public function test_the_teacher_reports_and_the_registrar_confirms_the_drop(): void
    {
        $this->actingAs($this->teacher)->get(route('classes.show', $this->math))->assertOk()->assertSee('Report as dropping');

        $this->actingAs($this->teacher)->post(route('drop-reports.store', $this->math), [
            'enrollment_id' => $this->enrolled->id, 'drop_reason' => 'Stopped attending', 'drop_note' => 'Absent since Nov 3',
        ])->assertSessionHas('success');

        // Nothing changes yet; everyone sees it is waiting.
        $this->assertSame('enrolled', $this->enrolled->fresh()->status);
        $this->actingAs($this->teacher)->get(route('classes.show', $this->math))->assertSee('Drop reported');
        $this->actingAs($this->registrar)->get(route('drop-reports.index'))->assertOk()
            ->assertSee('Reyes, Ana')->assertSee('Stopped attending')->assertSee('Absent since Nov 3')->assertSee($this->teacher->name);
        $this->actingAs($this->registrar)->get(route('students.show', $this->student))->assertSee('Drop reported');
        $this->assertSame(1, \App\Services\MenuBadges::for($this->registrar)['pending_drop_reports']);

        $report = DropReport::firstOrFail();
        $this->actingAs($this->registrar)->post(route('drop-reports.confirm', $report))->assertSessionHas('success');

        $enrollment = $this->enrolled->fresh();
        $this->assertSame('cancelled', $enrollment->status);
        $this->assertNotNull($enrollment->dropped_at);
        $this->assertStringContainsString('Stopped attending', $enrollment->status_reason);
        $this->assertSame('confirmed', $report->fresh()->status);
        $this->assertSame(0, \App\Services\MenuBadges::for($this->registrar)['pending_drop_reports']);
    }

    public function test_the_registrar_can_decline_or_confirm_several_at_once(): void
    {
        $this->pending->update(['status' => 'enrolled', 'enrolled_at' => now()]);
        foreach ([[$this->teacher, $this->math, $this->enrolled], [$this->otherTeacher, $this->prog, $this->pending]] as [$who, $class, $enrollment]) {
            $this->actingAs($who)->post(route('drop-reports.store', $class), ['enrollment_id' => $enrollment->id, 'drop_reason' => 'Student asked to drop']);
        }
        [$first, $second] = DropReport::orderBy('id')->get()->all();

        $this->actingAs($this->registrar)->post(route('drop-reports.decline', $first), ['decision_note' => 'Approved leave until Nov 20'])->assertSessionHas('success');
        $this->assertSame('enrolled', $this->enrolled->fresh()->status);
        $this->actingAs($this->teacher)->get(route('classes.show', $this->math))->assertSee('Drop declined')->assertSee('Approved leave until Nov 20');

        $this->actingAs($this->registrar)->post(route('drop-reports.confirm-many'), ['reports' => [$first->id, $second->id]])
            ->assertSessionHas('success', 'Drop confirmed. The student was emailed.');   // the declined one is skipped
        $this->assertSame('cancelled', $this->pending->fresh()->status);
        $this->assertSame('enrolled', $this->enrolled->fresh()->status);
    }

    public function test_only_the_classs_own_teacher_reports_and_only_staff_decide(): void
    {
        $data = ['enrollment_id' => $this->enrolled->id, 'drop_reason' => 'Stopped attending'];

        $this->actingAs($this->otherTeacher)->post(route('drop-reports.store', $this->math), $data)->assertForbidden();
        $this->actingAs($this->registrar)->post(route('drop-reports.store', $this->math), $data)->assertForbidden();
        $this->actingAs($this->teacher)->post(route('drop-reports.store', $this->math), ['enrollment_id' => $this->pending->id, 'drop_reason' => 'Other'])
            ->assertSessionHas('error');   // not enrolled in this class
        $this->assertSame(0, DropReport::count());

        $this->actingAs($this->teacher)->post(route('drop-reports.store', $this->math), $data);
        $this->actingAs($this->teacher)->post(route('drop-reports.store', $this->math), $data)->assertSessionHas('warning');   // already reported
        $this->assertSame(1, DropReport::count());

        $this->actingAs($this->teacher)->get(route('drop-reports.index'))->assertForbidden();
        $this->actingAs($this->teacher)->post(route('drop-reports.confirm', DropReport::first()))->assertForbidden();
    }
}
