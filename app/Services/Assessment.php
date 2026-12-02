<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\Fee;
use App\Models\FeeAdjustment;
use App\Models\Payment;
use App\Models\Student;
use App\Models\Term;
use App\Support\Num;
use Illuminate\Support\Collection;

/**
 * A student's fees for a term (the assessment), worked out from the classes they are enrolled in:
 *   tuition      = units × the per-unit rate
 *   fixed fees   = each per-term fee once (Miscellaneous, Registration...)
 *   lab fees     = the per-lab-subject rate × the classes whose subject has laboratory units
 *   adjustments  = discounts and scholarships (below zero) or added charges
 * Fees set for one program apply only to its students; fees with no program apply to everyone. Nothing is charged
 * while the student has no enrolled class (requests waiting for approval are not charged yet, dropped classes no
 * longer are). The balance is due in two parts: half by the midterm due date, the rest by the finals due date.
 */
final class Assessment
{
    /**
     * Everything for one student and term: the fee lines, adjustments, payments, balance and the two dues.
     *
     * @return array{term: Term, classes: Collection, units: float, labSubjects: int, lines: array, adjustments: Collection,
     *     assessed: float, payments: Collection, paid: float, balance: float, dues: array}
     */
    public static function for(Student $student, Term $term): array
    {
        $classes = Enrollment::with('classOffering.subject')
            ->where('student_id', $student->id)->where('status', Enrollment::STATUS_ENROLLED)
            ->whereHas('classOffering', fn ($q) => $q->where('term_id', $term->id))
            ->get()->sortBy(fn ($e) => $e->classOffering->subject->code)->values();
        $units = (float) $classes->sum(fn ($e) => (float) $e->classOffering->subject->units);
        $labSubjects = $classes->filter(fn ($e) => (float) $e->classOffering->subject->lab_units > 0)->count();

        $lines = $classes->isEmpty() ? [] : self::lines(self::feesFor($term, $student->program_id), $units, $labSubjects);
        $adjustments = FeeAdjustment::with('recorder')->where('student_id', $student->id)->where('term_id', $term->id)->orderBy('id')->get();
        $assessed = round(array_sum(array_column($lines, 'amount')) + (float) $adjustments->sum('amount'), 2);

        $payments = Payment::with(['recorder', 'voider'])->where('student_id', $student->id)->where('term_id', $term->id)
            ->orderBy('paid_on')->orderBy('id')->get();
        $paid = round((float) $payments->whereNull('voided_at')->sum('amount'), 2);

        return [
            'term' => $term,
            'classes' => $classes,
            'units' => $units,
            'labSubjects' => $labSubjects,
            'lines' => $lines,
            'adjustments' => $adjustments,
            'assessed' => $assessed,
            'payments' => $payments,
            'paid' => $paid,
            'balance' => round($assessed - $paid, 2),
            'dues' => self::dues($term, $assessed, $paid),
        ];
    }

    /**
     * Assessed, paid and balance for many students of one term at once (for reports and lists).
     *
     * @return Collection<int, array{assessed: float, paid: float, balance: float, units: float}> keyed by student id
     */
    public static function summaries(Term $term, ?array $studentIds = null): Collection
    {
        $enrolled = Enrollment::with(['classOffering.subject', 'student:id,program_id'])
            ->where('status', Enrollment::STATUS_ENROLLED)
            ->whereHas('classOffering', fn ($q) => $q->where('term_id', $term->id))
            ->when($studentIds !== null, fn ($q) => $q->whereIn('student_id', $studentIds))
            ->get()->groupBy('student_id');
        $adjustments = FeeAdjustment::where('term_id', $term->id)->when($studentIds !== null, fn ($q) => $q->whereIn('student_id', $studentIds))
            ->get()->groupBy('student_id')->map(fn ($rows) => (float) $rows->sum('amount'));
        $paid = Payment::valid()->where('term_id', $term->id)->when($studentIds !== null, fn ($q) => $q->whereIn('student_id', $studentIds))
            ->selectRaw('student_id, sum(amount) as total')->groupBy('student_id')->pluck('total', 'student_id')->map(fn ($v) => (float) $v);
        $fees = Fee::where('term_id', $term->id)->get();

        return $enrolled->keys()->merge($adjustments->keys())->merge($paid->keys())->unique()
            ->mapWithKeys(function ($studentId) use ($enrolled, $adjustments, $paid, $fees) {
                $classes = $enrolled->get($studentId, collect());
                $units = (float) $classes->sum(fn ($e) => (float) $e->classOffering->subject->units);
                $labs = $classes->filter(fn ($e) => (float) $e->classOffering->subject->lab_units > 0)->count();
                $programId = $classes->first()?->student?->program_id;
                $lines = $classes->isEmpty() ? [] : self::lines($fees->filter(fn ($f) => $f->program_id === null || (int) $f->program_id === (int) $programId), $units, $labs);
                $assessed = round(array_sum(array_column($lines, 'amount')) + ($adjustments[$studentId] ?? 0), 2);
                $paidTotal = round($paid[$studentId] ?? 0, 2);

                return [(int) $studentId => ['assessed' => $assessed, 'paid' => $paidTotal, 'balance' => round($assessed - $paidTotal, 2), 'units' => $units]];
            });
    }

