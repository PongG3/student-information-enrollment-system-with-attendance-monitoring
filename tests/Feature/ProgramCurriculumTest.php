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

    public function test_the_curriculum_downloads_as_a_pdf(): void
    {
        // No subjects yet: nothing to download, so no button.
        $this->actingAs($this->registrar)->get(route('curriculum.show', $this->bscs))->assertOk()->assertDontSee(route('curriculum.pdf', $this->bscs));

        // A small curriculum keeps the PDF quick to render in the test run.
        foreach ([['CS 1', 'Intro to Computing', 1], ['CS 2', 'Programming', 2]] as [$code, $title, $semester]) {
            $subject = Subject::create(['code' => $code, 'title' => $title, 'units' => 3, 'lec_units' => 3, 'lab_units' => 0]);
            $this->bscs->subjects()->attach($subject->id, ['year_level' => 1, 'semester' => $semester]);
        }
        $this->actingAs($this->registrar)->get(route('curriculum.show', $this->bscs))->assertOk()
            ->assertSee(route('curriculum.pdf', $this->bscs))->assertSee('Export');

        $pdf = $this->actingAs($this->registrar)->get(route('curriculum.pdf', $this->bscs))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));
        $this->assertStringContainsString('curriculum-bscs.pdf', $pdf->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        // Print opens the same document in the browser, so the paper matches the PDF.
        $this->actingAs($this->registrar)->get(route('curriculum.show', $this->bscs))->assertSee(route('curriculum.pdf', $this->bscs) . '?print=1', false);
        $this->actingAs($this->registrar)->get(route('curriculum.pdf', [$this->bscs, 'print' => 1]))->assertOk()
            ->assertSee('CAMPUS PORTAL')->assertSee('CS 1')->assertSee('window.print', false);

        $this->actingAs($this->makeUser('teacher'))->get(route('curriculum.pdf', $this->bscs))->assertForbidden();
        $this->actingAs($this->makeUser('teacher'))->get(route('curriculum.pdf', [$this->bscs, 'print' => 1]))->assertForbidden();
    }

    public function test_the_curriculum_page_is_laid_out_year_by_year(): void
    {
        $this->seed(BscsCurriculumSeeder::class);

        $this->actingAs($this->registrar)->get(route('curriculum.show', $this->bscs))->assertOk()
            ->assertSeeInOrder(['FIRST YEAR', 'First Semester', 'GNED 02', 'Ethics', 'Second Semester', 'SECOND YEAR', 'THIRD YEAR', 'Mid-Year', 'COSC 199', 'FOURTH YEAR', 'COSC 200B'])
            ->assertSee('(1)')                                   // CvSU 101 is non-credit
            ->assertSee('3rd year standing')                     // Methods of Research
            ->assertSeeText('COSC 55, DCIT 50, MATH 4')          // Intelligent Systems
            ->assertSee('<span class="prereq">MATH 4</span>', false)   // a code never splits across lines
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

        $this->actingAs($this->registrar)->put(route('curriculum.update', [$this->bscs, $minor]), ['year_level' => 3, 'semester' => 3, 'course_group' => 'general']);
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

    // ---------- BSIT, and what differs between programs ----------

    public function test_the_bsit_curriculum_and_summary_match_the_sheet(): void
    {
        $this->seed(BscsCurriculumSeeder::class);
        $this->seed(\Database\Seeders\BsitCurriculumSeeder::class);
        $bsit = Program::where('code', 'BSIT')->firstOrFail();

        $this->assertSame(53, $bsit->subjects()->count());   // every subject on the sheet
        $page = $this->actingAs($this->registrar)->get(route('curriculum.show', $bsit))->assertOk();

        // Summary, as at the end of the sheet: A to H, with the orientation in brackets and left out of the total.
        $page->assertSeeInOrder(['Summary', 'A. General Education', '39', 'B. Common Courses', '18', 'C. Professional Courses', '69',
            'D. Professional Electives', '12', 'E. Additional Math Requirement', '3', 'F. Physical Education', '8',
            'G. National Service Training Program', '6', 'H. Institutional Orientation', '(1)', 'TOTAL UNITS', '155']);
        $page->assertSeeInOrder(['SECOND YEAR', 'Mid-Year', 'STAT 2', 'ITEC 75']);

        // BSCS's own summary is there too.
        $this->actingAs($this->registrar)->get(route('curriculum.show', $this->bscs))->assertSee('TOTAL UNITS');
    }

    public function test_a_shared_subject_keeps_each_programs_own_units_standing_and_prerequisites(): void
    {
        $this->seed(BscsCurriculumSeeder::class);
        $this->seed(\Database\Seeders\BsitCurriculumSeeder::class);
        $bsit = Program::where('code', 'BSIT')->firstOrFail();
        $dcit25 = Subject::where('code', 'DCIT 25')->firstOrFail();
        $itec80 = Subject::where('code', 'ITEC 80')->firstOrFail();

        $this->assertSame(['DCIT 23'], $dcit25->requirementsFor($this->bscs->id)['prerequisites']->pluck('code')->all());
        $this->assertSame(['DCIT 50'], $dcit25->requirementsFor($bsit->id)['prerequisites']->pluck('code')->all());
        $this->assertSame(['ITEC 85'], $itec80->requirementsFor($this->bscs->id)['prerequisites']->pluck('code')->all());
        $this->assertSame(3, $itec80->requirementsFor($bsit->id)['standing_year']);
        $this->assertNull($itec80->requirementsFor($this->bscs->id)['standing_year']);

        $inBsit = $bsit->subjects()->where('subjects.id', $itec80->id)->first()->curriculumValues();
        $inBscs = $this->bscs->subjects()->where('subjects.id', $itec80->id)->first()->curriculumValues();
        $this->assertSame([2.0, 1.0], [$inBsit['lec_units'], $inBsit['lab_units']]);
        $this->assertSame([3.0, 0.0], [$inBscs['lec_units'], $inBscs['lab_units']]);
        $this->assertSame('Human Computer Interaction', $itec80->fresh()->title);   // BSIT does not rename shared subjects
    }

    public function test_an_entry_is_edited_for_one_program_only(): void
    {
        $this->seed(BscsCurriculumSeeder::class);
        $this->seed(\Database\Seeders\BsitCurriculumSeeder::class);
        $bsit = Program::where('code', 'BSIT')->firstOrFail();
        $dcit25 = Subject::where('code', 'DCIT 25')->firstOrFail();
        $ids = fn (array $codes) => Subject::whereIn('code', $codes)->pluck('id')->all();

        $this->actingAs($this->registrar)->put(route('curriculum.update', [$bsit, $dcit25]), [
            'year_level' => 2, 'semester' => 2, 'course_group' => 'professional', 'lec_units' => 3, 'lab_units' => 0,
            'lec_hours' => 3, 'lab_hours' => 0, 'standing_year' => 2, 'prerequisite_ids' => $ids(['DCIT 50', 'DCIT 24']),
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $needs = $dcit25->requirementsFor($bsit->id);
        $this->assertSame(['DCIT 24', 'DCIT 50'], $needs['prerequisites']->pluck('code')->all());
        $this->assertSame(2, $needs['standing_year']);
        $this->assertSame('professional', $bsit->subjects()->where('subjects.id', $dcit25->id)->first()->pivot->course_group);
        // BSCS is untouched.
        $this->assertSame(['DCIT 23'], $dcit25->requirementsFor($this->bscs->id)['prerequisites']->pluck('code')->all());

        // A subject cannot be its own prerequisite.
        $this->actingAs($this->registrar)->put(route('curriculum.update', [$bsit, $dcit25]), [
            'year_level' => 2, 'semester' => 2, 'course_group' => 'common', 'prerequisite_ids' => [$dcit25->id],
        ])->assertSessionHasErrors('prerequisite_ids.0');
    }

    public function test_enrollment_uses_the_students_own_program_prerequisites(): void
    {
        $this->seed(BscsCurriculumSeeder::class);
        $this->seed(\Database\Seeders\BsitCurriculumSeeder::class);
        $bsit = Program::where('code', 'BSIT')->firstOrFail();
        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => '2026-08-01', 'end_date' => '2027-05-31', 'is_current' => true]);
        $term = Term::create(['academic_year_id' => $year->id, 'name' => '2nd Semester', 'start_date' => '2027-01-11', 'end_date' => '2027-05-21', 'is_current' => true, 'enrollment_open' => true]);
        $dcit25 = Subject::where('code', 'DCIT 25')->firstOrFail();
        $class = ClassOffering::create(['term_id' => $term->id, 'subject_id' => $dcit25->id, 'section' => 'A', 'class_code' => 'C1', 'teacher_id' => $this->makeUser('teacher')->id, 'capacity' => 40]);
        $student = fn (Program $p) => Student::create(['student_number' => '2026-' . $p->id . '001', 'first_name' => 'S', 'last_name' => $p->code, 'status' => 'active',
            'gender' => 'Female', 'birth_date' => '2006-01-01', 'program_id' => $p->id, 'year_level' => 2]);
        $done = [Subject::where('code', 'DCIT 23')->value('id')];   // completed DCIT 23 only
        $problems = fn (Student $s) => EnrollmentRules::problems($s, $class, ['requested' => collect(), 'holding' => collect(), 'completed' => $done, 'credited' => [], 'units' => 0, 'maxUnits' => 30]);

        $this->assertEmpty(array_filter($problems($student($this->bscs)), fn ($p) => str_contains($p, 'needs')));
        $this->assertContains('DCIT 25 needs DCIT 50 completed first.', $problems($student($bsit)));
    }
}
