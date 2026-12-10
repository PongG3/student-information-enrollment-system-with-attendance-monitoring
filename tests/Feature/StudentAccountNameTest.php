<?php

namespace Tests\Feature;

use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The name in a student's top bar is the name on their record, also after the registrar corrects it. */
class StudentAccountNameTest extends TestCase
{
    use RefreshDatabase;

    public function test_correcting_the_record_renames_the_account(): void
    {
        $program = Program::create(['code' => 'BSIT', 'name' => 'BS Information Technology']);
        $user = User::factory()->create(['name' => 'Alex Rivera']);
        $user->forceFill(['role' => 'student', 'is_active' => true, 'must_change_password' => false])->save();
        $student = Student::create([
            'student_number' => '2026-0001', 'first_name' => 'Alex', 'last_name' => 'Rivera', 'gender' => 'Male',
            'birth_date' => '2007-03-14', 'program_id' => $program->id, 'year_level' => 1, 'status' => 'active', 'user_id' => $user->id,
        ]);

        $student->update(['first_name' => 'Kevin', 'middle_name' => 'Ocampo', 'last_name' => 'Gutierrez']);

        $this->assertSame('Kevin Gutierrez', $user->fresh()->name);
        $this->actingAs($user->fresh())->get(route('student.profile'))->assertOk()
            ->assertSee('Kevin Gutierrez')->assertSee('Gutierrez, Kevin Ocampo')->assertDontSee('Alex Rivera');
    }

    public function test_other_changes_leave_the_account_alone(): void
    {
        $program = Program::create(['code' => 'BSIT', 'name' => 'BS Information Technology']);
        $user = User::factory()->create(['name' => 'Alex Rivera']);
        $user->forceFill(['role' => 'student'])->save();
        $student = Student::create([
            'student_number' => '2026-0001', 'first_name' => 'Alex', 'last_name' => 'Rivera', 'gender' => 'Male',
            'birth_date' => '2007-03-14', 'program_id' => $program->id, 'year_level' => 1, 'status' => 'active', 'user_id' => $user->id,
        ]);
        $updatedAt = $user->fresh()->updated_at;

        $this->travel(1)->minutes();
        $student->update(['year_level' => 2]);

        $this->assertEquals($updatedAt, $user->fresh()->updated_at);
    }
}
