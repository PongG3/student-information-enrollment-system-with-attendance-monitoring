<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\Grade;
use App\Models\GradeSheet;
use App\Models\Program;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Services\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The grade reports: grade summary, Dean's List, failing and incomplete grades. */
class GradeReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $registrar;
    private User $teacher;
    private User $otherTeacher;
    private Term $term;
    private Program $program;
    private array $classes = [];
    private array $students = [];

    protected function setUp(): void
    {
        parent::setUp();

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => '2026-08-01', 'end_date' => '2027-05-31', 'is_current' => true]);
        $this->term = Term::create(['academic_year_id' => $year->id, 'name' => '1st Semester', 'start_date' => '2026-08-03', 'end_date' => '2026-12-18', 'is_current' => true]);
        $this->program = Program::create(['code' => 'BSCS', 'name' => 'BS Computer Science']);
        $this->registrar = $this->makeUser('registrar');
        $this->teacher = $this->makeUser('teacher');
        $this->otherTeacher = $this->makeUser('teacher');

        $this->classes['PROG'] = $this->makeClass('PROG1', $this->teacher, 3);
        $this->classes['MATH'] = $this->makeClass('MATH1', $this->teacher, 3);
        $this->classes['PE'] = $this->makeClass('PE1', $this->otherTeacher, 2);   // grades not approved yet

        foreach (['Ana' => 'Reyes', 'Ben' => 'Cruz', 'Cy' => 'Diaz'] as $first => $last) {
            $this->students[$first] = Student::create(['student_number' => '2026-000' . (count($this->students) + 1), 'first_name' => $first, 'last_name' => $last,
                'status' => 'active', 'gender' => 'Female', 'birth_date' => '2006-01-01', 'program_id' => $this->program->id, 'year_level' => 1]);
        }

        // Ana: 1.25 and 1.50 → GWA 1.375 (Dean's List). Ben: 2.75 and 5.00. Cy: 1.00 and INC.
        $this->grade('Ana', 'PROG', 1.25);
        $this->grade('Ana', 'MATH', 1.50);
        $this->grade('Ben', 'PROG', 2.75);
        $this->grade('Ben', 'MATH', 5.00);
        $this->grade('Cy', 'PROG', 1.00);
        $this->grade('Cy', 'MATH', null, 'INC');
        $this->enroll('Ana', 'PE');
        foreach (['PROG', 'MATH'] as $key) {
            GradeSheet::create(['class_offering_id' => $this->classes[$key]->id, 'status' => 'approved', 'reviewed_at' => now()]);
        }
        GradeSheet::create(['class_offering_id' => $this->classes['PE']->id, 'status' => 'submitted']);
    }

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'is_active' => true, 'must_change_password' => false])->save();

        return $user;
    }

    private function makeClass(string $code, User $teacher, int $units): ClassOffering
    {
        $subject = Subject::create(['code' => $code, 'title' => $code . ' title', 'units' => $units]);

        return ClassOffering::create(['term_id' => $this->term->id, 'subject_id' => $subject->id, 'section' => 'A',
            'class_code' => 'C-' . $code, 'teacher_id' => $teacher->id, 'capacity' => 40]);
    }

    private function enroll(string $student, string $class): Enrollment
    {
        return Enrollment::create(['student_id' => $this->students[$student]->id, 'class_offering_id' => $this->classes[$class]->id,
            'status' => 'enrolled', 'requested_at' => now(), 'enrolled_at' => now()]);
    }

    private function grade(string $student, string $class, ?float $rating, ?string $special = null): void
    {
        Grade::create(['enrollment_id' => $this->enroll($student, $class)->id, 'midterm' => $rating, 'final' => $rating, 'rating' => $rating, 'special' => $special]);
    }

    public function test_the_grade_summary_counts_official_grades_per_class_and_program(): void
    {
        $report = ReportService::build('grade-summary', $this->registrar, []);
        $rows = collect($report->rows)->keyBy(0);

        // PROG1: 3 passed. MATH1: Ana passed, Ben failed, Cy INC. PE1: submitted, not counted.
        $this->assertSame([3, 0, 0, 0, '100%', '1.67'], array_slice($rows['C-PROG1'], 5));
        $this->assertSame([1, 1, 1, 0, '33%', '3.25'], array_slice($rows['C-MATH1'], 5));
        $this->assertSame('Submitted', $rows['C-PE1'][4]);
        $this->assertSame('', $rows['C-PE1'][5]);
        $this->assertSame('2 of 3', $report->summary['Classes approved']);
        $this->assertSame(4, $report->summary['Passed']);

        $byProgram = ReportService::build('grade-summary', $this->registrar, ['view' => 'program']);
        $this->assertSame(['BSCS', 'BS Computer Science', 3, 6, 4, 1, 1, 0, '67%', '2.30'], $byProgram->rows[0]);

        // A teacher sees only their own classes.
        $mine = ReportService::build('grade-summary', $this->otherTeacher, []);
        $this->assertSame(['C-PE1'], array_column($mine->rows, 0));
    }

    public function test_the_deans_list_needs_every_grade_approved_and_none_below_2_50(): void
    {
        // Ana's PE grade is not approved yet: not listed.
        $this->assertSame([], ReportService::build('honor-list', $this->registrar, [])->rows);

        GradeSheet::where('class_offering_id', $this->classes['PE']->id)->update(['status' => 'approved']);
        Grade::create(['enrollment_id' => Enrollment::where('class_offering_id', $this->classes['PE']->id)->value('id'), 'midterm' => 1.75, 'final' => 1.75, 'rating' => 1.75]);

        $report = ReportService::build('honor-list', $this->registrar, []);
        // Ana: (1.25×3 + 1.50×3 + 1.75×2) / 8 = 1.4688. Ben (5.00) and Cy (INC) are left out.
        $this->assertCount(1, $report->rows);
        $this->assertSame(['2026-0001', 'Reyes, Ana'], [$report->rows[0][1], $report->rows[0][2]]);
        $this->assertSame('1.47', $report->rows[0][8]);
        $this->assertSame('1.75', $report->rows[0][9]);

        // A stricter limit leaves her out.
        $this->assertSame([], ReportService::build('honor-list', $this->registrar, ['gwa' => '1.25'])->rows);
    }

    public function test_failing_and_incomplete_grades_are_listed_for_follow_up(): void
    {
        $report = ReportService::build('grade-deficiencies', $this->registrar, []);
        $this->assertSame([['Cruz, Ben', '5.00', 'Failed'], ['Diaz, Cy', 'INC', 'Incomplete']],
            array_map(fn ($r) => [$r[1], $r[8], $r[9]], $report->rows));
        $this->assertSame('Not yet', $report->rows[0][10]);

        $this->assertCount(1, ReportService::build('grade-deficiencies', $this->registrar, ['remark' => 'inc'])->rows);
        $this->assertSame([], ReportService::build('grade-deficiencies', $this->otherTeacher, [])->rows);
    }

    public function test_the_pages_open_and_export(): void
    {
        $this->actingAs($this->registrar)->get(route('reports.index'))->assertOk()
            ->assertSee('Grade summary')->assertSee("Dean's List")->assertSee('Failing and incomplete grades');
        foreach (['grade-summary', 'honor-list', 'grade-deficiencies'] as $slug) {
            $this->actingAs($this->registrar)->get(route('reports.show', $slug))->assertOk();
        }
        $this->actingAs($this->registrar)->get(route('reports.pdf', 'grade-deficiencies'))->assertOk();
        $this->actingAs($this->registrar)->get(route('reports.excel', 'honor-list'))->assertOk();

        // The Dean's List is for the registrar and administrators.
        $this->actingAs($this->teacher)->get(route('reports.index'))->assertOk()->assertDontSee("Dean's List");
        $this->actingAs($this->teacher)->get(route('reports.show', 'honor-list'))->assertForbidden();
        $this->actingAs($this->teacher)->get(route('reports.show', 'grade-summary'))->assertOk();
    }
}
