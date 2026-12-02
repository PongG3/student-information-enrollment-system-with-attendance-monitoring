<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeSheet;
use App\Models\Program;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Notifications\Notice;
use App\Services\EnrollmentRules;
use App\Support\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Enrolling a whole block in one step, the rule against retaking a passed subject, the grade submission deadline,
 * and the absence limit shown on the grade sheet.
 */
class BlockEnrollmentAndGradeRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $registrar;
    private User $admin;
    private User $teacher;
    private Program $program;
    private Term $past;
    private Term $term;
    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => '2026-06-01', 'end_date' => '2027-05-31', 'is_current' => true]);
        $this->past = Term::create(['academic_year_id' => $year->id, 'name' => 'Mid-Year', 'start_date' => '2026-06-01', 'end_date' => '2026-07-31']);
        $this->term = Term::create(['academic_year_id' => $year->id, 'name' => '1st Semester', 'start_date' => '2026-08-03', 'end_date' => '2026-12-18',
            'is_current' => true, 'enrollment_open' => true]);
        $this->program = Program::create(['code' => 'BSCS', 'name' => 'BS Computer Science']);

        $this->registrar = $this->makeUser('registrar');
        $this->admin = $this->makeUser('admin');
        $this->teacher = $this->makeUser('teacher');
        $this->student = Student::create(['student_number' => '2026-0001', 'first_name' => 'Ana', 'last_name' => 'Reyes', 'status' => 'active',
            'gender' => 'Female', 'birth_date' => '2006-01-01', 'program_id' => $this->program->id, 'year_level' => 1, 'section' => 'A', 'email' => 'ana@example.test']);
    }

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'is_active' => true, 'must_change_password' => false])->save();

        return $user;
    }

    private function makeClass(string $code, Term $term, array $extra = []): ClassOffering
    {
        $subject = Subject::firstOrCreate(['code' => $code], ['title' => $code . ' title', 'units' => 3]);

        return ClassOffering::create(array_merge(['term_id' => $term->id, 'subject_id' => $subject->id, 'section' => 'A',
            'class_code' => 'C-' . $code . '-' . $term->id . ($extra['section'] ?? ''), 'teacher_id' => $this->teacher->id, 'capacity' => 40, 'status' => 'open'], $extra));
    }

    private function enrolled(ClassOffering $class, ?Student $student = null): Enrollment
    {
        return Enrollment::create(['student_id' => ($student ?? $this->student)->id, 'class_offering_id' => $class->id, 'status' => 'enrolled',
            'requested_at' => now(), 'enrolled_at' => now()]);
    }

    // ---------- Block enrollment ----------

    public function test_the_registrar_enrolls_the_whole_block_in_one_step(): void
    {
        $block = ['program_id' => $this->program->id, 'year_level' => 1];
        $a = $this->makeClass('PROG1', $this->term, $block);
        $b = $this->makeClass('MATH1', $this->term, $block);
        $other = $this->makeClass('ENG1', $this->term, $block + ['section' => 'B']);

        $this->actingAs($this->registrar)->get(route('enrollments.create', ['student' => $this->student->id]))->assertOk()
            ->assertSee('Choose all BSCS 1-A classes (2)')->assertSee('Their block')->assertSee('Enroll now');

        $this->actingAs($this->registrar)->post(route('enrollments.store'), ['student_id' => $this->student->id, 'class_ids' => [$a->id, $b->id], 'enroll_now' => 1])
            ->assertRedirect(route('students.show', ['student' => $this->student, 'tab' => 'enrollments']))
            ->assertSessionHas('success', 'Enrolled in 2 classes. The student was emailed.');

        $this->assertSame(['enrolled', 'enrolled'], Enrollment::where('student_id', $this->student->id)->orderBy('id')->pluck('status')->all());
        $this->assertNotNull(Enrollment::where('class_offering_id', $a->id)->value('enrolled_at'));
        $this->assertSame(0, Enrollment::where('class_offering_id', $other->id)->count());

        // One email listing both classes, not one per class.
        $mails = collect(Notification::sentNotifications())->flatten(3)->filter(fn ($n) => ($n['notification'] ?? null) instanceof Notice);
        $this->assertCount(1, $mails);
        $this->assertSame('You are enrolled in 2 classes', $mails->first()['notification']->subject);
    }

    public function test_enroll_now_saves_nothing_when_one_class_breaks_a_rule(): void
    {
        $passed = $this->makeClass('PROG1', $this->past);
        $grade = $this->enrolled($passed);
        Grade::create(['enrollment_id' => $grade->id, 'midterm' => 2.00, 'final' => 2.00, 'rating' => 2.00]);
        GradeSheet::create(['class_offering_id' => $passed->id, 'status' => 'approved']);

        $again = $this->makeClass('PROG1', $this->term);
        $fine = $this->makeClass('MATH1', $this->term);

        $this->actingAs($this->registrar)->post(route('enrollments.store'), ['student_id' => $this->student->id, 'class_ids' => [$again->id, $fine->id], 'enroll_now' => 1])
            ->assertSessionHasErrors('enrollment');
        $this->assertSame(1, Enrollment::count());   // only the old one
    }

    // ---------- Enrolled after the grades went in ----------

    public function test_a_student_enrolled_after_the_grades_went_in_is_not_left_without_a_grade(): void
    {
        // Submitted, not yet approved: the sheet goes back to the teacher so the new student gets a grade.
        $submitted = $this->makeClass('PROG1', $this->term);
        GradeSheet::create(['class_offering_id' => $submitted->id, 'status' => 'submitted']);
        $late = Enrollment::create(['student_id' => $this->student->id, 'class_offering_id' => $submitted->id, 'status' => 'approved', 'requested_at' => now()]);
        \App\Services\EnrollmentWorkflow::enroll($late, $this->registrar, notify: false);

        $sheet = GradeSheet::where('class_offering_id', $submitted->id)->first();
        $this->assertSame('returned', $sheet->status);
        $this->assertSame('Reyes, Ana was enrolled after the grades were submitted. Add their grade and submit again.', $sheet->return_note);

        // Already approved: the other grades stay official, and the registrar is told who has no grade.
        $approved = $this->makeClass('MATH1', $this->term);
        $classmate = Student::create(['student_number' => '2026-0002', 'first_name' => 'Ben', 'last_name' => 'Cruz', 'status' => 'active',
            'gender' => 'Male', 'birth_date' => '2006-01-01', 'program_id' => $this->program->id, 'year_level' => 1, 'section' => 'A']);
        Grade::create(['enrollment_id' => $this->enrolled($approved, $classmate)->id, 'midterm' => 2.00, 'final' => 2.00, 'rating' => 2.00]);
        GradeSheet::create(['class_offering_id' => $approved->id, 'status' => 'approved']);
        $late = Enrollment::create(['student_id' => $this->student->id, 'class_offering_id' => $approved->id, 'status' => 'approved', 'requested_at' => now()]);
        \App\Services\EnrollmentWorkflow::enroll($late, $this->registrar, notify: false);

        $this->assertSame('approved', GradeSheet::where('class_offering_id', $approved->id)->value('status'));
        $this->assertSame([$approved->id], GradeSheet::withStudentsMissingGrades()->pluck('class_offering_id')->all());
        $this->actingAs($this->registrar)->get(route('grades.show', $approved))->assertOk()->assertSee('No grade yet:')->assertSee('Reyes, Ana');
    }

    // ---------- No retaking a passed subject ----------

    public function test_a_passed_subject_cannot_be_taken_again_but_a_failed_one_can(): void
    {
        $prog = $this->makeClass('PROG1', $this->past);
        $math = $this->makeClass('MATH1', $this->past);
        foreach ([[$prog, 1.75], [$math, 5.00]] as [$class, $rating]) {
            Grade::create(['enrollment_id' => $this->enrolled($class)->id, 'midterm' => $rating, 'final' => $rating, 'rating' => $rating]);
            GradeSheet::create(['class_offering_id' => $class->id, 'status' => 'approved']);
        }

        $this->assertContains('PROG1 is already passed (grade 1.75).', EnrollmentRules::check($this->student, $this->makeClass('PROG1', $this->term)));
        $this->assertSame([], EnrollmentRules::check($this->student, $this->makeClass('MATH1', $this->term)));
    }

    // ---------- Grade submission deadline ----------

    public function test_the_admin_sets_a_grade_deadline_and_late_classes_are_flagged(): void
    {
        $this->actingAs($this->admin)->put(route('terms.update', $this->term), [
            'academic_year_id' => $this->term->academic_year_id, 'name' => '1st Semester',
            'start_date' => '2026-08-03', 'end_date' => '2026-12-18', 'grades_due_on' => today()->addDays(3)->toDateString(),
        ])->assertRedirect(route('academic-years.index'));
        $this->assertSame(today()->addDays(3)->toDateString(), $this->term->fresh()->grades_due_on->toDateString());

        $class = $this->makeClass('PROG1', $this->term);
        $this->enrolled($class);

        // Due within a week: the teacher is reminded; the registrar is not told yet.
        Navigation::refreshNotifications();
        $labels = collect(Navigation::notifications($this->teacher))->pluck('label');
        $this->assertTrue($labels->contains(fn ($l) => str_starts_with($l, 'Grades for PROG1 are due')));
        $this->assertFalse(collect(Navigation::notifications($this->registrar))->pluck('label')->contains(fn ($l) => str_contains($l, 'not submitted their grades')));

        // Past the date: late for both.
        $this->term->update(['grades_due_on' => today()->subDay()]);
        Navigation::refreshNotifications();
        $this->assertTrue(collect(Navigation::notifications($this->teacher))->pluck('label')->contains(fn ($l) => str_starts_with($l, 'Your grades for PROG1 are late')));
        $this->assertTrue(collect(Navigation::notifications($this->registrar))->pluck('label')->contains(fn ($l) => str_starts_with($l, '1 class has not submitted its grades')));
        $this->actingAs($this->registrar)->get(route('grades.index', ['status' => 'late']))->assertOk()->assertSee('C-PROG1-' . $this->term->id)->assertSee('Late');
        $this->actingAs($this->teacher)->get(route('grades.show', $class))->assertSee('Late: was due');

        // Submitted: no longer late.
        GradeSheet::create(['class_offering_id' => $class->id, 'status' => 'submitted']);
        Navigation::refreshNotifications();
        $this->assertFalse(collect(Navigation::notifications($this->teacher))->pluck('label')->contains(fn ($l) => str_contains($l, 'late')));
    }

    // ---------- Attendance on the grade sheet ----------

    public function test_students_over_the_absence_limit_are_flagged_on_the_grade_sheet(): void
    {
        $class = $this->makeClass('PROG1', $this->term);
        $this->enrolled($class);
        $ben = Student::create(['student_number' => '2026-0002', 'first_name' => 'Ben', 'last_name' => 'Cruz', 'status' => 'active',
            'gender' => 'Male', 'birth_date' => '2006-01-01', 'program_id' => $this->program->id, 'year_level' => 1]);
        $this->enrolled($class, $ben);

        // Ana absent 3 of 4 meetings; Ben always present.
        foreach (range(1, 4) as $i) {
            $session = AttendanceSession::create(['class_offering_id' => $class->id, 'session_date' => "2026-09-0{$i}", 'taken_by' => $this->teacher->id]);
            AttendanceRecord::create(['attendance_session_id' => $session->id, 'student_id' => $this->student->id, 'status' => $i === 1 ? 'present' : 'absent', 'recorded_by' => $this->teacher->id]);
            AttendanceRecord::create(['attendance_session_id' => $session->id, 'student_id' => $ben->id, 'status' => 'present', 'recorded_by' => $this->teacher->id]);
        }

        $page = $this->actingAs($this->teacher)->get(route('grades.show', $class))->assertOk();
        $page->assertSee('Over absence limit · 3 absences (75%)')->assertSee('Give DRP');
        $this->assertSame(1, substr_count($page->getContent(), 'Over absence limit ·'));
    }
}
