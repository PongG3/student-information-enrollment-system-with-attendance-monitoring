<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Menu categories are dropdowns: the one holding the current page is open, the rest start closed. */
class SidebarGroupsTest extends TestCase
{
    use RefreshDatabase;

    public function test_categories_open_and_close(): void
    {
        $registrar = User::factory()->create();
        $registrar->forceFill(['role' => 'registrar', 'is_active' => true, 'must_change_password' => false])->save();

        $this->actingAs($registrar)->get(route('students.index'))->assertOk()
            ->assertSee('data-group-toggle="people" data-holds-page="1"', false)
            ->assertSee('aria-controls="navGroup-people"', false)
            ->assertSee('<div class="sidebar-group-items is-open" id="navGroup-people">', false)
            ->assertSee('<div class="sidebar-group-items" id="navGroup-academics">', false)
            ->assertSee('<div class="sidebar-group"><span class="group-icon"', false)->assertDontSee('data-group-toggle="overview"', false);   // one item: no dropdown
    }
}