    /** The terms a student has fees or payments in, newest first (the current term first when it has none yet). */
    public static function termsFor(Student $student): Collection
    {
        $ids = Enrollment::where('enrollments.student_id', $student->id)->where('enrollments.status', Enrollment::STATUS_ENROLLED)
            ->join('class_offerings', 'class_offerings.id', '=', 'enrollments.class_offering_id')->pluck('class_offerings.term_id')
            ->merge(Payment::where('student_id', $student->id)->pluck('term_id'))
            ->merge(FeeAdjustment::where('student_id', $student->id)->pluck('term_id'))
            ->push(Term::where('is_current', true)->value('id'))
            ->filter()->unique();

        return Term::with('academicYear')->whereIn('id', $ids)->orderByDesc('start_date')->get();
    }

    /** The fees of a term that apply to a program's students. */
    public static function feesFor(Term $term, ?int $programId): Collection
    {
        return Fee::where('term_id', $term->id)
            ->where(fn ($q) => $q->whereNull('program_id')->when($programId, fn ($q) => $q->orWhere('program_id', $programId)))
            ->get();
    }

    /** @return array<int, array{label: string, detail: string, amount: float}> per-unit fees first, then fixed fees, then lab fees, each in the order added */
    private static function lines(Collection $fees, float $units, int $labSubjects): array
    {
        $order = [Fee::PER_UNIT => 0, Fee::PER_TERM => 1, Fee::PER_LAB_SUBJECT => 2];

        return $fees->sortBy(fn ($f) => sprintf('%d|%010d', $order[$f->basis] ?? 9, $f->id))->map(function (Fee $fee) use ($units, $labSubjects) {
            [$quantity, $detail] = match ($fee->basis) {
                Fee::PER_UNIT => [$units, Num::number($units) . ' ' . str('unit')->plural($units) . ' × ' . Num::peso($fee->amount)],
                Fee::PER_LAB_SUBJECT => [$labSubjects, $labSubjects . ' lab ' . str('subject')->plural($labSubjects) . ' × ' . Num::peso($fee->amount)],
                default => [1, ''],
            };

            return $quantity > 0 ? ['label' => $fee->name, 'detail' => $detail, 'amount' => round($quantity * (float) $fee->amount, 2)] : null;
        })->filter()->values()->all();
    }

    /**
     * The balance in two parts: half by the midterm due date, the rest by the finals due date. Payments go to the
     * midterm part first.
     *
     * @return array<int, array{label: string, due_on: ?\Carbon\CarbonInterface, amount: float, paid: float, left: float, overdue: bool}>
     */
    private static function dues(Term $term, float $assessed, float $paid): array
    {
        if ($assessed <= 0) {
            return [];
        }

        $midterm = round($assessed / 2, 2);
        $parts = [['Midterm', $term->midterm_payment_due_on, $midterm], ['Finals', $term->final_payment_due_on, round($assessed - $midterm, 2)]];
        $left = $paid;

        return array_map(function ($part) use (&$left) {
            [$label, $dueOn, $amount] = $part;
            $covered = round(min($amount, max(0, $left)), 2);
            $left -= $covered;
            $remaining = round($amount - $covered, 2);

            return ['label' => $label, 'due_on' => $dueOn, 'amount' => $amount, 'paid' => $covered, 'left' => $remaining,
                'overdue' => $remaining > 0 && $dueOn !== null && $dueOn->lt(today())];
        }, $parts);
    }
}
