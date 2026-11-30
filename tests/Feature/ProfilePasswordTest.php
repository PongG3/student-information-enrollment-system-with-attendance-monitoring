<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** The password is changed from My Profile, in a window with current, new and confirm fields. */
class ProfilePasswordTest extends TestCase
{
    use RefreshDatabase;

    private const OLD = 'Old-Password-2026';
    private const NEW = 'New-Password-2026';

    private function makeUser(string $role): User
    {
        $user = User::factory()->create(['password' => Hash::make(self::OLD)]);
        $user->forceFill(['role' => $role, 'is_active' => true, 'must_change_password' => false])->save();

        return $user;
    }

    public function test_my_profile_has_the_change_password_window_with_three_fields(): void
    {
        $page = $this->actingAs($this->makeUser('teacher'))->get(route('profile.show'))->assertOk()
            ->assertSee('data-bs-target="#passwordModal"', false)
            ->assertSee('id="passwordModal"', false)
            ->assertSeeInOrder(['Current password', 'New password', 'Confirm new password'])
            ->assertSee('At least 12 characters');
        foreach (['current_password', 'password', 'password_confirmation'] as $field) {
            $page->assertSee('name="' . $field . '"', false);
            // Each box has its own eye button to show what was typed.
            $page->assertSee('data-password-toggle aria-controls="' . $field . '"', false);
        }
    }

    public function test_a_staff_member_changes_the_password_and_returns_to_my_profile(): void
    {
        $user = $this->makeUser('registrar');

        $this->actingAs($user)->from(route('profile.show'))->put(route('account.password.update'), [
            'current_password' => self::OLD, 'password' => self::NEW, 'password_confirmation' => self::NEW,
        ])->assertRedirect(route('profile.show'))->assertSessionHas('success', 'Your password was changed.');

        $this->assertTrue(Hash::check(self::NEW, $user->fresh()->password));
    }

    public function test_a_wrong_current_password_reopens_the_window_with_the_message(): void
    {
        $user = $this->makeUser('admin');

        // Back on the profile, the window opens by itself so the message is seen.
        $this->actingAs($user)->from(route('profile.show'))->followingRedirects()->put(route('account.password.update'), [
            'current_password' => 'not-my-password', 'password' => self::NEW, 'password_confirmation' => self::NEW,
        ])->assertOk()
            ->assertSee("getElementById('passwordModal')).show()", false)
            ->assertSee('is-invalid', false);

        $this->assertTrue(Hash::check(self::OLD, $user->fresh()->password));
    }

    public function test_a_student_finds_it_in_their_own_profile(): void
    {
        $user = $this->makeUser('student');
        $program = \App\Models\Program::create(['code' => 'BSCS', 'name' => 'BS Computer Science']);
        \App\Models\Student::create([
            'user_id' => $user->id, 'program_id' => $program->id, 'student_number' => '2026-0100', 'first_name' => 'Ana', 'last_name' => 'Reyes',
            'status' => 'active', 'gender' => 'Female', 'birth_date' => '2006-01-01', 'year_level' => 1, 'email' => $user->email,
        ]);

        $this->actingAs($user)->get(route('student.profile'))->assertOk()->assertSee('id="passwordModal"', false);
        $this->actingAs($user)->get(route('account.password'))->assertRedirect(route('student.profile') . '?change=password');
        $this->actingAs($user)->get(route('student.profile', ['change' => 'password']))->assertOk()
            ->assertSee("getElementById('passwordModal')).show()", false);

        $this->actingAs($user)->from(route('student.profile'))->put(route('account.password.update'), [
            'current_password' => self::OLD, 'password' => self::NEW, 'password_confirmation' => self::NEW,
        ])->assertRedirect(route('student.profile'));
    }

    public function test_a_forced_change_after_a_reset_keeps_its_own_page_and_then_goes_to_the_dashboard(): void
    {
        $user = $this->makeUser('teacher');
        $user->forceFill(['must_change_password' => true])->save();

        $this->actingAs($user)->get(route('account.password'))->assertOk()
            ->assertSee('An administrator reset your password');

        $this->actingAs($user)->put(route('account.password.update'), [
            'current_password' => self::OLD, 'password' => self::NEW, 'password_confirmation' => self::NEW,
        ])->assertRedirect(route('dashboard'));
        $this->assertFalse((bool) $user->fresh()->must_change_password);
    }
}
