<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Services\ReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Enrollment summary: how many are enrolled per program (and year level) or per subject. */
class EnrollmentSummaryReportTest extends TestCase
{
    use RefreshDatabase;

    private User $registrar;
    private Term $term;

    protected function setUp(): void
    {
        parent::setUp();
        $this->registrar = User::factory()->create();
        $this->registrar->forceFill(['role' => 'registrar', 'is_active' => true, 'must_change_password' => false])->save();
        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => '2026-08-01', 'end_date' => '2027-05-31', 'is_current' => true]);
        $this->term = Term::create(['academic_year_id' => $year->id, 'name' => '1st Semester', 'start_date' => '2026-08-03', 'end_date' => '2026-12-18', 'is_current' => true]);

        $bscs = Program::create(['code' => 'BSCS', 'name' => 'BS Computer Science']);
        $bsit = Program::create(['code' => 'BSIT', 'name' => 'BS Information Technology']);
        $prog = $this->makeClass('CS102', 30);
        $math = $this->makeClass('MATH101', 40);
        $this->makeClass('PE101', 25);   // offered, nobody enrolled

        $ana = $this->makeStudent('0001', $bscs, 1);
        $ben = $this->makeStudent('0002', $bscs, 2);
        $cara = $this->makeStudent('0003', $bsit, 1);
        $dan = $this->makeStudent('0004', $bsit, 1);

        $this->enroll($ana, $prog);
        $this->enroll($ana, $math);   // two classes, one student
        $this->enroll($ben, $prog);
        $this->enroll($cara, $math);
        $this->enroll($dan, $math, 'pending');   // not counted
    }

    private function makeClass(string $code, int $capacity): ClassOffering
    {
        $subject = Subject::create(['code' => $code, 'title' => $code . ' title', 'units' => 3, 'lec_units' => 3]);

        return ClassOffering::create(['term_id' => $this->term->id, 'subject_id' => $subject->id, 'section' => 'A', 'class_code' => 'C-' . $code, 'teacher_id' => $this->registrar->id, 'capacity' => $capacity]);
    }

    private function makeStudent(string $n, Program $program, int $year): Student
    {
        return Student::create(['student_number' => '2026-' . $n, 'first_name' => 'S', 'last_name' => $n, 'status' => 'active',
            'gender' => 'Female', 'birth_date' => '2006-01-01', 'program_id' => $program->id, 'year_level' => $year]);
    }

    private function enroll(Student $s, ClassOffering $c, string $status = 'enrolled'): void
    {
        Enrollment::create(['student_id' => $s->id, 'class_offering_id' => $c->id, 'status' => $status, 'requested_at' => now(), 'enrolled_at' => $status === 'enrolled' ? now() : null]);
    }

    public function test_by_program_counts_each_student_once_per_year_level(): void
    {
        $report = ReportService::build('enrollment-summary', $this->registrar, ['term' => $this->term->id]);

        $this->assertSame(['Program', 'Name', 'Year 1', 'Year 2', 'Year 3', 'Year 4', 'Students', 'Class enrollments', 'Units'], $report->headings);
        $this->assertSame(['BSCS', 'BS Computer Science', 1, 1, 0, 0, 2, 3, '9'], $report->rows[0]);
        $this->assertSame(['BSIT', 'BS Information Technology', 1, 0, 0, 0, 1, 1, '3'], $report->rows[1]);
        $this->assertSame(['Total', '', 2, 1, 0, 0, 3, 4, '12'], $report->rows[2]);
        $this->assertSame(3, $report->summary['Enrolled students']);   // the pending request is not counted
    }

    public function test_by_subject_shows_classes_seats_and_how_full(): void
    {
        $report = ReportService::build('enrollment-summary', $this->registrar, ['term' => $this->term->id, 'view' => 'subject']);

        $rows = collect($report->rows)->keyBy(0);
        $this->assertSame(['CS102', 'CS102 title', 1, 30, 2, 28, '7%', 'BSCS 2'], $rows['CS102']);
        $this->assertSame(['MATH101', 'MATH101 title', 1, 40, 2, 38, '5%', 'BSCS 1, BSIT 1'], $rows['MATH101']);
        $this->assertSame(['PE101', 'PE101 title', 1, 25, 0, 25, '0%', '—'], $rows['PE101']);   // offered, nobody yet
    }

    public function test_it_is_listed_and_opens_for_staff_only(): void
    {
        $this->actingAs($this->registrar)->get(route('reports.index'))->assertOk()->assertSee('Enrollment summary');
        $this->actingAs($this->registrar)->get(route('reports.show', ['enrollment-summary', 'term' => $this->term->id]))->assertOk()
            ->assertSee('BS Computer Science')->assertSee('Class enrollments');
        // "Count by: Subject" reaches the report from the page.
        $this->actingAs($this->registrar)->get(route('reports.show', ['enrollment-summary', 'term' => $this->term->id, 'view' => 'subject']))->assertOk()
            ->assertSee('Seats left')->assertSee('BSCS 1, BSIT 1');

        $teacher = User::factory()->create();
        $teacher->forceFill(['role' => 'teacher', 'is_active' => true, 'must_change_password' => false])->save();
        $this->actingAs($teacher)->get(route('reports.show', 'enrollment-summary'))->assertForbidden();
    }
}
