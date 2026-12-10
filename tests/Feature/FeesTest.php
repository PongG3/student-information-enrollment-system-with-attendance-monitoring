<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\Fee;
use App\Models\FeeAdjustment;
use App\Models\Payment;
use App\Models\Program;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Services\ArchivePurge;
use App\Services\Assessment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Fees: the fee setup of a term, each student's assessment, payments with official receipts, discounts, reports. */
class FeesTest extends TestCase
{
    use RefreshDatabase;

    private User $registrar;
    private User $teacher;
    private Program $program;
    private Program $other;
    private Term $past;
    private Term $term;
    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 2)->setTime(9, 0));

        $year = AcademicYear::create(['name' => '2026-2027', 'start_date' => '2026-06-01', 'end_date' => '2027-05-31', 'is_current' => true]);
        $this->past = Term::create(['academic_year_id' => $year->id, 'name' => 'Mid-Year', 'start_date' => '2026-06-01', 'end_date' => '2026-07-31']);
        $this->term = Term::create(['academic_year_id' => $year->id, 'name' => '1st Semester', 'start_date' => '2026-08-03', 'end_date' => '2026-12-18',
            'is_current' => true, 'enrollment_open' => true, 'midterm_payment_due_on' => '2026-10-01', 'final_payment_due_on' => '2026-12-10']);
        $this->program = Program::create(['code' => 'BSCS', 'name' => 'BS Computer Science']);
        $this->other = Program::create(['code' => 'BSBA', 'name' => 'BS Business Administration']);

        $this->registrar = $this->makeUser('registrar');
        $this->teacher = $this->makeUser('teacher');
        $this->student = $this->makeStudent('2026-0001', 'Ana', $this->program, $this->makeUser('student'));

        // 3 + 3 units, the second with a laboratory.
        $this->enroll($this->student, 'CS101', 3, 0);
        $this->enroll($this->student, 'CS102', 2, 1);

        Fee::create(['term_id' => $this->term->id, 'name' => 'Tuition', 'basis' => Fee::PER_UNIT, 'amount' => 1000]);
        Fee::create(['term_id' => $this->term->id, 'name' => 'Miscellaneous', 'basis' => Fee::PER_TERM, 'amount' => 3500]);
        Fee::create(['term_id' => $this->term->id, 'name' => 'Laboratory', 'basis' => Fee::PER_LAB_SUBJECT, 'amount' => 1500]);
        Fee::create(['term_id' => $this->term->id, 'program_id' => $this->other->id, 'name' => 'Business kit', 'basis' => Fee::PER_TERM, 'amount' => 800]);
    }

    private function makeUser(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role, 'is_active' => true, 'must_change_password' => false])->save();

        return $user;
    }

    private function makeStudent(string $number, string $first, Program $program, ?User $user = null): Student
    {
        return Student::create(['student_number' => $number, 'first_name' => $first, 'last_name' => 'Cruz', 'status' => 'active', 'gender' => 'Female',
            'birth_date' => '2006-01-01', 'program_id' => $program->id, 'year_level' => 1, 'section' => 'A', 'user_id' => $user?->id]);
    }

    private function enroll(Student $student, string $code, float $lec, float $lab, string $status = 'enrolled'): Enrollment
    {
        $subject = Subject::firstOrCreate(['code' => $code], ['title' => $code, 'units' => $lec + $lab, 'lec_units' => $lec, 'lab_units' => $lab]);
        $class = ClassOffering::firstOrCreate(['term_id' => $this->term->id, 'subject_id' => $subject->id, 'section' => 'A'],
            ['class_code' => 'C-' . $code, 'teacher_id' => $this->teacher->id, 'capacity' => 40, 'status' => 'open']);

        return Enrollment::create(['student_id' => $student->id, 'class_offering_id' => $class->id, 'status' => $status, 'requested_at' => now(), 'enrolled_at' => now()]);
    }

    private function pay(string $or, float $amount, array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->registrar)->post(route('payments.store'), $extra + [
            'student_number' => '2026-0001', 'term_id' => $this->term->id, 'receipt_number' => $or, 'amount' => $amount,
            'purpose' => 'tuition', 'paid_on' => today()->toDateString(), 'method' => 'cash',
        ]);
    }

    public function test_the_assessment_charges_units_fixed_fees_and_labs_and_splits_the_balance_in_two(): void
    {
        $a = Assessment::for($this->student, $this->term);

        $this->assertSame(['Tuition', 'Miscellaneous', 'Laboratory'], array_column($a['lines'], 'label'));   // not the BSBA-only fee
        $this->assertSame([6000.0, 3500.0, 1500.0], array_column($a['lines'], 'amount'));
        $this->assertSame('6 units × ₱1,000.00', $a['lines'][0]['detail']);
        $this->assertSame(11000.0, $a['assessed']);
        $this->assertSame([5500.0, 5500.0], array_column($a['dues'], 'amount'));
        $this->assertTrue($a['dues'][0]['overdue']);    // Oct 1 has passed, nothing paid
        $this->assertFalse($a['dues'][1]['overdue']);

        // A pending request is not charged; with no enrolled class there is nothing to pay.
        $bea = $this->makeStudent('2026-0002', 'Bea', $this->other);
        $this->enroll($bea, 'BA101', 3, 0, 'pending');
        $this->assertSame(0.0, Assessment::for($bea, $this->term)['assessed']);
        $this->assertSame([], Assessment::for($bea, $this->term)['dues']);
    }

    public function test_the_registrar_sets_up_fees_and_copies_them_into_a_new_term(): void
    {
        $this->actingAs($this->registrar)->get(route('fees.index'))->assertOk()
            ->assertSee('Tuition')->assertSee('₱1,000.00')->assertSee('BSBA')->assertSee('Oct 1, 2026');

        $this->actingAs($this->registrar)->post(route('fees.store'), ['term_id' => $this->past->id, 'name' => 'Tuition', 'basis' => 'per_unit', 'amount' => 900])
            ->assertRedirect(route('fees.index', ['term' => $this->past->id]));
        $fee = Fee::where('term_id', $this->past->id)->first();
        $this->actingAs($this->registrar)->put(route('fees.update', $fee), ['term_id' => $this->past->id, 'name' => 'Tuition', 'basis' => 'per_unit', 'amount' => 950])->assertSessionHas('success');
        $this->assertSame('950.00', $fee->fresh()->amount);

        $next = Term::create(['academic_year_id' => $this->term->academic_year_id, 'name' => '2nd Semester', 'start_date' => '2027-01-11', 'end_date' => '2027-05-21']);
        $this->actingAs($this->registrar)->get(route('fees.index', ['term' => $next->id]))->assertSee('Copy the fees of 1st Semester');
        $this->actingAs($this->registrar)->post(route('fees.copy'), ['term_id' => $next->id, 'from_term_id' => $this->term->id])->assertSessionHas('success');
        $this->assertSame(4, Fee::where('term_id', $next->id)->count());
        $this->actingAs($this->registrar)->post(route('fees.copy'), ['term_id' => $next->id, 'from_term_id' => $this->term->id])->assertSessionHas('error');

        $this->actingAs($this->registrar)->put(route('fees.due-dates', $next), ['midterm_payment_due_on' => '2027-03-01', 'final_payment_due_on' => '2027-02-01'])
            ->assertSessionHasErrors('final_payment_due_on');
        $this->actingAs($this->registrar)->put(route('fees.due-dates', $next), ['midterm_payment_due_on' => '2027-03-01', 'final_payment_due_on' => '2027-05-10'])->assertSessionHas('success');
        $this->assertSame('2027-03-01', $next->fresh()->midterm_payment_due_on->toDateString());

        $this->actingAs($this->teacher)->get(route('fees.index'))->assertForbidden();
        $this->actingAs($this->teacher)->get(route('payments.index'))->assertForbidden();
    }

    public function test_each_payment_says_what_it_is_for(): void
    {
        $this->pay('OR-6001', 3000, ['purpose' => 'downpayment'])->assertSessionHasNoErrors();
        $this->pay('OR-6002', 150, ['purpose' => 'other', 'purpose_note' => ''])->assertSessionHasErrors('purpose_note');
        $this->pay('OR-6003', 150, ['purpose' => 'lunch'])->assertSessionHasErrors('purpose');
        $this->pay('OR-6004', 150, ['purpose' => 'other', 'purpose_note' => ' ID replacement '])->assertSessionHasNoErrors();

        $this->assertSame('Down payment', Payment::where('receipt_number', 'OR-6001')->first()->purposeLabel());
        $this->assertSame('ID replacement', Payment::where('receipt_number', 'OR-6004')->first()->purposeLabel());

        $this->actingAs($this->registrar)->get(route('payments.index'))->assertOk()
            ->assertSee('Payment for')->assertSee('Down payment')->assertSee('ID replacement');
    }

    public function test_payments_are_recorded_by_official_receipt_and_voided_not_deleted(): void
    {
        $this->pay('OR-5001', 6000)->assertSessionHas('success', 'Payment of ₱6,000.00 recorded (OR OR-5001). Balance left: ₱5,000.00.');
        $this->pay('OR-5001', 100)->assertSessionHasErrors('receipt_number');
        $this->pay('OR-5002', 100, ['student_number' => '9999-9999'])->assertSessionHasErrors('student_number');
        $this->pay('OR-5003', 100, ['paid_on' => today()->addDay()->toDateString()])->assertSessionHasErrors('paid_on');

        $a = Assessment::for($this->student, $this->term);
        $this->assertSame([0.0, 5000.0], array_column($a['dues'], 'left'));   // the midterm half is covered first

        $payment = Payment::where('receipt_number', 'OR-5001')->first();
        $this->actingAs($this->registrar)->post(route('payments.void', $payment), ['void_reason' => ''])->assertSessionHas('error');
        $this->actingAs($this->registrar)->post(route('payments.void', $payment), ['void_reason' => 'Wrong amount'])->assertSessionHas('success');
        $this->assertNotNull($payment->fresh()->voided_at);
        $this->assertSame(11000.0, Assessment::for($this->student, $this->term)['balance']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payment.voided']);

        $this->pay('OR-5004', 12000)->assertSessionHas('success', 'Payment of ₱12,000.00 recorded (OR OR-5004). Paid in full, with ₱1,000.00 paid in advance.');

        $this->actingAs($this->registrar)->get(route('payments.index'))->assertOk()
            ->assertSee('OR-5004')->assertDontSee('OR-5001')->assertSee('₱12,000.00');
        $this->actingAs($this->registrar)->get(route('payments.index', ['voided' => 1]))->assertSee('OR-5001')->assertSee('Voided');
    }

    public function test_discounts_and_charges_change_the_balance(): void
    {
        $this->actingAs($this->registrar)->post(route('students.fee-adjustments.store', $this->student),
            ['term_id' => $this->term->id, 'kind' => 'discount', 'label' => 'Academic scholarship', 'adjust_amount' => 3000])->assertSessionHas('success');
        $this->actingAs($this->registrar)->post(route('students.fee-adjustments.store', $this->student),
            ['term_id' => $this->term->id, 'kind' => 'charge', 'label' => 'Late enrollment', 'adjust_amount' => 200]);

        $this->assertSame(8200.0, Assessment::for($this->student, $this->term)['assessed']);

        $this->actingAs($this->registrar)->get(route('students.show', ['student' => $this->student, 'tab' => 'fees']))->assertOk()
            ->assertSee('Academic scholarship')->assertSee('-₱3,000.00')->assertSee('₱8,200.00');

        $this->actingAs($this->registrar)->delete(route('fee-adjustments.destroy', FeeAdjustment::where('label', 'Late enrollment')->first()))->assertSessionHas('success');
        $this->assertSame(8000.0, Assessment::for($this->student, $this->term)['assessed']);
    }

    public function test_students_see_only_their_own_fees_and_download_their_statement(): void
    {
        $this->pay('OR-5001', 2000);
        $user = User::find($this->student->user_id);

        $this->actingAs($user)->get(route('student.fees'))->assertOk()
            ->assertSee('₱11,000.00')->assertSee('₱9,000.00')->assertSee('OR OR-5001')->assertDontSee('Void');
        $this->actingAs($user)->get(route('student.fees.statement', ['term' => $this->term->id]))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($user)->get(route('students.statement', ['student' => $this->student, 'term' => $this->term->id]))->assertForbidden();
        $this->actingAs($user)->get(route('payments.index'))->assertForbidden();

        $this->actingAs($this->registrar)->get(route('students.statement', ['student' => $this->student, 'term' => $this->term->id]))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertDatabaseHas('audit_logs', ['action' => 'student.statement']);
    }

    public function test_the_collections_and_balance_reports(): void
    {
        $this->pay('OR-5001', 6000);
        $bea = $this->makeStudent('2026-0002', 'Bea', $this->other);
        $this->enroll($bea, 'BA101', 3, 0);   // 3,000 + 3,500 + 800 (BSBA) = 7,300, nothing paid

        $this->actingAs($this->registrar)->get(route('reports.show', 'collections'))->assertOk()
            ->assertSee('OR-5001')->assertSee('6000.00');
        $this->actingAs($this->registrar)->get(route('reports.show', 'balances'))->assertOk()
            ->assertSee('Cruz, Ana')->assertSee('5000.00')->assertSee('Cruz, Bea')->assertSee('7300.00')->assertSee('Overdue 3650.00')
            ->assertSee('12300.00');   // outstanding
        $this->actingAs($this->registrar)->get(route('reports.show', ['balances', 'program' => $this->other->id]))->assertDontSee('Cruz, Ana');
        $this->actingAs($this->teacher)->get(route('reports.show', 'collections'))->assertForbidden();
    }

    public function test_an_archived_student_with_payments_is_kept(): void
    {
        $loner = $this->makeStudent('2026-0003', 'Cara', $this->program);
        Payment::create(['student_id' => $loner->id, 'term_id' => $this->term->id, 'receipt_number' => '0099', 'amount' => 500, 'paid_on' => today(), 'method' => 'cash']);
        $loner->delete();

        $this->assertTrue(ArchivePurge::hasHistory($loner));
    }

    public function test_the_registration_form_shows_the_assessment_of_fees(): void
    {
        $this->pay('OR-5001', 6000);
        $data = null;
        \Illuminate\Support\Facades\View::composer('registration.form', function ($view) use (&$data) {
            $data = $view->getData();
        });

        $this->actingAs($this->registrar)->get(route('students.registration-form', ['student' => $this->student, 'term' => $this->term->id]))
            ->assertOk()->assertHeader('content-type', 'application/pdf');
        $html = view('registration.form', $data)->render();
        $this->assertStringContainsString('ASSESSMENT OF FEES', $html);
        foreach (['6 units × ₱1,000.00', '₱11,000.00', '₱5,500.00'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        // The dues show only their amounts: no dates, no overdue marks.
        $this->assertStringNotContainsString('Oct 1, 2026', $html);
        $this->assertStringNotContainsString('overdue', $html);
        // The dues end with the total: payments and the balance are on the Statement of Account, not here.
        $this->assertStringNotContainsString('Balance', $html);
        $this->assertStringNotContainsString('Paid so far', $html);

        // A term without fees set up: no fee section.
        \App\Models\Fee::query()->delete();
        $this->actingAs(User::find($this->student->user_id))->get(route('student.registration-form', ['term' => $this->term->id]))->assertOk();
        $html = view('registration.form', $data)->render();
        $this->assertStringNotContainsString('ASSESSMENT OF FEES', $html);
    }
}
