<?php

namespace Tests\Feature;

use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** User Management: a Program filter (student accounts) and deactivating or activating several accounts at once. */
class UserManagementBatchTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeUser('admin', 'Ada Admin');
    }

    private function makeUser(string $role, string $name, bool $active = true): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->forceFill(['role' => $role, 'is_active' => $active, 'must_change_password' => false])->save();

        return $user;
    }

    private function makeStudent(string $name, Program $program, int $year = 1): User
    {
        $user = $this->makeUser('student', $name);
        [$first, $last] = explode(' ', $name);
        Student::create(['student_number' => '2026-' . str_pad((string) $user->id, 4, '0', STR_PAD_LEFT), 'first_name' => $first, 'last_name' => $last,
            'status' => 'active', 'gender' => 'Female', 'birth_date' => '2006-01-01', 'program_id' => $program->id, 'year_level' => $year, 'user_id' => $user->id]);

        return $user;
    }

    public function test_the_program_filter_lists_that_programs_student_accounts(): void
    {
        $bscs = Program::create(['code' => 'BSCS', 'name' => 'BS Computer Science']);
        $bsit = Program::create(['code' => 'BSIT', 'name' => 'BS Information Technology']);
        $this->makeStudent('Ana Reyes', $bscs, 2);
        $this->makeStudent('Ben Cruz', $bsit);
        $this->makeUser('teacher', 'Tess Teacher');

        $this->actingAs($this->admin)->get(route('users.index'))->assertOk()
            ->assertSee('All programs')->assertSee('BSCS · BS Computer Science')->assertSee('BSCS 2');

        $this->actingAs($this->admin)->get(route('users.index', ['program' => $bscs->id]))->assertOk()
            ->assertSee('Ana Reyes')->assertDontSee('Ben Cruz')->assertDontSee('Tess Teacher');
    }

    public function test_several_accounts_are_deactivated_and_activated_at_once(): void
    {
        $t1 = $this->makeUser('teacher', 'Tess One');
        $t2 = $this->makeUser('teacher', 'Tom Two');
        $keep = $this->makeUser('teacher', 'Kim Keep');

        $this->actingAs($this->admin)->from(route('users.index'))
            ->post(route('users.bulk-status'), ['users' => [$t1->id, $t2->id], 'bulk_action' => 'deactivate'])
            ->assertRedirect(route('users.index'))->assertSessionHas('success', '2 accounts deactivated.');

        $this->assertFalse((bool) $t1->fresh()->is_active);
        $this->assertFalse((bool) $t2->fresh()->is_active);
        $this->assertTrue((bool) $keep->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.deactivated', 'subject_id' => $t1->id]);

        $this->actingAs($this->admin)->post(route('users.bulk-status'), ['users' => [$t1->id, $t2->id, $keep->id], 'bulk_action' => 'activate'])
            ->assertSessionHas('success', '2 accounts activated.');   // Kim was already active
        $this->assertTrue((bool) $t1->fresh()->is_active);
    }

    public function test_your_own_account_and_the_last_active_admin_are_left_alone(): void
    {
        $teacher = $this->makeUser('teacher', 'Tess One');

        $this->actingAs($this->admin)->post(route('users.bulk-status'), ['users' => [$this->admin->id, $teacher->id], 'bulk_action' => 'deactivate'])
            ->assertSessionHas('success', '1 account deactivated. Left as they are: your own account.');
        $this->assertTrue((bool) $this->admin->fresh()->is_active);

        // Two admins ticked by a third, inactive-to-be... the last active one stays.
        $other = $this->makeUser('admin', 'Otto Admin');
        $this->admin->forceFill(['is_active' => false])->save();
        $third = $this->makeUser('admin', 'Thea Admin');
        $this->actingAs($third)->post(route('users.bulk-status'), ['users' => [$other->id, $third->id], 'bulk_action' => 'deactivate']);
        $this->assertFalse((bool) $other->fresh()->is_active);
        $this->assertTrue((bool) $third->fresh()->is_active);
    }

    public function test_the_list_has_tick_boxes_but_not_on_your_own_row_and_only_admins_may_batch(): void
    {
        $teacher = $this->makeUser('teacher', 'Tess One');

        $html = $this->actingAs($this->admin)->get(route('users.index'))->assertOk()
            ->assertSee('Deactivate selected')->assertSee('data-select-all', false)->getContent();
        $this->assertStringContainsString('value="' . $teacher->id . '" form="usersBulk"', $html);
        $this->assertStringNotContainsString('value="' . $this->admin->id . '" form="usersBulk"', $html);

        $registrar = $this->makeUser('registrar', 'Rita Registrar');
        $this->actingAs($registrar)->post(route('users.bulk-status'), ['users' => [$teacher->id], 'bulk_action' => 'deactivate'])->assertForbidden();
        $this->assertTrue((bool) $teacher->fresh()->is_active);
    }
}
