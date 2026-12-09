<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ClassOffering;
use App\Models\SchoolActivity;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** My Classes marks the classes that meet today, so the teacher sees them at a glance. */
class MyClassesTodayTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-09 07:30');   // a Wednesday

        $this->teacher = User::factory()->create();
        $this->teacher->forceFill(['role' => 'teacher', 'is_active' => true, 'must_change_password' => false])->save();

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => '2026-06-01', 'end_date' => '2027-05-31']);
        $term = Term::create(['academic_year_id' => $year->id, 'name' => '1st Semester', 'start_date' => '2026-08-03', 'end_date' => '2026-12-18', 'is_current' => true]);

        // CL-1 meets Mon and Wed, CL-2 only on Tue and Thu.
        foreach (['CL-1' => [1, 3], 'CL-2' => [2, 4]] as $code => $days) {
            $subject = Subject::create(['code' => "S-$code", 'title' => "Subject $code", 'units' => 3, 'lec_units' => 3, 'lab_units' => 0]);
            $class = ClassOffering::create(['term_id' => $term->id, 'subject_id' => $subject->id, 'section' => 'A', 'class_code' => $code,
                'teacher_id' => $this->teacher->id, 'capacity' => 40, 'status' => 'open']);
            foreach ($days as $day) {
                $class->meetings()->create(['day_of_week' => $day, 'start_time' => '08:00:00', 'end_time' => '09:30:00', 'room' => 'Room 101']);
            }
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_only_the_class_meeting_today_is_highlighted(): void
    {
        $page = $this->actingAs($this->teacher)->get(route('teacher.classes'))->assertOk();

        $page->assertSee('Today · 8:00 AM');
        $this->assertSame(1, substr_count($page->getContent(), 'class="is-today"'));
        $page->assertSeeInOrder(['is-today', 'CL-1', 'CL-2']);
        $page->assertDontSee('No classes today');
    }

    public function test_nothing_is_highlighted_on_a_no_class_day(): void
    {
        SchoolActivity::create(['title' => 'Foundation Day', 'type' => array_key_first(SchoolActivity::TYPES), 'start_date' => '2026-12-09', 'end_date' => '2026-12-09', 'no_classes' => true]);

        $this->actingAs($this->teacher)->get(route('teacher.classes'))->assertOk()
            ->assertSee('No classes today: Foundation Day.')
            ->assertDontSee('is-today')->assertDontSee('Today ·');
    }

    public function test_nothing_is_highlighted_after_the_term_ends(): void
    {
        Carbon::setTestNow('2026-12-23 07:30');   // a Wednesday after the term's last day

        $this->actingAs($this->teacher)->get(route('teacher.classes'))->assertOk()
            ->assertDontSee('is-today')->assertDontSee('Today ·');
    }
}
