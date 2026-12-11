<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ClassOffering;
use App\Models\CreditedSubject;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Requirement;
use App\Models\Student;
use App\Models\StudentRequirement;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Services\EnrollmentRules;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Credited subjects, copying classes between terms, promoting year levels, class list PDF, confirmed Verify. */
class TermToolsTest extends TestCase
{
    use RefreshDatabase;

    private User $registrar;
    private User $teacher;
    private User $otherTeacher;
    private Program $program;
    private Term $first;
    private Term $second;
    private Student $ana;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-01-11 10:00:00');

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => '2026-08-01', 'end_date' => '2027-05-31', 'is_current' => true]);
        $this->first = Term::create(['academic_year_id' => $year->id, 'name' => '1st Semester', 'start_date' => '2026-08-03', 'end_date' => '2026-12-18']);
        $this->second = Term::create(['academic_year_id' => $year->id, 'name' => '2nd Semester', 'start_date' => '2027-01-04', 'end_date' => '2027-05-21', 'is_current' => true, 'enrollment_open' => true]);
        $this->program = Program::create(['code' => 'BSCS', 'name' => 'BS Computer Science']);
        $this->registrar = $this->makeUser('registrar');
        $this->teacher = $this->makeUser('teacher');
        $this->otherTeacher = $this->makeUser('teacher');
        $this->ana = Student::create(['student_number' => '2026-0001', 'first_name' => 'Ana', 'last_name' => 'Cruz', 'gender' => 'Female', 'birth_date' => '2006-01-01',
            'program_id' => $this->program->id, 'year_level' => 1, 'status' => 'active', 'student_type' => 'transferee', 'previous_school' => 'Sample State University']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'is_active' => true, 'must_change_password' => false])->save();

        return $user;
    }

    private function makeClass(Term $term, Subject $subject, User $teacher, string $code, int $day = 1, string $section = 'A'): ClassOffering
    {
        $class = ClassOffering::create(['term_id' => $term->id, 'subject_id' => $subject->id, 'program_id' => $this->program->id, 'year_level' => 1,
            'section' => $section, 'class_code' => $code, 'teacher_id' => $teacher->id, 'capacity' => 35]);
        $class->meetings()->create(['day_of_week' => $day, 'start_time' => '08:00', 'end_time' => '09:30', 'room' => 'R-' . $code]);

        return $class;
    }

    // ---------- Credited subjects ----------

    public function test_a_credited_subject_counts_for_prerequisites_and_is_not_taken_again(): void
    {
        $prog1 = Subject::create(['code' => 'CS101', 'title' => 'Programming 1', 'units' => 3]);
        $prog2 = Subject::create(['code' => 'CS102', 'title' => 'Programming 2', 'units' => 3]);
        $prog2->prerequisites()->sync([$prog1->id]);
        $class2 = $this->makeClass($this->second, $prog2, $this->teacher, 'C2');
        $class1 = $this->makeClass($this->second, $prog1, $this->teacher, 'C1', 2);

        $this->assertContains('CS102 needs CS101 completed first.', EnrollmentRules::check($this->ana, $class2));

        $this->actingAs($this->registrar)->post(route('students.credits.store', $this->ana), ['subject_id' => $prog1->id, 'school' => 'Sample State University', 'note' => 'Grade 1.75'])
            ->assertSessionHas('success')->assertSessionHas('tab', 'enrollments');

        $this->assertNotContains('CS102 needs CS101 completed first.', EnrollmentRules::check($this->ana, $class2));
        $this->assertContains('CS101 is already credited (taken at Sample State University).', EnrollmentRules::check($this->ana, $class1));
        $this->assertDatabaseHas('audit_logs', ['action' => 'student.subject_credited']);

        $this->actingAs($this->registrar)->get(route('students.show', $this->ana))->assertSee('Credited subjects')->assertSee('Grade 1.75');

        // Twice is refused; removing asks first (confirm window) and then the prerequisite applies again.
        $this->actingAs($this->registrar)->post(route('students.credits.store', $this->ana), ['subject_id' => $prog1->id, 'school' => 'X'])
            ->assertSessionHasErrors('subject_id');
        $credit = CreditedSubject::firstOrFail();
        $this->actingAs($this->registrar)->delete(route('students.credits.destroy', [$this->ana, $credit]))->assertSessionHas('success');
        $this->assertContains('CS102 needs CS101 completed first.', EnrollmentRules::check($this->ana, $class2));
    }

    public function test_a_subject_taken_here_cannot_be_credited_and_teachers_cannot_credit(): void
    {
        $subject = Subject::create(['code' => 'GE1', 'title' => 'Ethics', 'units' => 3]);
        $class = $this->makeClass($this->second, $subject, $this->teacher, 'C1');
        Enrollment::create(['student_id' => $this->ana->id, 'class_offering_id' => $class->id, 'status' => 'pending', 'requested_at' => now()]);

        $this->actingAs($this->registrar)->post(route('students.credits.store', $this->ana), ['subject_id' => $subject->id, 'school' => 'Elsewhere'])
            ->assertSessionHasErrors('subject_id');
        $this->actingAs($this->teacher)->post(route('students.credits.store', $this->ana), ['subject_id' => $subject->id, 'school' => 'Elsewhere'])
            ->assertForbidden();
    }

    // ---------- Copy classes ----------

    public function test_classes_are_copied_into_a_new_term_with_new_codes_and_no_students(): void
    {
        $prog = Subject::create(['code' => 'CS101', 'title' => 'Programming 1', 'units' => 3]);
        $ethics = Subject::create(['code' => 'GE1', 'title' => 'Ethics', 'units' => 3]);
        $old = $this->makeClass($this->first, $prog, $this->teacher, '202610001');
        $this->makeClass($this->first, $ethics, $this->otherTeacher, '202610002', 2);
        Enrollment::create(['student_id' => $this->ana->id, 'class_offering_id' => $old->id, 'status' => 'enrolled', 'requested_at' => '2026-08-05', 'enrolled_at' => '2026-08-05']);

        $this->actingAs($this->registrar)->post(route('classes.copy'), ['from_term' => $this->first->id, 'to_term' => $this->second->id])
            ->assertRedirect(route('classes.index', ['term' => $this->second->id]))->assertSessionHas('success');

        $copies = ClassOffering::with('meetings')->where('term_id', $this->second->id)->get();
        $this->assertCount(2, $copies);
        $copy = $copies->firstWhere('subject_id', $prog->id);
        $this->assertNotSame('202610001', $copy->class_code);
        $this->assertSame($this->teacher->id, $copy->teacher_id);
        $this->assertSame(35, (int) $copy->capacity);
        $this->assertSame('open', $copy->status);
        $this->assertCount(1, $copy->meetings);
        $this->assertSame(0, Enrollment::where('class_offering_id', $copy->id)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'class.copied']);

        // Copying again skips what is already there, and says why.
        $this->actingAs($this->registrar)->post(route('classes.copy'), ['from_term' => $this->first->id, 'to_term' => $this->second->id])
            ->assertSessionHas('copy_skipped', fn ($skipped) => count($skipped) === 2 && str_contains($skipped[0], 'already in this term'));
        $this->assertSame(2, ClassOffering::where('term_id', $this->second->id)->count());
    }

    public function test_copying_skips_inactive_teachers_and_schedule_clashes(): void
    {
        $prog = Subject::create(['code' => 'CS101', 'title' => 'Programming 1', 'units' => 3]);
        $ethics = Subject::create(['code' => 'GE1', 'title' => 'Ethics', 'units' => 3]);
        $math = Subject::create(['code' => 'MATH1', 'title' => 'Math', 'units' => 3]);
        $this->makeClass($this->first, $prog, $this->teacher, '202610001');
        $this->makeClass($this->first, $ethics, $this->otherTeacher, '202610002', 3);
        $this->otherTeacher->forceFill(['is_active' => false])->save();
        // The new term already uses the teacher on Monday 8:00.
        $this->makeClass($this->second, $math, $this->teacher, '202620001', 1, 'B');

        $this->actingAs($this->registrar)->post(route('classes.copy'), ['from_term' => $this->first->id, 'to_term' => $this->second->id])
            ->assertSessionHas('copy_skipped', fn ($s) => count($s) === 2);
        $this->assertSame(1, ClassOffering::where('term_id', $this->second->id)->count());

        $this->actingAs($this->registrar)->get(route('classes.index', ['term' => $this->second->id]))->assertSee('Copy from another term');
    }

    // ---------- Promote year level ----------

    public function test_students_move_up_one_year_after_a_preview_and_the_last_year_stays(): void
    {
        $bea = Student::create(['student_number' => '2026-0002', 'first_name' => 'Bea', 'last_name' => 'Lim', 'gender' => 'Female', 'birth_date' => '2004-01-01', 'program_id' => $this->program->id, 'year_level' => 4, 'status' => 'active']);
        $cal = Student::create(['student_number' => '2026-0003', 'first_name' => 'Cal', 'last_name' => 'Uy', 'gender' => 'Male', 'birth_date' => '2005-01-01', 'program_id' => $this->program->id, 'year_level' => 2, 'status' => 'active']);

        $this->actingAs($this->registrar)->get(route('students.promote'))
            ->assertOk()->assertSee('Year 1 → ', false)->assertSee('last year, not moved')
            // Neither has a class this year, so both are flagged and start unticked.
            ->assertSee('0 of 3 active')->assertSee('2 to check first')->assertSee('No class this academic year');

        // Confirmation is required.
        $this->actingAs($this->registrar)->post(route('students.promote.store'), ['students' => [$this->ana->id], 'last_year' => 4])
            ->assertSessionHasErrors('confirm');
        $this->assertSame(1, $this->ana->fresh()->year_level);

        // Cal is unticked (stays); Bea is in the last year and is never moved even if sent.
        $this->actingAs($this->registrar)->post(route('students.promote.store'), ['students' => [$this->ana->id, $bea->id], 'last_year' => 4, 'confirm' => 1])
            ->assertRedirect(route('students.index'))->assertSessionHas('success', '1 student moved up one year level.');
        $this->assertSame(2, $this->ana->fresh()->year_level);
        $this->assertSame(4, $bea->fresh()->year_level);
        $this->assertSame(2, $cal->fresh()->year_level);

        $this->actingAs($this->registrar)->get(route('students.promote'))->assertSee('Last done on');
        $this->actingAs($this->teacher)->get(route('students.promote'))->assertForbidden();
    }

    public function test_students_who_may_not_be_ready_are_flagged_with_the_reason_and_start_unticked(): void
    {
        $make = fn (string $number, string $first) => Student::create(['student_number' => $number, 'first_name' => $first, 'last_name' => 'Test', 'gender' => 'Male',
            'birth_date' => '2006-01-01', 'program_id' => $this->program->id, 'year_level' => 1, 'status' => 'active']);
        $cal = $make('2026-0003', 'Cal');
        $dan = $make('2026-0004', 'Dan');
        $eve = $make('2026-0005', 'Eve');

        $subject = Subject::create(['code' => 'CS101', 'title' => 'Intro', 'units' => 3]);
        $approved = $this->makeClass($this->first, $subject, $this->teacher, 'A1');
        \App\Models\GradeSheet::create(['class_offering_id' => $approved->id, 'status' => 'approved']);
        $other = Subject::create(['code' => 'CS102', 'title' => 'Programming', 'units' => 3]);
        $draft = $this->makeClass($this->first, $other, $this->teacher, 'A2', 2);

        $grade = function (Student $student, ClassOffering $class, array $grade) {
            $enrollment = Enrollment::create(['student_id' => $student->id, 'class_offering_id' => $class->id, 'status' => 'enrolled', 'requested_at' => '2026-08-01', 'enrolled_at' => '2026-08-01']);
            if ($grade) {
                \App\Models\Grade::create(['enrollment_id' => $enrollment->id] + $grade);
            }
        };
        $grade($this->ana, $approved, ['midterm' => 1.5, 'final' => 1.5, 'rating' => 1.5]);   // passed: ready
        $grade($cal, $approved, ['special' => 'INC']);
        $grade($dan, $approved, ['midterm' => 5, 'final' => 5, 'rating' => 5.0]);
        $grade($eve, $approved, ['midterm' => 2, 'final' => 2, 'rating' => 2.0]);
        $grade($eve, $draft, []);                                                              // grade sheet not approved yet

        $page = $this->actingAs($this->registrar)->get(route('students.promote'))->assertOk()
            ->assertSee('1 of 4 active')->assertSee('3 to check first')
            ->assertSee('INC in CS101')->assertSee('Failed CS101')->assertSee('1 class without an approved grade');

        $checks = $page->viewData('checks');
        $this->assertArrayNotHasKey($this->ana->id, $checks);
        $this->assertSame(['1 class without an approved grade'], $checks[$eve->id]);

        // Ana starts ticked; the flagged students start unticked but can still be ticked and moved.
        $html = $page->getContent();
        $this->assertMatchesRegularExpression('/value="' . $this->ana->id . '" id="promote' . $this->ana->id . '"\s+checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="' . $cal->id . '" id="promote' . $cal->id . '"\s+checked/', $html);
        $this->actingAs($this->registrar)->post(route('students.promote.store'), ['students' => [$cal->id], 'last_year' => 4, 'confirm' => 1])
            ->assertSessionHas('success', '1 student moved up one year level.');
        $this->assertSame(2, $cal->fresh()->year_level);
    }

    public function test_a_student_still_in_classes_this_term_is_not_moved_up_yet(): void
    {
        $subject = Subject::create(['code' => 'CS101', 'title' => 'Intro', 'units' => 3]);
        $class = $this->makeClass($this->second, $subject, $this->teacher, 'B1');   // 2nd semester, going on now
        Enrollment::create(['student_id' => $this->ana->id, 'class_offering_id' => $class->id, 'status' => 'enrolled', 'requested_at' => '2027-01-04', 'enrolled_at' => '2027-01-04']);

        $page = $this->actingAs($this->registrar)->get(route('students.promote'))->assertOk()
            ->assertSee('in classes until May 21, 2027')->assertSee('1 still in classes · not yet');
        $this->assertStringNotContainsString('id="promote' . $this->ana->id . '"', $page->getContent());

        // Sent anyway: refused.
        $this->actingAs($this->registrar)->post(route('students.promote.store'), ['students' => [$this->ana->id], 'last_year' => 4, 'confirm' => 1])
            ->assertSessionHas('warning', '0 students moved up one year level. 1 still in classes was not moved.');
        $this->assertSame(1, $this->ana->fresh()->year_level);

        // Once the term is closed, she can be moved up.
        $this->second->forceFill(['closed_at' => now()])->save();
        $this->actingAs($this->registrar)->post(route('students.promote.store'), ['students' => [$this->ana->id], 'last_year' => 4, 'confirm' => 1])
            ->assertSessionHas('success', '1 student moved up one year level.');
        $this->assertSame(2, $this->ana->fresh()->year_level);
    }

    public function test_past_documents_keep_the_year_level_of_that_term_after_a_promotion(): void
    {
        $this->ana->forceFill(['section' => 'A'])->save();
        $subject = Subject::create(['code' => 'CS101', 'title' => 'Intro', 'units' => 3]);
        $class = $this->makeClass($this->first, $subject, $this->teacher, 'A1');
        $enrollment = Enrollment::create(['student_id' => $this->ana->id, 'class_offering_id' => $class->id, 'status' => 'enrolled', 'requested_at' => '2026-08-03', 'enrolled_at' => '2026-08-03']);
        $this->assertSame([1, 'A'], [$enrollment->fresh()->year_level, $enrollment->fresh()->section]);

        $this->actingAs($this->registrar)->post(route('students.promote.store'), ['students' => [$this->ana->id], 'last_year' => 4, 'confirm' => 1]);
        $this->ana->refresh();
        $this->assertSame(2, $this->ana->year_level);

        // The 1st semester's form and class list still say year 1; the enrollment kept it.
        $this->assertSame(1, $enrollment->fresh()->year_level);
        $this->assertSame(['year' => 1, 'section' => 'A', 'block' => 'BSCS 1-A'], $this->ana->standingIn($this->first));
        $this->actingAs($this->registrar)->get(route('students.registration-form', ['student' => $this->ana, 'term' => $this->first->id, 'print' => 1]))
            ->assertOk()->assertSee('Year 1 · BSCS 1-A')->assertDontSee('Year 2 ·');
        $this->actingAs($this->registrar)->get(route('classes.roster', ['class_offering' => $class, 'print' => 1]))
            ->assertOk()->assertSee('BSCS 1')->assertDontSee('BSCS 2');

        // A request made before the promotion and enrolled after it counts in the new year level.
        $next = Subject::create(['code' => 'CS102', 'title' => 'Programming', 'units' => 3]);
        $request = Enrollment::create(['student_id' => $this->ana->id, 'class_offering_id' => $this->makeClass($this->second, $next, $this->teacher, 'B2', 3)->id, 'status' => 'pending', 'requested_at' => '2027-01-04']);
        $request->update(['status' => 'enrolled', 'enrolled_at' => now()]);
        $this->assertSame(2, $request->fresh()->year_level);
    }

    // ---------- Class list PDF ----------

    public function test_the_class_list_prints_for_staff_and_the_classes_own_teacher_only(): void
    {
        $class = $this->makeClass($this->second, Subject::create(['code' => 'CS101', 'title' => 'Programming 1', 'units' => 3]), $this->teacher, '202620001');
        Enrollment::create(['student_id' => $this->ana->id, 'class_offering_id' => $class->id, 'status' => 'enrolled', 'requested_at' => now(), 'enrolled_at' => now()]);

        $this->actingAs($this->teacher)->get(route('classes.show', $class))->assertSee('Class list')->assertSee(route('classes.roster', $class), false);
        $this->actingAs($this->teacher)->get(route('classes.roster', $class))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->registrar)->get(route('classes.roster', $class))->assertOk();
        $this->actingAs($this->otherTeacher)->get(route('classes.roster', $class))->assertForbidden();

        $html = view('classes.roster-pdf', ['class' => $class->load(['subject', 'teacher', 'term.academicYear', 'meetings']), 'students' => collect([$this->ana]),
            'schedule' => ['Monday 8:00 AM–9:30 AM · R-1'], 'school' => 'SIES', 'address' => '', 'logo' => null, 'generatedAt' => now(), 'generatedBy' => 'T'])->render();
        $this->assertStringContainsString('CLASS LIST', $html);
        $this->assertStringContainsString('Cruz, Ana', $html);
    }

    // ---------- Verify asks first ----------

    public function test_verify_and_mark_submitted_open_a_confirmation_window(): void
    {
        $requirement = Requirement::create(['name' => 'PSA Birth Certificate', 'is_required' => true, 'is_active' => true]);

        $page = $this->actingAs($this->registrar)->get(route('students.show', $this->ana));
        $page->assertSee('Verify PSA Birth Certificate?')->assertSee('Mark PSA Birth Certificate as submitted?')
            ->assertSee('data-confirm-fields="{&quot;status&quot;:&quot;verified&quot;}"', false);

        // The confirmed action still saves as before.
        $this->actingAs($this->registrar)->post(route('students.requirements.update', [$this->ana, $requirement]), ['status' => 'verified']);
        $this->assertSame('verified', StudentRequirement::where('requirement_id', $requirement->id)->value('status'));

        // The verifier's name opens a window with their details (name, email, role, when).
        $this->actingAs($this->registrar)->get(route('students.show', $this->ana))
            ->assertSee('data-bs-target="#verifierModal"', false)
            ->assertSee('data-name="' . $this->registrar->name . '"', false)
            ->assertSee('data-email="' . $this->registrar->email . '"', false)
            ->assertSee('data-role="Registrar"', false)
            ->assertSee('id="verifierModal"', false);

        // Once verified, the button says what it does: Undo verify (not "Mark submitted").
        $this->actingAs($this->registrar)->get(route('students.show', $this->ana))
            ->assertSee('Undo the verification of PSA Birth Certificate?')
            ->assertSee('is not asked to upload it again')
            ->assertDontSee('Mark PSA Birth Certificate as submitted?');
        $this->actingAs($this->registrar)->post(route('students.requirements.update', [$this->ana, $requirement]), ['status' => 'submitted']);
        $this->assertSame('submitted', StudentRequirement::where('requirement_id', $requirement->id)->value('status'));
    }
}
