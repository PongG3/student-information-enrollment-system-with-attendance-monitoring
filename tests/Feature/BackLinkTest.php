<?php

namespace Tests\Feature;

use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "Back" returns to the page the person came from, with its filters, instead of a fixed list. */
class BackLinkTest extends TestCase
{
    use RefreshDatabase;

    private User $registrar;
    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registrar = User::factory()->create();
        $this->registrar->forceFill(['role' => 'registrar', 'is_active' => true, 'must_change_password' => false])->save();
        $program = Program::create(['code' => 'BSCS', 'name' => 'BS Computer Science']);
        $this->student = Student::create([
            'student_number' => '2026-0100', 'first_name' => 'Ana', 'last_name' => 'Reyes', 'status' => 'active',
            'gender' => 'Female', 'birth_date' => '2006-01-01', 'program_id' => $program->id, 'year_level' => 1,
        ]);
    }

    private function back(string $html): string
    {
        preg_match('/<a href="([^"]*)" class="back-link">.*?<\/span>\s*([^<]*?)\s*<\/a>/s', $html, $m);

        return html_entity_decode($m[1] ?? '') . ' | ' . trim($m[2] ?? '');
    }

    private function open(string $url, ?string $from = null)
    {
        return $this->actingAs($this->registrar)->withHeaders($from ? ['referer' => $from] : [])->get($url)->assertOk();
    }

    public function test_back_returns_to_the_page_you_came_from(): void
    {
        $show = route('students.show', $this->student);

        // Opened from the dashboard: Back goes to the dashboard.
        $this->assertSame(route('registrar.dashboard', [], false) . ' | Back to Dashboard',
            $this->back($this->open($show, route('registrar.dashboard'))->getContent()));

        // Opened from a filtered list: Back keeps the filters, and the usual clear label.
        $list = route('students.index', ['search' => 'Reyes', 'year_level' => 1]);
        $this->assertSame('/students?search=Reyes&year_level=1 | Back to student records',
            $this->back($this->open($show, $list)->getContent()));
    }

    public function test_it_is_remembered_through_the_edit_form_and_reloads(): void
    {
        $show = route('students.show', $this->student);
        $this->open($show, route('registrar.dashboard'));

        // Coming back from the edit form (or reloading) keeps pointing to the dashboard.
        $this->assertStringStartsWith('/registrar/dashboard',
            $this->back($this->open($show, route('students.edit', $this->student))->getContent()));
        $this->assertStringStartsWith('/registrar/dashboard', $this->back($this->open($show, $show)->getContent()));

        // The edit form's own Cancel goes back to the student page it was opened from.
        $this->open(route('students.edit', $this->student), $show)
            ->assertSee('href="' . parse_url($show, PHP_URL_PATH) . '" class="btn btn-outline-secondary px-4" data-dialog-close>Cancel', false);
    }

    public function test_pressing_back_does_not_bounce_between_two_pages(): void
    {
        $show = route('students.show', $this->student);
        $import = route('students.import');   // any page opened from the student's record
        $this->open($show, route('registrar.dashboard'));

        // Student → import page: its Back goes to the student.
        $this->assertStringStartsWith(parse_url($show, PHP_URL_PATH) . ' |', $this->back($this->open($import, $show)->getContent()));

        // Back to the student: the student's Back still goes to the dashboard, not to the import page.
        $this->assertStringStartsWith('/registrar/dashboard', $this->back($this->open($show, $import)->getContent()));
    }

    public function test_without_a_usable_previous_page_the_usual_parent_is_used(): void
    {
        $show = route('students.show', $this->student);
        $usual = route('students.index') . ' | Back to student records';

        $this->assertSame($usual, $this->back($this->open($show)->getContent()));                          // bookmark / new tab
        $this->assertSame($usual, $this->back($this->open($show, 'https://example.com/students')->getContent()));  // another site
        $this->assertSame($usual, $this->back($this->open($show, route('login'))->getContent()));             // the sign-in page
    }
}
