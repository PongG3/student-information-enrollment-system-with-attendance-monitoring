<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** User Management keeps each temporary password (encrypted) until the user chooses their own; inactive users list last. */
class TemporaryPasswordListTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $name, bool $active = true): User
    {
        $user = User::factory()->create(['name' => $name]);
        $user->forceFill(['role' => $role, 'is_active' => $active, 'must_change_password' => false])->save();

        return $user;
    }

    public function test_a_reset_password_stays_listed_until_the_user_changes_it(): void
    {
        $admin = $this->makeUser('admin', 'Ada Admin');
        $teacher = $this->makeUser('teacher', 'Maria Santos');

        $this->actingAs($admin)->post(route('users.reset-password', $teacher))->assertRedirect(route('users.index'));
        $temporary = $teacher->fresh()->temp_password;
        $this->assertTrue(Hash::check($temporary, $teacher->fresh()->password));
        $this->assertStringNotContainsString($temporary, (string) DB::table('users')->where('id', $teacher->id)->value('temp_password'));   // encrypted

        $this->actingAs($admin)->get(route('users.index'))->assertOk()
            ->assertSee('Temporary passwords')->assertSee('data-temp-value="' . $temporary . '"', false);

        // The teacher chooses their own password: it leaves the list.
        $fresh = $teacher->fresh();
        $fresh->forceFill(['password' => Hash::make('A-new-password-2026'), 'must_change_password' => false])->save();
        $this->assertNull($fresh->fresh()->temp_password);
        $this->actingAs($admin)->get(route('users.index'))->assertOk()->assertDontSee('Temporary passwords');
    }

    public function test_deactivated_accounts_are_listed_last(): void
    {
        $admin = $this->makeUser('admin', 'Zed Admin');
        $this->makeUser('teacher', 'Aaron Inactive', false);
        $this->makeUser('teacher', 'Maria Santos');

        $this->actingAs($admin)->get(route('users.index'))->assertOk()->assertSeeInOrder(['Maria Santos', 'Zed Admin', 'Aaron Inactive']);
    }
}
