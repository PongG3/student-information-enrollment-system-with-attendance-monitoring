<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginPageTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, array $extra = []): User
    {
        $user = User::factory()->create();
        $user->forceFill(array_merge(['role' => $role, 'is_active' => true, 'must_change_password' => false], $extra))->save();

        return $user;
    }

    public function test_the_page_has_no_keep_me_signed_in_option(): void
    {
        $this->get('/login')->assertOk()
            ->assertDontSee('Keep me signed in')
            ->assertDontSee('name="remember"', false);
    }

    public function test_the_password_can_be_shown_and_hidden(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('id="togglePassword"', false)
            ->assertSee('aria-label="Show password"', false)
            ->assertSee('class="password-eye"', false)   // an eye inside the field, not a "Show" box
            ->assertSee('data-eye="hide"', false);
    }

    public function test_the_privacy_notice_opens_in_a_window_on_the_sign_in_page(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('data-bs-target="#privacyModal"', false)
            ->assertSee('id="privacyModal"', false)
            ->assertSee('What we collect')
            ->assertSee('How the school handles personal data')   // the seeded "School Name" placeholder is not shown
            ->assertDontSee('How School Name handles');
    }

    public function test_the_email_placeholder_shows_an_example_not_the_label_again(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('placeholder="e.g. juan.delacruz@school.edu.ph"', false)
            ->assertDontSee('Enter your school email')->assertDontSee('Enter your password');
    }

    public function test_the_form_helps_browsers_and_password_managers(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('autofocus', false)
            ->assertSee('autocomplete="username"', false)
            ->assertSee('autocomplete="current-password"', false);
    }

    public function test_the_page_is_one_centred_card_without_the_side_panel(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('SIES Campus Portal')->assertSee('Welcome back')
            ->assertDontSee('auth-hero', false)
            ->assertDontSee('WHO CAN SIGN IN')
            ->assertDontSee('A smarter way to manage academic life.');
    }

    public function test_the_school_name_shows_only_when_it_is_a_real_name(): void
    {
        Setting::updateOrCreate(['name' => 'school_name'], ['value' => 'School Name']);
        $this->get('/login')->assertOk()->assertDontSee('Sample College of Arts');

        Setting::updateOrCreate(['name' => 'school_name'], ['value' => 'Sample College of Arts']);
        $this->get('/login')->assertOk()->assertSee('Sample College of Arts');
    }

    public function test_the_school_name_is_escaped(): void
    {
        Setting::updateOrCreate(['name' => 'school_name'], ['value' => '<script>alert(1)</script> College']);

        $this->get('/login')->assertOk()->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_ask_the_registrar_opens_a_window_with_the_contact_details(): void
    {
        // Nothing set yet: the window still opens and says to visit the office.
        $this->get('/login')->assertOk()
            ->assertSee('data-bs-target="#registrarModal"', false)->assertSee("Ask the registrar's office.", false)
            ->assertSee('id="registrarModal"', false)->assertSee('Please visit the registrar')->assertDontSee('mailto:', false);

        foreach (['registrar_email' => 'registrar@school.edu.ph', 'registrar_phone' => '(046) 123-4567', 'registrar_office' => 'Admin Building, Room 101', 'registrar_hours' => 'Mon–Fri, 8:00 AM–5:00 PM'] as $name => $value) {
            Setting::updateOrCreate(['name' => $name], ['value' => $value]);
        }
        $this->get('/login')->assertOk()
            ->assertSee('href="mailto:registrar@school.edu.ph"', false)->assertSee('href="tel:0461234567"', false)
            ->assertSee('Admin Building, Room 101')->assertSee('Mon–Fri, 8:00 AM–5:00 PM')->assertDontSee('Please visit the registrar');

        // The window is on the forgot-password page too.
        $this->get('/forgot-password')->assertOk()->assertSee('id="registrarModal"', false)->assertSee('registrar@school.edu.ph');
    }

    public function test_an_older_single_contact_still_shows(): void
    {
        Setting::updateOrCreate(['name' => 'registrar_contact'], ['value' => 'registrar@school.edu.ph']);
        $this->get('/login')->assertOk()->assertSee('href="mailto:registrar@school.edu.ph"', false);

        Setting::updateOrCreate(['name' => 'registrar_contact'], ['value' => '(02) 8123 4567']);
        $this->get('/login')->assertOk()->assertSee('(02) 8123 4567')->assertSee('href="tel:0281234567"', false)->assertDontSee('mailto:', false);
    }

    public function test_the_footer_is_a_real_notice(): void
    {
        $this->get('/login')->assertOk()->assertSee('Authorized users only. Sign-ins and changes are recorded.');
    }

    public function test_signing_in_still_works_and_is_logged(): void
    {
        $user = $this->makeUser('teacher', ['email' => 'teacher@school.edu.ph']);

        $this->post('/login', ['email' => 'teacher@school.edu.ph', 'password' => 'password'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertSame('login', AuditLog::latest('id')->first()->action);
    }

    public function test_a_wrong_password_shows_a_message_and_is_logged(): void
    {
        $this->makeUser('teacher', ['email' => 'teacher@school.edu.ph']);

        $this->from('/login')->post('/login', ['email' => 'teacher@school.edu.ph', 'password' => 'wrong'])
            ->assertRedirect('/login')->assertSessionHasErrors('email');
        $this->assertDatabaseHas('audit_logs', ['action' => 'login.failed']);
    }

    public function test_the_registrar_contact_is_saved_from_settings(): void
    {
        $admin = $this->makeUser('admin');
        $payload = [
            'school_name' => 'Sample College of Arts', 'registrar_email' => 'registrar@school.edu.ph', 'registrar_phone' => '0917 123 4567',
            'registrar_office' => 'Admin Building', 'registrar_hours' => 'Mon–Fri, 8–5',
            'attendance_edit_window_days' => 7, 'absentee_threshold_percent' => 20, 'max_units_per_term' => 24,
            'excused_in_percentage' => 'excluded', 'late_counts_as_attended' => 1,
        ];

        $this->actingAs($admin)->put('/settings', $payload)->assertRedirect(route('settings.edit'));
        $this->assertSame('registrar@school.edu.ph', Setting::get('registrar_email'));
        $this->assertSame('0917 123 4567', Setting::get('registrar_phone'));
        $this->assertSame('Admin Building', Setting::get('registrar_office'));
        $this->assertSame('Mon–Fri, 8–5', Setting::get('registrar_hours'));

        $this->actingAs($admin)->get('/settings')->assertOk()->assertSee("Registrar's office", false)->assertSee('Office hours');

        // A wrong email or a phone with letters is refused.
        $this->actingAs($admin)->put('/settings', ['registrar_email' => 'not-an-email', 'registrar_phone' => 'call me'] + $payload)
            ->assertSessionHasErrors(['registrar_email', 'registrar_phone']);
    }

    public function test_saving_settings_without_a_contact_does_not_log_a_phantom_change(): void
    {
        $admin = $this->makeUser('admin');
        $payload = [
            'school_name' => 'Sample College of Arts',
            'attendance_edit_window_days' => 7, 'absentee_threshold_percent' => 20, 'max_units_per_term' => 24,
            'excused_in_percentage' => 'excluded', 'late_counts_as_attended' => 1,
        ];
        $this->actingAs($admin)->put('/settings', $payload);
        $before = AuditLog::where('action', 'settings.updated')->count();

        // Same values again, with an empty contact box: nothing changed, so nothing new is logged.
        $this->actingAs($admin)->put('/settings', $payload + ['registrar_email' => '', 'registrar_phone' => '', 'registrar_office' => '', 'registrar_hours' => ''])->assertRedirect();

        $this->assertSame($before, AuditLog::where('action', 'settings.updated')->count());
    }

    public function test_login_page_still_loads_when_the_settings_table_is_missing(): void
    {
        \Illuminate\Support\Facades\Schema::drop('settings');

        $this->get('/login')->assertOk()->assertSee('Welcome back');
    }
}
