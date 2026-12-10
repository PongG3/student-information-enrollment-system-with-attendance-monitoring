<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Errors show the portal's own pages (with a way back) and friendly field names, never technical details. */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'is_active' => true, 'must_change_password' => false])->save();

        return $user;
    }

    public function test_a_missing_page_shows_the_portal_404(): void
    {
        $this->get('/no-such-page')->assertNotFound()
            ->assertSee('Page not found')->assertSee('Go to my dashboard')->assertSee('SIES Campus Portal');
    }

    public function test_a_forbidden_page_shows_the_portal_403(): void
    {
        $this->actingAs($this->user('teacher'))->get(route('users.index'))->assertForbidden()
            ->assertSee("You don&#039;t have access to this page", false)->assertSee('Go to my dashboard');
    }

    public function test_a_server_error_shows_a_plain_message_without_details(): void
    {
        config(['app.debug' => false]);
        \Illuminate\Support\Facades\Route::get('/_boom', fn () => throw new \RuntimeException('SQLSTATE secret detail'))->middleware('web');

        $this->get('/_boom')->assertStatus(500)
            ->assertSee('Something went wrong')->assertDontSee('SQLSTATE')->assertDontSee('secret detail');
    }

    public function test_form_errors_use_friendly_field_names(): void
    {
        $this->actingAs($this->user('registrar'))->post(route('classes.store'), [])
            ->assertSessionHasErrors(['term_id' => 'The term field is required.', 'teacher_id' => 'The teacher field is required.']);
    }
}
