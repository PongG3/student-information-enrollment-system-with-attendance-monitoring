<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Every administrator has an Admin ID (ADM-0001, ...), and the audit log shows which administrator did what. */
class AdminNumberTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->forceFill(['role' => $role, 'is_active' => true, 'must_change_password' => false])->save();

        return $user->fresh();
    }

    public function test_administrators_get_their_own_numbers_and_other_staff_get_none(): void
    {
        Notification::fake();
        $first = $this->makeUser('admin');
        $this->assertSame('ADM-0001', $first->admin_number);
        $this->assertNull($this->makeUser('registrar')->admin_number);
        $this->assertNull($this->makeUser('teacher')->admin_number);

        // Made from User Management.
        $this->actingAs($first)->post(route('users.store'), ['name' => 'Second Admin', 'email' => 'second@sies.test', 'role' => 'admin'])
            ->assertSessionHasNoErrors();
        $this->assertSame('ADM-0002', User::where('email', 'second@sies.test')->value('admin_number'));
    }

    public function test_the_number_is_permanent_and_follows_the_person_through_role_changes(): void
    {
        $admin = $this->makeUser('admin');
        $registrar = $this->makeUser('registrar');

        // Promoted: gets the next number.
        $registrar->forceFill(['role' => 'admin'])->save();
        $this->assertSame('ADM-0002', $registrar->fresh()->admin_number);

        // Moved back to registrar: keeps the number, so their earlier log entries still match.
        $registrar->forceFill(['role' => 'registrar'])->save();
        $this->assertSame('ADM-0002', $registrar->fresh()->admin_number);

        // It cannot be changed, and it is never reused.
        $admin->forceFill(['admin_number' => 'ADM-0099'])->save();
        $this->assertSame('ADM-0001', $admin->fresh()->admin_number);
        $this->assertSame('ADM-0003', $this->makeUser('admin')->admin_number);
    }

    public function test_each_audit_log_entry_keeps_the_admin_id_of_who_did_it(): void
    {
        Notification::fake();
        $ana = $this->makeUser('admin', ['name' => 'Ana Admin']);
        $ben = $this->makeUser('admin', ['name' => 'Ben Admin']);
        $registrar = $this->makeUser('registrar');

        $this->actingAs($ana)->post(route('users.store'), ['name' => 'Teacher One', 'email' => 't1@sies.test', 'role' => 'teacher']);
        $this->actingAs($ben)->post(route('users.store'), ['name' => 'Teacher Two', 'email' => 't2@sies.test', 'role' => 'teacher']);

        $this->assertSame('ADM-0001', AuditLog::where('action', 'user.created')->where('user_id', $ana->id)->value('admin_number'));
        $this->assertSame('ADM-0002', AuditLog::where('action', 'user.created')->where('user_id', $ben->id)->value('admin_number'));

        // Another role's actions carry no Admin ID.
        \App\Support\AuditLogger::log('test.action', null, 'Done by the registrar');
        $this->actingAs($registrar);
        \App\Support\AuditLogger::log('test.action', null, 'Done by the registrar');
        $this->assertNull(AuditLog::where('user_id', $registrar->id)->value('admin_number'));

        // The page shows the ID, and searching for it finds only that administrator's entries.
        $this->actingAs($ana)->get(route('audit-logs.index'))->assertOk()->assertSee('ADM-0001')->assertSee('ADM-0002');
        $this->actingAs($ana)->get(route('audit-logs.index', ['search' => 'ADM-0002']))->assertOk()
            ->assertSee('account for Teacher Two')->assertDontSee('account for Teacher One');
        $this->actingAs($ana)->get(route('audit-logs.index', ['search' => '0001']))->assertOk()
            ->assertSee('account for Teacher One')->assertDontSee('account for Teacher Two');
    }

    public function test_user_management_and_the_profile_show_the_admin_id(): void
    {
        $admin = $this->makeUser('admin', ['name' => 'Ana Admin']);
        $this->makeUser('admin', ['name' => 'Ben Admin']);
        $teacher = $this->makeUser('teacher', ['name' => 'Tess Teacher']);

        $this->actingAs($admin)->get(route('users.index'))->assertOk()->assertSee('ADM-0001')->assertSee('ADM-0002');
        $this->actingAs($admin)->get(route('users.index', ['search' => 'ADM-0002']))->assertOk()
            ->assertSee('Ben Admin')->assertDontSee('Tess Teacher');

        $this->actingAs($admin)->get(route('profile.show'))->assertOk()->assertSee('Admin ID')->assertSee('ADM-0001');
        $this->actingAs($teacher)->get(route('profile.show'))->assertOk()->assertDontSee('Admin ID');
    }
}
