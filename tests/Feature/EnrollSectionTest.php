<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** "Enroll section" on a class page: the class's whole section in one step, each student checked on their own. */
class EnrollSectionTest extends TestCase
{
    use RefreshDatabase;

    private User $registrar;
    private User $teacher;
    private Program $program;
    private Term $term;
    private ClassOffering $class;
    private int $number = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo(now()->setDate(2026, 9, 1)->setTime(9, 0));

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => '2026-06-01', 'end_date' => '2027-05-31', 'is_current' => true]);
        $this->term = Term::create(['academic_year_id' => $year->id, 'name' => '1st Semester', 'start_date' => '2026-08-03', 'end_date' => '2026-12-18',
            'is_current' => true, 'enrollment_open' => true]);
        $this->program = Program::create(['code' => 'BSIT', 'name' => 'BS Information Technology']);
        $this->registrar = $this->makeUser('registrar');
        $this->teacher = $this->makeUser('teacher');
        $this->class = ClassOffering::create(['term_id' => $this->term->id, 'subject_id' => Subject::create(['code' => 'GNED02', 'title' => 'Ethics', 'units' => 3])->id,
            'program_id' => $this->program->id, 'year_level' => 1, 'section' => 'A', 'class_code' => '202610003',
            'teacher_id' => $this->teacher->id, 'capacity' => 40, 'status' => 'open']);
    }

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'is_active' => true, 'must_change_password' => false])->save();

        return $user;
    }

    private function student(string $last, array $extra = []): Student
    {
        $this->number++;

        return Student::create(array_merge(['student_number' => sprintf('2026-%04d', $this->number), 'first_name' => 'Test', 'last_name' => $last,
            'status' => 'active', 'gender' => 'Female', 'birth_date' => '2006-01-01', 'program_id' => $this->program->id,
            'year_level' => 1, 'section' => 'A', 'email' => strtolower($last) . '@example.test'], $extra));
    }

    public function test_the_whole_section_is_enrolled_and_no_one_else(): void
    {
        $ana = $this->student('Reyes');
        $ben = $this->student('Santos');
        $already = $this->student('Cruz');
        Enrollment::create(['student_id' => $already->id, 'class_offering_id' => $this->class->id, 'status' => 'enrolled', 'requested_at' => now(), 'enrolled_at' => now()]);
        $otherSection = $this->student('Lim', ['section' => 'B']);
        $otherYear = $this->student('Tan', ['year_level' => 2]);
        $inactive = $this->student('Uy', ['status' => 'inactive']);

        // The class page offers the two who are not in the class yet.
        $this->actingAs($this->registrar)->get(route('classes.show', $this->class))->assertOk()
            ->assertSee('Enroll BSIT 1-A (2)')->assertSee('Enroll 2 students of BSIT 1-A?');

        $this->actingAs($this->registrar)->from(route('classes.show', $this->class))
            ->post(route('enrollments.section', $this->class))
            ->assertRedirect(route('classes.show', $this->class))
            ->assertSessionHas('success', '2 students of BSIT 1-A enrolled in GNED02. They were emailed.')
            ->assertSessionHasNoErrors();

        foreach ([$ana, $ben] as $student) {
            $this->assertDatabaseHas('enrollments', ['student_id' => $student->id, 'class_offering_id' => $this->class->id, 'status' => 'enrolled']);
        }
        foreach ([$otherSection, $otherYear, $inactive] as $student) {
            $this->assertDatabaseMissing('enrollments', ['student_id' => $student->id]);
        }
        $this->assertSame(1, Enrollment::where('student_id', $already->id)->count());   // left as it was

        // Nobody is left to enroll: the button goes away.
        $this->actingAs($this->registrar)->get(route('classes.show', $this->class))->assertOk()->assertDontSee('Enroll BSIT 1-A');
    }

    public function test_students_who_fail_a_check_are_listed_and_the_rest_are_enrolled(): void
    {
        $this->class->update(['capacity' => 1]);
        $ana = $this->student('Reyes');
        $ben = $this->student('Santos');

        $this->actingAs($this->registrar)->from(route('classes.show', $this->class))
            ->post(route('enrollments.section', $this->class))
            ->assertSessionHas('success', '1 student of BSIT 1-A enrolled in GNED02. They were emailed.')
            ->assertSessionHasErrors('enrollment');

        $this->assertDatabaseHas('enrollments', ['student_id' => $ana->id, 'status' => 'enrolled']);   // alphabetical: Reyes first
        $this->assertDatabaseMissing('enrollments', ['student_id' => $ben->id]);
        $this->assertStringStartsWith('Santos, Test', session('errors')->get('enrollment')[0]);
    }

    public function test_the_class_page_lists_who_was_not_enrolled(): void
    {
        $this->class->update(['capacity' => 1]);
        $this->student('Reyes');
        $this->student('Santos');

        $this->actingAs($this->registrar)->from(route('classes.show', $this->class))->followingRedirects()
            ->post(route('enrollments.section', $this->class))
            ->assertOk()->assertSee('Not enrolled:')->assertSee('Santos, Test:');
    }

    public function test_only_staff_can_enroll_a_section_and_only_for_a_block_class(): void
    {
        $this->student('Reyes');

        $this->actingAs($this->teacher)->get(route('classes.show', $this->class))->assertOk()->assertDontSee('Enroll BSIT 1-A');
        $this->actingAs($this->teacher)->post(route('enrollments.section', $this->class))->assertForbidden();
        $this->assertSame(0, Enrollment::count());

        // A class open to any block has no section to enroll.
        $this->class->update(['program_id' => null, 'year_level' => null]);
        $this->actingAs($this->registrar)->get(route('classes.show', $this->class))->assertOk()->assertDontSee('Enroll section');
        $this->actingAs($this->registrar)->post(route('enrollments.section', $this->class))->assertSessionHasErrors('enrollment');
        $this->assertSame(0, Enrollment::count());
    }
}
