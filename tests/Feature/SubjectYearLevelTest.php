<?php

namespace Tests\Feature;

use App\Models\Program;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Subject Management: the year level a subject is taken in (per program for majors), and filters by program and year. */
class SubjectYearLevelTest extends TestCase
{
    use RefreshDatabase;

    private User $registrar;
    private Program $bscs;
    private Program $bsit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registrar = User::factory()->create();
        $this->registrar->forceFill(['role' => 'registrar', 'is_active' => true, 'must_change_password' => false])->save();
        $this->bscs = Program::create(['code' => 'BSCS', 'name' => 'BS Computer Science']);
        $this->bsit = Program::create(['code' => 'BSIT', 'name' => 'BS Information Technology']);
    }

    private function save(array $data)
    {
        return $this->actingAs($this->registrar)->post(route('subjects.store'), $data + ['units' => 3, 'is_active' => 1]);
    }

    public function test_a_major_has_a_year_per_program_and_a_minor_one_for_all(): void
    {
        $this->save(['code' => 'CS102', 'title' => 'Programming 1', 'category' => 'major',
            'program_ids' => [$this->bscs->id, $this->bsit->id], 'program_years' => [$this->bscs->id => 1, $this->bsit->id => 2]])
            ->assertSessionHasNoErrors();
        $this->save(['code' => 'PE101', 'title' => 'PE 1', 'category' => 'minor', 'year_level' => 1])->assertSessionHasNoErrors();
        $this->save(['code' => 'ETH101', 'title' => 'Ethics', 'category' => 'minor'])->assertSessionHasNoErrors();

        $cs = Subject::where('code', 'CS102')->firstOrFail()->load('programs');
        $this->assertSame(1, $cs->programs->firstWhere('id', $this->bscs->id)->pivot->year_level);
        $this->assertSame(2, $cs->programs->firstWhere('id', $this->bsit->id)->pivot->year_level);
        $this->assertNull($cs->year_level);   // a major's year is per program
        $this->assertSame('BSCS (Year 1), BSIT (Year 2)', $cs->programsLabel());
        $this->assertSame(1, Subject::where('code', 'PE101')->value('year_level'));
        $this->assertNull(Subject::where('code', 'ETH101')->value('year_level'));   // any year

        // The list shows each program with its year.
        $this->actingAs($this->registrar)->get(route('subjects.index'))->assertOk()
            ->assertSee('Programs &amp; year', false)->assertSee('All programs · Year 1')->assertSee('All programs · Any year')
            ->assertSee('<span class="program-chip-year">Y2</span>', false);

        // A year that does not exist is refused.
        $this->save(['code' => 'BAD1', 'title' => 'Bad', 'category' => 'minor', 'year_level' => 9])->assertSessionHasErrors('year_level');
    }

    public function test_the_filters_show_what_a_programs_students_take_in_a_year(): void
    {
        $this->save(['code' => 'CS102', 'title' => 'Programming 1', 'category' => 'major', 'program_ids' => [$this->bscs->id], 'program_years' => [$this->bscs->id => 1]]);
        $this->save(['code' => 'CS201', 'title' => 'Data Structures', 'category' => 'major', 'program_ids' => [$this->bscs->id], 'program_years' => [$this->bscs->id => 2]]);
        $this->save(['code' => 'IT101', 'title' => 'IT Fundamentals', 'category' => 'major', 'program_ids' => [$this->bsit->id], 'program_years' => [$this->bsit->id => 1]]);
        $this->save(['code' => 'CS299', 'title' => 'Seminar', 'category' => 'major', 'program_ids' => [$this->bscs->id]]);   // any year
        $this->save(['code' => 'PE101', 'title' => 'PE 1', 'category' => 'minor', 'year_level' => 1]);
        $this->save(['code' => 'PE201', 'title' => 'PE 3', 'category' => 'minor', 'year_level' => 2]);

        $codes = fn (array $filters) => collect(['CS102', 'CS201', 'IT101', 'CS299', 'PE101', 'PE201'])
            ->filter(fn ($code) => str_contains($this->actingAs($this->registrar)->get(route('subjects.index', $filters))->getContent(), "<td class=\"fw-semibold\">{$code}</td>"))
            ->values()->all();

        // BSCS, Year 1: its year-1 and any-year majors, and year-1 minors.
        $this->assertSame(['CS102', 'CS299', 'PE101'], $codes(['program' => $this->bscs->id, 'year' => 1]));
        // BSCS, any year: all its majors and every minor, not BSIT's majors.
        $this->assertSame(['CS102', 'CS201', 'CS299', 'PE101', 'PE201'], $codes(['program' => $this->bscs->id]));
        // Year 2 across programs.
        $this->assertSame(['CS201', 'CS299', 'PE201'], $codes(['year' => 2]));
    }
}
