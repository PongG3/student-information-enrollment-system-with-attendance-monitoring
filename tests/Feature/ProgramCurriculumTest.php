<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ClassOffering;
use App\Models\Program;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Services\EnrollmentRules;
use Database\Seeders\BscsCurriculumSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A program's curriculum: the BS Computer Science sheet, the Curriculum page, and year standing at enrollment. */
class ProgramCurriculumTest extends TestCase
{
    use RefreshDatabase;

    private User $registrar;
    private Program $bscs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registrar = $this->makeUser('registrar');
        $this->bscs = Program::create(['code' => 'BSCS', 'name' => 'BS Computer Science']);
    }

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'is_active' => true, 'must_change_password' => false])->save();

        return $user;
    }

    private function semester(int $year, int $semester): \Illuminate\Support\Collection
    {
        return $this->bscs->subjects()->get()->filter(fn ($s) => $s->pivot->year_level === $year && $s->pivot->semester === $semester);
    }

    public function test_the_bscs_curriculum_matches_the_sheet(): void
    {
        // A subject entered earlier without the space is the same subject, not a duplicate.
        Subject::create(['code' => 'DCIT25', 'title' => 'Old title', 'units' => 2, 'category' => 'major']);

        $this->seed(BscsCurriculumSeeder::class);
        $this->seed(BscsCurriculumSeeder::class);   // safe to run again

        $this->assertSame(57, $this->bscs->subjects()->count());   // every subject on the sheet
        $this->assertSame(1, Subject::whereRaw("REPLACE(code, ' ', '') = 'DCIT25'")->count());
        $this->assertSame('Data Structures and Algorithms', Subject::where('code', 'DCIT 25')->value('title'));

        // Each semester's totals: lec units, lab units, lec hours, lab hours.
        foreach ([[1, 1, 21, 3, 21, 9], [1, 2, 20, 3, 20, 9], [2, 1, 20, 3, 20, 9], [2, 2, 20, 3, 20, 9], [3, 1, 16, 5, 16, 15],
                  [3, 2, 19, 2, 19, 6], [3, 3, 3, 0, 0, 0], [4, 1, 13, 2, 13, 6], [4, 2, 11, 1, 11, 3]] as [$y, $s, $lecU, $labU, $lecH, $labH]) {
            $rows = $this->semester($y, $s);
            $this->assertSame([$lecU, $labU, $lecH, $labH], [(int) $rows->sum('lec_units'), (int) $rows->sum('lab_units'), (int) $rows->sum('lec_hours'), (int) $rows->sum('lab_hours')], "Year {$y}, semester {$s}");
        }

        $this->assertSame(['COSC 55', 'DCIT 50', 'MATH 4'], Subject::where('code', 'COSC 105')->first()->prerequisites->pluck('code')->all());
        $this->assertFalse(Subject::where('code', 'CVSU 101')->value('is_credit'));
        $this->assertSame(3, Subject::where('code', 'DCIT 60')->value('standing_year'));
        $this->assertTrue(Subject::where('code', 'GNED 02')->first()->isGeneral());   // general education: open to all
        $this->assertTrue(Subject::where('code', 'COSC 50')->first()->isMajor());
    }

    public function test_the_curriculum_page_is_laid_out_year_by_year(): void
    {
        $this->seed(BscsCurriculumSeeder::class);

        $this->actingAs($this->registrar)->get(route('curriculum.show', $this->bscs))->assertOk()
            ->assertSeeInOrder(['FIRST YEAR', 'First Semester', 'GNED 02', 'Ethics', 'Second Semester', 'SECOND YEAR', 'THIRD YEAR', 'Mid-Year', 'COSC 199', 'FOURTH YEAR', 'COSC 200B'])
            ->assertSee('[1]')                                   // CvSU 101 is non-credit
            ->assertSee('3rd year standing')                     // Methods of Research
            ->assertSee('COSC 55, DCIT 50, MATH 4')              // Intelligent Systems
            ->assertSee('1st sem / 1st year')->assertSee('Mid-year / 3rd year');

        $this->actingAs($this->makeUser('teacher'))->get(route('curriculum.show', $this->bscs))->assertForbidden();
    }

    public function test_subjects_are_added_moved_and_taken_out(): void
    {
        $minor = Subject::create(['code' => 'GNED 99', 'title' => 'Elective', 'units' => 3, 'lec_units' => 3, 'category' => 'minor']);
        $major = Subject::create(['code' => 'COSC 99', 'title' => 'Special Topics', 'units' => 3, 'lec_units' => 3, 'category' => 'major']);
        $bsit = Program::create(['code' => 'BSIT', 'name' => 'BS Information Technology']);
        $major->programs()->attach($bsit->id);

        $this->actingAs($this->registrar)->post(route('curriculum.store', $this->bscs), ['subject_id' => $minor->id, 'year_level' => 2, 'semester' => 1])
            ->assertSessionHas('success');
        $this->actingAs($this->registrar)->post(route('curriculum.store', $this->bscs), ['subject_id' => $major->id, 'year_level' => 4, 'semester' => 2]);
        $this->assertTrue($major->fresh()->load('programs')->isOpenTo($this->bscs->id));   // in the curriculum: BSCS may take it

        $this->actingAs($this->registrar)->put(route('curriculum.update', [$this->bscs, $minor]), ['year_level' => 3, 'semester' => 3]);
        $pivot = $this->bscs->subjects()->where('subjects.id', $minor->id)->first()->pivot;
        $this->assertSame([3, 3], [$pivot->year_level, $pivot->semester]);

        // Saving the minor subject from its form keeps its place in the curriculum.
        $this->actingAs($this->registrar)->put(route('subjects.update', $minor), ['code' => 'GNED 99', 'title' => 'Elective', 'lec_units' => 3, 'category' => 'minor', 'is_active' => 1]);
        $this->assertTrue($this->bscs->subjects()->where('subjects.id', $minor->id)->exists());

        $this->actingAs($this->registrar)->delete(route('curriculum.destroy', [$this->bscs, $major]))->assertSessionHas('success');
        // A major subject keeps at least one program.
        $this->actingAs($this->registrar)->delete(route('curriculum.destroy', [$bsit, $major]))->assertSessionHas('error');
        $this->assertSame(['BSIT'], $major->programs()->pluck('code')->all());
    }

    public function test_the_subject_form_saves_lecture_and_lab_units_hours_and_standing(): void
    {
        $this->actingAs($this->registrar)->post(route('subjects.store'), [
            'code' => 'dcit   22', 'title' => 'Computer Programming I', 'lec_units' => 1, 'lab_units' => 2, 'lec_hours' => 1, 'lab_hours' => 6,
            'standing_year' => 2, 'category' => 'major', 'program_ids' => [$this->bscs->id],
            'program_years' => [$this->bscs->id => 1], 'program_semesters' => [$this->bscs->id => 1], 'is_active' => 1,
        ])->assertSessionHasNoErrors();

        $subject = Subject::where('code', 'DCIT 22')->firstOrFail();   // capitals, one space
        $this->assertSame(['3.0', '1.0', '2.0', 1, 6, 2], [$subject->units, $subject->lec_units, $subject->lab_units, $subject->lec_hours, $subject->lab_hours, $subject->standing_year]);
        $this->assertSame(1, $subject->programs->first()->pivot->semester);

        $this->actingAs($this->registrar)->post(route('subjects.store'), ['code' => 'CVSU 101', 'title' => 'Orientation', 'lec_units' => 1, 'non_credit' => 1, 'category' => 'minor', 'is_active' => 1]);
        $this->assertSame('[1]', Subject::where('code', 'CVSU 101')->first()->unitsLabel());
    }

    public function test_a_subject_needing_a_year_standing_is_refused_to_lower_years(): void
    {
        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => '2026-08-01', 'end_date' => '2027-05-31', 'is_current' => true]);
        $term = Term::create(['academic_year_id' => $year->id, 'name' => '2nd Semester', 'start_date' => '2027-01-11', 'end_date' => '2027-05-21', 'is_current' => true, 'enrollment_open' => true]);
        $research = Subject::create(['code' => 'DCIT 60', 'title' => 'Methods of Research', 'units' => 3, 'lec_units' => 3, 'category' => 'minor', 'standing_year' => 3]);
        $class = ClassOffering::create(['term_id' => $term->id, 'subject_id' => $research->id, 'section' => 'A', 'class_code' => 'C1', 'teacher_id' => $this->makeUser('teacher')->id, 'capacity' => 40]);

        $student = fn (int $yearLevel) => Student::create(['student_number' => '2026-000' . $yearLevel, 'first_name' => 'S', 'last_name' => (string) $yearLevel, 'status' => 'active',
            'gender' => 'Female', 'birth_date' => '2006-01-01', 'program_id' => $this->bscs->id, 'year_level' => $yearLevel]);

        $problems = fn (Student $s) => EnrollmentRules::problems($s, $class, ['requested' => collect(), 'holding' => collect(), 'completed' => [], 'credited' => [], 'units' => 0, 'maxUnits' => 30]);
        $this->assertContains('DCIT 60 needs 3rd year standing (the student is in year 2).', $problems($student(2)));
        $this->assertEmpty(array_filter($problems($student(3)), fn ($p) => str_contains($p, 'standing')));
    }
}
