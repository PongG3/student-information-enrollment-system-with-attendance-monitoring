<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ClassOffering;
use App\Models\Fee;
use App\Models\Program;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Programs can be deleted only while nothing uses them; programs in use are set to Inactive instead. */
class ProgramDeleteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('admin');
    }

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'is_active' => true, 'must_change_password' => false])->save();

        return $user;
    }

    public function test_an_unused_program_is_deleted_with_its_curriculum_and_fees(): void
    {
        $program = Program::create(['code' => 'BSED', 'name' => 'BS Education', 'is_active' => true]);
        $subject = Subject::create(['code' => 'ED101', 'title' => 'Teaching', 'units' => 3, 'lec_units' => 3, 'lab_units' => 0]);
        $program->subjects()->attach($subject->id, ['year_level' => 1, 'semester' => 1]);
        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => '2026-06-01', 'end_date' => '2027-05-31']);
        $term = Term::create(['academic_year_id' => $year->id, 'name' => '1st Semester', 'start_date' => '2026-08-03', 'end_date' => '2026-12-18']);
        Fee::create(['term_id' => $term->id, 'program_id' => $program->id, 'name' => 'Kit', 'basis' => Fee::PER_TERM, 'amount' => 500]);

        $this->actingAs($this->admin)->get(route('programs.index'))->assertOk()
            ->assertSee('Delete BSED?')->assertSee(route('programs.destroy', $program));

        $this->actingAs($this->admin)->delete(route('programs.destroy', $program))
            ->assertRedirect(route('programs.index'))->assertSessionHas('success', 'Program BSED deleted.');

        $this->assertDatabaseMissing('programs', ['code' => 'BSED']);
        $this->assertDatabaseMissing('program_subject', ['subject_id' => $subject->id]);
        $this->assertSame(0, Fee::count());
        $this->assertDatabaseHas('subjects', ['code' => 'ED101']);   // the subject itself stays
        $this->assertDatabaseHas('audit_logs', ['action' => 'program.deleted', 'description' => 'Deleted program BSED (BS Education)']);
    }

    public function test_a_program_with_students_or_classes_cannot_be_deleted(): void
    {
        $withArchived = Program::create(['code' => 'BSCS', 'name' => 'BS Computer Science', 'is_active' => true]);
        $student = Student::create(['student_number' => '2026-0001', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'status' => 'active', 'gender' => 'Female',
            'birth_date' => '2006-01-01', 'program_id' => $withArchived->id, 'year_level' => 1, 'section' => 'A']);
        $student->delete();   // archived students still need their program

        $withClasses = Program::create(['code' => 'BSIT', 'name' => 'BS Information Technology', 'is_active' => true]);
        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => '2026-06-01', 'end_date' => '2027-05-31']);
        $term = Term::create(['academic_year_id' => $year->id, 'name' => '1st Semester', 'start_date' => '2026-08-03', 'end_date' => '2026-12-18']);
        $subject = Subject::create(['code' => 'IT101', 'title' => 'Computing', 'units' => 3, 'lec_units' => 3, 'lab_units' => 0]);
        ClassOffering::create(['term_id' => $term->id, 'subject_id' => $subject->id, 'program_id' => $withClasses->id, 'year_level' => 1, 'section' => 'A',
            'class_code' => 'C-IT101', 'teacher_id' => $this->makeUser('teacher')->id, 'capacity' => 40, 'status' => 'open']);

        $this->actingAs($this->admin)->get(route('programs.index'))->assertOk()
            ->assertDontSee('Delete BSCS?')->assertDontSee('Delete BSIT?')->assertSee('Set it to Inactive in Edit instead.');

        foreach ([$withArchived, $withClasses] as $program) {
            $this->actingAs($this->admin)->delete(route('programs.destroy', $program))
                ->assertSessionHas('error', "{$program->code} has students or classes, so it cannot be deleted. Set it to Inactive instead: it stays on their records but cannot be chosen for new students.");
            $this->assertDatabaseHas('programs', ['id' => $program->id]);
        }
    }

    public function test_only_administrators_delete_programs(): void
    {
        $program = Program::create(['code' => 'BSED', 'name' => 'BS Education', 'is_active' => true]);

        foreach (['registrar', 'teacher', 'student'] as $role) {
            $this->actingAs($this->makeUser($role))->delete(route('programs.destroy', $program))->assertForbidden();
        }
        $this->assertDatabaseHas('programs', ['id' => $program->id]);
    }
}
