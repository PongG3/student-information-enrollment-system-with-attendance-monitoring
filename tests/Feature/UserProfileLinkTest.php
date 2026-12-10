<?php

namespace Tests\Feature;

use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** In User Management a name opens that person's profile: a student's record, or a staff profile. */
class UserProfileLinkTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $name, array $extra = []): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->forceFill(['role' => $role, 'is_active' => true, 'must_change_password' => false] + $extra)->save();

        return $user;
    }

    public function test_names_link_to_profiles_and_staff_have_one(): void
    {
        $admin = $this->makeUser('admin', 'Ada Admin');
        $teacher = $this->makeUser('teacher', 'Maria Santos', ['department' => 'Computer Science', 'office' => 'Faculty Room 2']);
        $studentUser = $this->makeUser('student', 'Kevin Gutierrez');
        $program = Program::create(['code' => 'BSIT', 'name' => 'BS Information Technology']);
        $student = Student::create(['student_number' => '2026-0001', 'first_name' => 'Kevin', 'last_name' => 'Gutierrez', 'status' => 'active',
            'gender' => 'Male', 'birth_date' => '2005-09-30', 'program_id' => $program->id, 'year_level' => 1, 'user_id' => $studentUser->id]);

        $this->actingAs($admin)->get(route('users.index'))->assertOk()
            ->assertSee('href="' . route('users.show', $teacher) . '"', false)
            ->assertSee('href="' . route('students.show', $student) . '"', false);

        $this->actingAs($admin)->get(route('users.show', $teacher))->assertOk()
            ->assertSee('Maria Santos')->assertSee('Teacher')->assertSee('Computer Science')->assertSee('Faculty Room 2')
            ->assertSee('Back to User Management')->assertSee(route('users.edit', $teacher), false);

        // A student account opens the student's record.
        $this->actingAs($admin)->get(route('users.show', $studentUser))->assertRedirect(route('students.show', $student));
    }

    public function test_only_administrators_can_open_staff_profiles(): void
    {
        $teacher = $this->makeUser('teacher', 'Maria Santos');
        $registrar = $this->makeUser('registrar', 'Rita Registrar');

        $this->actingAs($registrar)->get(route('users.show', $teacher))->assertForbidden();
        $this->actingAs($teacher)->get(route('users.show', $registrar))->assertForbidden();
    }
}
