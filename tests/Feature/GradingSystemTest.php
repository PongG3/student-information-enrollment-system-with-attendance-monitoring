<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\AuditLog;
use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeSheet;
use App\Models\Program;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Services\EnrollmentRules;
use App\Support\GradeScale;
use App\Support\Navigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Grades: the teacher enters midterm and final grades (1.00–5.00 or a percentage, or INC / DRP) and submits them;
 * the registrar approves (official, shown to the student, counted for prerequisites) or returns them with a note.
 */
class GradingSystemTest extends TestCase
{
    use RefreshDatabase;

    private User $registrar;
    private User $teacher;
    private User $otherTeacher;
    private User $studentUser;
    private Student $ana;
    private Student $ben;
    private Term $term;
    private Term $nextTerm;
    private ClassOffering $prog1;
    private Enrollment $anaProg1;
    private Enrollment $benProg1;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => '2026-08-01', 'end_date' => '2027-05-31', 'is_current' => true]);
        $this->term = Term::create(['academic_year_id' => $year->id, 'name' => '1st Semester', 'start_date' => '2026-08-03', 'end_date' => '2026-12-18', 'is_current' => true]);
        $this->nextTerm = Term::create(['academic_year_id' => $year->id, 'name' => '2nd Semester', 'start_date' => '2027-01-11', 'end_date' => '2027-05-21', 'enrollment_open' => true]);
        $program = Program::create(['code' => 'BSCS', 'name' => 'BS Computer Science']);

        $this->registrar = $this->makeUser('registrar');
        $this->teacher = $this->makeUser('teacher');
        $this->otherTeacher = $this->makeUser('teacher');
        $this->studentUser = $this->makeUser('student', 'ana@sies.test');

        $subject = Subject::create(['code' => 'DCIT 22', 'title' => 'Computer Programming 1', 'units' => 3]);
        $this->prog1 = ClassOffering::create(['term_id' => $this->term->id, 'subject_id' => $subject->id, 'section' => 'A',
            'class_code' => '202610001', 'teacher_id' => $this->teacher->id, 'capacity' => 40]);

        $this->ana = $this->makeStudent('2026-0001', 'Ana', 'Reyes', $program, $this->studentUser);
        $this->ben = $this->makeStudent('2026-0002', 'Ben', 'Cruz', $program);
        $this->anaProg1 = $this->enroll($this->ana, $this->prog1);
        $this->benProg1 = $this->enroll($this->ben, $this->prog1);
    }

    private function makeUser(string $role, ?string $email = null): User
    {
        $user = User::factory()->create($email ? ['email' => $email] : []);
        $user->forceFill(['role' => $role, 'is_active' => true, 'must_change_password' => false])->save();

        return $user;
    }

    private function makeStudent(string $number, string $first, string $last, Program $program, ?User $user = null): Student
    {
        return Student::create(['student_number' => $number, 'first_name' => $first, 'last_name' => $last, 'status' => 'active',
            'gender' => 'Female', 'birth_date' => '2006-01-01', 'program_id' => $program->id, 'year_level' => 1, 'user_id' => $user?->id]);
    }

    private function enroll(Student $student, ClassOffering $class): Enrollment
    {
        return Enrollment::create(['student_id' => $student->id, 'class_offering_id' => $class->id, 'status' => 'enrolled',
            'requested_at' => now()->subMonth(), 'enrolled_at' => now()->subMonth()]);
    }

    private function grades(array $ana, array $ben): array
    {
        return ['grades' => [$this->anaProg1->id => $ana, $this->benProg1->id => $ben]];
    }

    // ---------- The scale ----------

    public function test_the_scale_parses_grades_and_percentages_and_computes_the_rating(): void
    {
        $this->assertSame(1.75, GradeScale::parse('1.75'));
        $this->assertSame(1.50, GradeScale::parse('92'));      // a percentage
        $this->assertSame(3.00, GradeScale::parse('75'));
        $this->assertSame(5.00, GradeScale::parse('74'));
        $this->assertFalse(GradeScale::parse('1.3'));         // not on the scale
        $this->assertFalse(GradeScale::parse('4'));
        $this->assertFalse(GradeScale::parse('abc'));
        $this->assertNull(GradeScale::parse(''));

        $this->assertSame(1.50, GradeScale::rating(1.25, 1.75));
        $this->assertSame(1.25, GradeScale::rating(1.00, 1.50));   // 1.25 exactly
        $this->assertSame(1.00, GradeScale::rating(1.00, 1.25));   // 1.125: a tie goes to the better grade
        $this->assertSame(2.75, GradeScale::rating(2.75, 3.00));   // 2.875: a tie, the better grade
        $this->assertSame(3.00, GradeScale::rating(3.00, 3.00));
        $this->assertSame(5.00, GradeScale::rating(3.00, 5.00));   // average 4.00: failed
        $this->assertNull(GradeScale::rating(2.00, null));
        $this->assertSame('Passed', GradeScale::remark(3.00));
        $this->assertSame('Failed', GradeScale::remark(5.00));
        $this->assertSame('Incomplete', GradeScale::remark(null, 'INC'));
    }

    // ---------- Teacher ----------

    public function test_the_teacher_saves_a_draft_then_submits(): void
    {
        $this->actingAs($this->teacher)->get(route('grades.show', $this->prog1))->assertOk()
            ->assertSee('Reyes, Ana')->assertSee('Cruz, Ben')->assertSee('Submit to registrar')->assertSee('Not started');

        // A draft may be incomplete; a percentage is converted.
        $this->actingAs($this->teacher)->put(route('grades.save', $this->prog1), $this->grades(['midterm' => '92', 'final' => ''], ['midterm' => '2.00', 'final' => '2.50']) + ['action' => 'save'])
            ->assertRedirect(route('grades.show', $this->prog1))->assertSessionHas('success');
        $ana = $this->anaProg1->grade()->first();
        $this->assertSame(1.50, $ana->midterm);
        $this->assertNull($ana->rating);
        $this->assertSame(2.25, $this->benProg1->grade()->first()->rating);
        $this->assertSame('draft', $this->prog1->gradeSheet()->first()->status);

        // Submitting needs every student complete.
        $this->actingAs($this->teacher)->put(route('grades.save', $this->prog1), $this->grades(['midterm' => '1.50', 'final' => ''], ['midterm' => '2.00', 'final' => '2.50']) + ['action' => 'submit'])
            ->assertSessionHasErrors("grades.{$this->anaProg1->id}.final");
        $this->assertSame('draft', $this->prog1->gradeSheet()->first()->status);

        // An invalid grade is refused.
        $this->actingAs($this->teacher)->put(route('grades.save', $this->prog1), $this->grades(['midterm' => '1.3', 'final' => '2'], ['special' => 'INC']) + ['action' => 'save'])
            ->assertSessionHasErrors("grades.{$this->anaProg1->id}.midterm");

        $this->actingAs($this->teacher)->put(route('grades.save', $this->prog1), $this->grades(['midterm' => '1.50', 'final' => '1.75'], ['special' => 'INC']) + ['action' => 'submit'])
            ->assertSessionHas('success');
        $sheet = $this->prog1->gradeSheet()->first();
        $this->assertSame('submitted', $sheet->status);
        $this->assertSame($this->teacher->id, $sheet->submitted_by);
        $this->assertSame('INC', $this->benProg1->grade()->first()->special);
        $this->assertNull($this->benProg1->grade()->first()->rating);
        $this->assertSame(1, AuditLog::where('action', 'grades.submitted')->count());

        // Locked once submitted.
        $this->actingAs($this->teacher)->put(route('grades.save', $this->prog1), $this->grades(['midterm' => '1.00', 'final' => '1.00'], ['special' => 'INC']) + ['action' => 'save'])
            ->assertSessionHas('error');
        $this->assertSame(1.50, $this->anaProg1->grade()->first()->midterm);
        $this->actingAs($this->teacher)->get(route('grades.show', $this->prog1))->assertDontSee('Submit to registrar');
    }

    public function test_only_the_class_teacher_enters_grades(): void
    {
        $this->actingAs($this->otherTeacher)->get(route('grades.show', $this->prog1))->assertForbidden();
        $this->actingAs($this->otherTeacher)->put(route('grades.save', $this->prog1), $this->grades(['midterm' => '1', 'final' => '1'], ['midterm' => '1', 'final' => '1']))->assertForbidden();
        $this->actingAs($this->registrar)->put(route('grades.save', $this->prog1), $this->grades(['midterm' => '1', 'final' => '1'], ['midterm' => '1', 'final' => '1']))->assertForbidden();
        $this->actingAs($this->studentUser)->get(route('grades.show', $this->prog1))->assertForbidden();
        $this->assertSame(0, Grade::count());

        // The registrar can read the sheet but not edit it.
        $this->actingAs($this->registrar)->get(route('grades.show', $this->prog1))->assertOk()->assertDontSee('Submit to registrar');
    }

    // ---------- Registrar ----------

    private function submitted(): GradeSheet
    {
        $this->actingAs($this->teacher)->put(route('grades.save', $this->prog1),
            $this->grades(['midterm' => '1.50', 'final' => '1.75'], ['midterm' => '3.00', 'final' => '5.00']) + ['action' => 'submit']);

        return $this->prog1->gradeSheet()->first();
    }

    public function test_the_registrar_approves_and_the_student_sees_the_grades(): void
    {
        $sheet = $this->submitted();

        // Before approval the student sees nothing.
        $this->actingAs($this->studentUser)->get(route('student.grades'))->assertOk()->assertSee('No grades yet');

        $this->actingAs($this->registrar)->get(route('grades.index'))->assertOk()->assertSee('202610001')->assertSee('Review');
        // Search by class code, subject or teacher.
        $this->actingAs($this->registrar)->get(route('grades.index', ['search' => 'DCIT 22']))->assertOk()->assertSee('202610001');
        $this->actingAs($this->registrar)->get(route('grades.index', ['search' => 'nothing like this']))->assertOk()->assertDontSee('202610001')->assertSee('No grade sheets match');
        Navigation::refreshNotifications();
        $this->assertTrue(collect(Navigation::notifications($this->registrar))->contains(fn ($i) => str_contains($i['label'], 'Grade sheet awaiting approval')));

        $this->actingAs($this->registrar)->post(route('grades.approve', $sheet))->assertSessionHas('success');
        $sheet->refresh();
        $this->assertSame('approved', $sheet->status);
        $this->assertSame($this->registrar->id, $sheet->reviewed_by);

        // The student is told, until they open My Grades.
        Navigation::refreshNotifications();
        $this->assertTrue(collect(Navigation::notifications($this->studentUser))->contains(fn ($i) => $i['label'] === 'A new grade has been posted.'));
        $this->actingAs($this->studentUser)->get(route('student.grades'))->assertOk()
            ->assertSee('DCIT 22')->assertSee('1.75')->assertSee('Passed')->assertSee('Report of grades')->assertSee('Export');
        $this->assertFalse(collect(Navigation::notifications($this->studentUser))->contains(fn ($i) => str_contains($i['label'], 'grade')));

        // Ben: 3.00 and 5.00 average 4.00, failed.
        $this->assertSame(5.00, $this->benProg1->grade()->first()->rating);

        // The report of grades downloads for the student and the registrar.
        $this->actingAs($this->studentUser)->get(route('student.grades.report'))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->registrar)->get(route('students.grades-report', $this->ben))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->registrar)->get(route('students.show', $this->ana))->assertOk()->assertSee('Report of grades');
    }

    public function test_the_registrar_returns_or_reopens_with_a_reason(): void
    {
        $sheet = $this->submitted();

        $this->actingAs($this->registrar)->post(route('grades.return', $sheet), ['return_note' => ''])->assertSessionHasErrors('return_note');
        $this->actingAs($this->registrar)->post(route('grades.return', $sheet), ['return_note' => 'Check the final grade of Cruz, Ben'])->assertSessionHas('success');
        $this->assertSame('returned', $sheet->fresh()->status);

        // The teacher is told, and can edit again.
        Navigation::refreshNotifications();
        $this->assertTrue(collect(Navigation::notifications($this->teacher))->contains(fn ($i) => str_contains($i['label'], 'returned your grades for DCIT 22')));
        $this->actingAs($this->teacher)->get(route('grades.show', $this->prog1))->assertSee('Check the final grade of Cruz, Ben')->assertSee('Submit to registrar');
        $this->actingAs($this->teacher)->put(route('grades.save', $this->prog1),
            $this->grades(['midterm' => '1.50', 'final' => '1.75'], ['midterm' => '3.00', 'final' => '3.00']) + ['action' => 'submit'])->assertSessionHas('success');
        $this->actingAs($this->registrar)->post(route('grades.approve', $sheet))->assertSessionHas('success');

        // Reopening approved grades also needs a reason; then they are no longer official.
        $this->actingAs($this->registrar)->post(route('grades.return', $sheet), ['return_note' => 'Teacher asked to correct a grade'])->assertSessionHas('success');
        $this->assertSame('returned', $sheet->fresh()->status);
        $this->assertSame(1, AuditLog::where('action', 'grades.reopened')->count());
        $this->actingAs($this->studentUser)->get(route('student.grades'))->assertSee('No grades yet');
    }

    // ---------- Prerequisites ----------

    public function test_a_failed_prerequisite_blocks_the_next_subject_once_grades_are_approved(): void
    {
        $prog2 = Subject::create(['code' => 'DCIT 23', 'title' => 'Computer Programming 2', 'units' => 3]);
        $prog2->prerequisites()->attach($this->prog1->subject_id);
        $next = ClassOffering::create(['term_id' => $this->nextTerm->id, 'subject_id' => $prog2->id, 'section' => 'A',
            'class_code' => '202620001', 'teacher_id' => $this->teacher->id, 'capacity' => 40]);
        $hasPrereqProblem = fn (Student $s) => collect(EnrollmentRules::check($s, $next))->contains(fn ($p) => str_contains($p, 'needs DCIT 22'));

        // Before the grades are approved, finishing the term counts.
        $sheet = $this->submitted();
        $this->assertFalse($hasPrereqProblem($this->ana));
        $this->assertFalse($hasPrereqProblem($this->ben));

        $this->actingAs($this->registrar)->post(route('grades.approve', $sheet));
        $this->assertFalse($hasPrereqProblem($this->ana));   // 1.75 passed
        $this->assertTrue($hasPrereqProblem($this->ben));    // 5.00 failed
        $this->assertContains('DCIT 23 needs DCIT 22 passed first (DCIT 22 was not passed).', EnrollmentRules::check($this->ben, $next));
    }
}
