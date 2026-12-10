<?php

namespace App\Http\Controllers;

use App\Models\FeeAdjustment;
use App\Models\Payment;
use App\Models\Student;
use App\Models\Term;
use App\Services\Assessment;
use App\Support\AuditLogger;
use App\Support\Like;
use App\Support\Num;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Payments (administrator and registrar): every payment recorded with the number of the official receipt that was
 * issued, the day's collections, and voiding a wrong entry with a reason (never deleting it). Also discounts,
 * scholarships and added charges on one student's fees.
 */
class PaymentController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'term' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'method' => ['nullable', Rule::in(array_keys(Payment::METHODS))],
            'voided' => ['nullable', 'boolean'],
        ]);
        $terms = Term::with('academicYear')->orderByDesc('start_date')->get();
        $termId = $request->has('term') ? ($request->integer('term') ?: null) : $terms->firstWhere('is_current', true)?->id;

        $query = Payment::with(['student.program', 'term.academicYear', 'recorder'])
            ->when($termId, fn ($q) => $q->where('term_id', $termId))
            ->when(! empty($filters['from']), fn ($q) => $q->whereDate('paid_on', '>=', $filters['from']))
            ->when(! empty($filters['to']), fn ($q) => $q->whereDate('paid_on', '<=', $filters['to']))
            ->when(! empty($filters['method']), fn ($q) => $q->where('method', $filters['method']))
            ->when(! $request->boolean('voided'), fn ($q) => $q->whereNull('voided_at'))
            ->when(! empty($filters['search']), function ($q) use ($filters) {
                foreach (preg_split('/\s+/', trim($filters['search'])) as $word) {
                    $like = Like::contains($word);
                    $q->where(fn ($w) => $w->where('receipt_number', 'like', $like)
                        ->orWhereHas('student', fn ($s) => $s->withTrashed()->where(fn ($s) => $s->where('student_number', 'like', $like)
                            ->orWhere('first_name', 'like', $like)->orWhere('last_name', 'like', $like))));
                }
            });

        $total = (clone $query)->whereNull('voided_at')->sum('amount');
        $payments = $query->orderByDesc('paid_on')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('payments.index', [
            'payments' => $payments,
            'terms' => $terms,
            'termId' => $termId,
            'total' => (float) $total,
            'today' => (float) Payment::valid()->whereDate('paid_on', today())->sum('amount'),
            'todayCount' => Payment::valid()->whereDate('paid_on', today())->count(),
            'filtered' => collect($filters)->except('term')->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'student_number' => ['required', 'string', 'max:20'],
            'term_id' => ['required', 'integer', 'exists:terms,id'],
            'receipt_number' => ['required', 'string', 'max:30', 'unique:payments,receipt_number'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'purpose' => ['required', Rule::in(array_keys(Payment::PURPOSES))],
            'purpose_note' => ['nullable', 'required_if:purpose,other', 'string', 'max:100'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'method' => ['required', Rule::in(array_keys(Payment::METHODS))],
            'reference' => ['nullable', 'string', 'max:60'],
        ], [
            'receipt_number.unique' => 'Official receipt :input is already recorded. Each receipt number is used once.',
            'paid_on.before_or_equal' => 'The payment date cannot be in the future.',
            'purpose_note.required_if' => 'Say what the payment is for, e.g. ID replacement.',
        ], ['receipt_number' => 'official receipt number', 'student_number' => 'student ID', 'purpose' => 'payment for']);

        $student = Student::where('student_number', trim($data['student_number']))->first();
        if (! $student) {
            return back()->withErrors(['student_number' => 'No active student has this ID.'])->withInput();
        }
        $term = Term::with('academicYear')->findOrFail($data['term_id']);

        $payment = Payment::create([
            'student_id' => $student->id, 'term_id' => $term->id, 'receipt_number' => trim($data['receipt_number']),
            'amount' => $data['amount'], 'purpose' => $data['purpose'],
            'purpose_note' => $data['purpose'] === 'other' ? trim($data['purpose_note']) : null, 'paid_on' => $data['paid_on'], 'method' => $data['method'],
            'reference' => $data['reference'] ?? null, 'recorded_by' => $request->user()->id,
        ]);

        $balance = Assessment::for($student, $term)['balance'];
        AuditLogger::log('payment.recorded', $payment, "Recorded payment OR {$payment->receipt_number} of " . Num::peso($payment->amount)
            . " ({$payment->purposeLabel()}) from {$student->full_name} ({$student->student_number}) for {$term->name} · {$term->academicYear->name}");

        return back()->with('tab', 'fees')->with('success', 'Payment of ' . Num::peso($payment->amount) . " recorded (OR {$payment->receipt_number}). "
            . ($balance > 0 ? 'Balance left: ' . Num::peso($balance) . '.' : ($balance < 0 ? 'Paid in full, with ' . Num::peso(-$balance) . ' paid in advance.' : 'Paid in full.')));
    }

    /** A wrong entry is voided with a reason; its receipt number stays on record. */
    public function void(Request $request, Payment $payment)
    {
        // The modal is filled per payment, so a missing reason comes back as a message rather than a field error.
        $data = ['void_reason' => mb_substr(trim((string) $request->input('void_reason')), 0, 255)];
        if ($data['void_reason'] === '') {
            return back()->with('tab', 'fees')->with('error', "Give a reason to void OR {$payment->receipt_number}.");
        }
        if ($payment->isVoided()) {
            return back()->with('error', "OR {$payment->receipt_number} is already voided.");
        }

        $payment->forceFill(['voided_at' => now(), 'voided_by' => $request->user()->id, 'void_reason' => $data['void_reason']])->save();
        AuditLogger::log('payment.voided', $payment, "Voided payment OR {$payment->receipt_number} of " . Num::peso($payment->amount)
            . " from {$payment->student->full_name} ({$payment->student->student_number}): {$data['void_reason']}");

        return back()->with('tab', 'fees')->with('success', "OR {$payment->receipt_number} voided. It no longer counts toward the balance.");
    }

    /** A discount or scholarship (taken off) or an added charge on one student's fees for a term. */
    public function adjust(Request $request, Student $student)
    {
        $data = $request->validate([
            'term_id' => ['required', 'integer', 'exists:terms,id'],
            'label' => ['required', 'string', 'max:100'],
            'kind' => ['required', Rule::in(['discount', 'charge'])],
            'adjust_amount' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
        ], [], ['label' => 'description', 'adjust_amount' => 'amount']);

        $amount = round((float) $data['adjust_amount'], 2) * ($data['kind'] === 'discount' ? -1 : 1);
        $adjustment = FeeAdjustment::create(['student_id' => $student->id, 'term_id' => $data['term_id'], 'label' => $data['label'],
            'amount' => $amount, 'recorded_by' => $request->user()->id]);

        AuditLogger::log('fee.adjusted', $student, ($amount < 0 ? 'Discount' : 'Added charge') . " \"{$adjustment->label}\" of " . Num::peso(abs($amount))
            . " for {$student->full_name} ({$student->student_number}), {$adjustment->term->name} · {$adjustment->term->academicYear->name}");

        return redirect()->route('students.show', ['student' => $student, 'tab' => 'fees', 'fee_term' => $adjustment->term_id])
            ->with('success', ($amount < 0 ? 'Discount' : 'Charge') . " \"{$adjustment->label}\" added.");
    }

    public function removeAdjustment(FeeAdjustment $adjustment)
    {
        $adjustment->delete();
        AuditLogger::log('fee.adjustment_removed', $adjustment->student, "Removed \"{$adjustment->label}\" (" . Num::peso($adjustment->amount)
            . ") from the fees of {$adjustment->student->full_name} ({$adjustment->student->student_number})");

        return redirect()->route('students.show', ['student' => $adjustment->student_id, 'tab' => 'fees', 'fee_term' => $adjustment->term_id])
            ->with('success', "\"{$adjustment->label}\" removed.");
    }
}
