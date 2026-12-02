<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ClassOffering;
use App\Models\CreditedSubject;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeSheet;
use App\Models\Program;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Services\CurriculumChecklist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The curriculum checklist: every subject of the student's curriculum with where the student stands in it. */
class CurriculumChecklistTest extends TestCase
{
    use RefreshDatabase;

    private User $registrar;
    private User $teacher;
    private User $studentUser;
    private Student $student;
    private Term $past;
    private Term $now;
    private Program $program;
    private array $subjects = [];

    protected function setUp(): void
    {
        parent::setUp();

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => '2026-08-01', 'end_date' => '2027-05-31', 'is_current' => true]);
        $this->past = Term::create(['academic_year_id' => $year->id, 'name' => '1st Semester', 'start_date' => '2026-08-03', 'end_date' => '2026-11-30']);
        $this->now = Term::create(['academic_year_id' => $year->id, 'name' => '2nd Semester', 'start_date' => '2026-12-01', 'end_date' => '2027-05-21', 'is_current' => true]);
        $this->program = Program::create(['code' => 'BSCS', 'name' => 'BS Computer Science']);

        $this->registrar = $this->makeUser('registrar');
        $this->teacher = $this->makeUser('teacher');
        $this->studentUser = $this->makeUser('student');
        $this->student = Student::create(['student_number' => '2026-0001', 'first_name' => 'Ana', 'last_name' => 'Reyes', 'status' => 'active',
            'gender' => 'Female', 'birth_date' => '2006-01-01', 'program_id' => $this->program->id, 'year_level' => 1, 'user_id' => $this->studentUser->id]);

        // 1st year 1st sem: PROG1 (passed), MATH1 (failed), GNED1 (credited), ORIENT (not taken, non-credit)
        // 1st year 2nd sem: PROG2 needs PROG1 (taking), CALC needs MATH1 (not taken, blocked), ETHICS (not taken, open)
        // 3rd year: THESIS needs 3rd year standing.
        foreach ([['PROG1', 1, 1, true], ['MATH1', 1, 1, true], ['GNED1', 1, 1, true], ['ORIENT', 1, 1, false],
            ['PROG2', 1, 2, true], ['CALC', 1, 2, true], ['ETHICS', 1, 2, true], ['THESIS', 3, 1, true]] as $i => [$code, $y, $sem, $credit]) {
            $subject = Subject::create(['code' => $code, 'title' => $code . ' title', 'units' => 3, 'lec_units' => 3, 'is_credit' => $credit]);
            $this->program->subjects()->attach($subject->id, ['year_level' => $y, 'semester' => $sem, 'sort_order' => $i]);
            $this->subjects[$code] = $subject;
        }
        $this->subjects['PROG2']->prerequisites()->attach($this->subjects['PROG1']->id);
        $this->subjects['CALC']->prerequisites()->attach($this->subjects['MATH1']->id);
        $this->program->subjects()->updateExistingPivot($this->subjects['THESIS']->id, ['standing_year' => 3]);

        $this->graded('PROG1', 1.75);
        $this->graded('MATH1', 5.00);
        $this->enroll('PROG2', $this->now);
        CreditedSubject::create(['student_id' => $this->student->id, 'subject_id' => $this->subjects['GNED1']->id, 'school' => 'Old College', 'credited_by' => $this->registrar->id]);
    }

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'is_active' => true, 'must_change_password' => false])->save();

        return $user;
    }

    private function enroll(string $code, Term $term): Enrollment
    {
        $class = ClassOffering::create(['term_id' => $term->id, 'subject_id' => $this->subjects[$code]->id, 'section' => 'A',
            'class_code' => 'C-' . $code . $term->id, 'teacher_id' => $this->teacher->id, 'capacity' => 40]);

        return Enrollment::create(['student_id' => $this->student->id, 'class_offering_id' => $class->id, 'status' => 'enrolled',
            'requested_at' => now(), 'enrolled_at' => now()]);
    }

    private function graded(string $code, float $rating): void
    {
        $enrollment = $this->enroll($code, $this->past);
        Grade::create(['enrollment_id' => $enrollment->id, 'midterm' => $rating, 'final' => $rating, 'rating' => $rating]);
        GradeSheet::create(['class_offering_id' => $enrollment->class_offering_id, 'status' => 'approved', 'reviewed_at' => now()]);
    }

    public function test_each_subject_shows_where_the_student_stands(): void
    {
        $data = CurriculumChecklist::for($this->student);
        $rows = $data['years']->flatten(2)->keyBy(fn ($r) => $r['subject']->code);

        $this->assertSame('passed', $rows['PROG1']['status']);
        $this->assertSame('1.75', $rows['PROG1']['grade']);
        $this->assertSame('failed', $rows['MATH1']['status']);
        $this->assertTrue($rows['MATH1']['can_take']);                 // may retake it
        $this->assertSame('credited', $rows['GNED1']['status']);
        $this->assertSame('Old College', $rows['GNED1']['when']);
        $this->assertSame('taking', $rows['PROG2']['status']);
        $this->assertSame('not_taken', $rows['CALC']['status']);
        $this->assertFalse($rows['CALC']['can_take']);
        $this->assertSame('MATH1', $rows['CALC']['needs']);
        $this->assertTrue($rows['ETHICS']['can_take']);
        $this->assertFalse($rows['THESIS']['can_take']);
        $this->assertSame('3rd year standing', $rows['THESIS']['needs']);

        // 7 credit subjects × 3 units; PROG1 and GNED1 earned (the non-credit ORIENT does not count).
        $this->assertSame(21.0, $data['totals']['units']);
        $this->assertSame(6.0, $data['totals']['earned']);
        $this->assertSame(28, $data['totals']['percent']);
        $this->assertSame(2, $data['totals']['done']);
        $this->assertSame(1, $data['totals']['not_passed']);
    }

    public function test_the_registrar_and_the_student_see_the_checklist_and_its_pdf(): void
    {
        $this->actingAs($this->registrar)->get(route('students.show', $this->student))->assertOk()->assertSee(route('students.checklist', $this->student));
        $this->actingAs($this->registrar)->get(route('students.checklist', $this->student))->assertOk()
            ->assertSee('of 21 units earned · 28%')->assertSee('PROG1')->assertSee('Passed · 1.75')->assertSee('Needs MATH1')->assertSee('Can take now');
        $this->actingAs($this->registrar)->get(route('students.checklist.pdf', $this->student))->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->actingAs($this->studentUser)->get(route('student.checklist'))->assertOk()->assertSee('My Checklist')->assertSee('Credited');
        $this->actingAs($this->studentUser)->get(route('student.checklist.pdf'))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Students cannot open someone else's; teachers have no access.
        $this->actingAs($this->studentUser)->get(route('students.checklist', $this->student))->assertForbidden();
        $this->actingAs($this->teacher)->get(route('students.checklist', $this->student))->assertForbidden();
    }
}
