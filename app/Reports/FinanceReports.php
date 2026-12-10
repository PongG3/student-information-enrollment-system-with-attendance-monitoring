<?php

namespace App\Reports;

use App\Models\Payment;
use App\Models\Program;
use App\Models\Student;
use App\Models\Term;
use App\Services\Assessment;
use Illuminate\Validation\ValidationException;

/**
 * The fee reports (administrator and registrar): money collected over a period, and each student's balance for a
 * term. Kept apart from ReportService, which builds the academic and attendance reports.
 */
final class FinanceReports
{
    public const CATALOG = [
        'collections' => [
            'title' => 'Collections',
            'description' => 'Payments received over a period, by official receipt, with totals per payment method.',
            'group' => 'Fees and payments',
            'roles' => ['admin', 'registrar'],
        ],
        'balances' => [
            'title' => 'Student balances',
            'description' => 'Each enrolled student\'s fees, payments and balance for a term, with what is overdue.',
            'group' => 'Fees and payments',
            'roles' => ['admin', 'registrar'],
        ],
    ];

    public static function fields(string $slug, array $termOptions): array
    {
        $programs = ['name' => 'program', 'label' => 'Program', 'type' => 'select', 'options' => ['' => 'All programs'] + Program::orderBy('code')->pluck('code', 'id')->all()];

        return match ($slug) {
            'collections' => [
                ['name' => 'from', 'label' => 'From', 'type' => 'date'],
                ['name' => 'to', 'label' => 'To', 'type' => 'date'],
                ['name' => 'term', 'label' => 'For the term', 'type' => 'select', 'options' => ['' => 'Any term'] + array_diff_key($termOptions, ['' => 1, 'all' => 1])],
                ['name' => 'method', 'label' => 'Paid by', 'type' => 'select', 'options' => ['' => 'Any method'] + Payment::METHODS],
            ],
            'balances' => [
                ['name' => 'term', 'label' => 'Term', 'type' => 'select', 'options' => ['' => 'Current term'] + array_diff_key($termOptions, ['' => 1, 'all' => 1])],
                $programs,
                ['name' => 'balance', 'label' => 'Show', 'type' => 'select', 'options' => ['' => 'Students with a balance', 'overdue' => 'Overdue only', 'all' => 'Every enrolled student']],
            ],
        };
    }

    public static function build(string $slug, array $f): Report
    {
        return $slug === 'collections' ? self::collections($f) : self::balances($f);
    }

    private static function collections(array $f): Report
    {
        // Without dates: this month so far.
        $from = $f['from'] ?? (empty($f['to']) ? today()->startOfMonth()->toDateString() : null);
        $to = $f['to'] ?? null;
        $term = ! empty($f['term']) && $f['term'] !== 'all' ? Term::with('academicYear')->find($f['term']) : null;

        $payments = Payment::valid()->with(['student.program', 'term.academicYear', 'recorder'])
            ->when($from, fn ($q) => $q->whereDate('paid_on', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('paid_on', '<=', $to))
            ->when($term, fn ($q) => $q->where('term_id', $term->id))
            ->when(! empty($f['method']), fn ($q) => $q->where('method', $f['method']))
            ->orderBy('paid_on')->orderBy('receipt_number')->get();

        $rows = $payments->map(fn (Payment $p) => [
            $p->paid_on->format('Y-m-d'), $p->receipt_number, $p->student->student_number, $p->student->full_name,
            $p->student->program?->code, $p->term->name . ' · ' . $p->term->academicYear->name,
            $p->purposeLabel(), $p->methodLabel() . ($p->reference ? ' · ' . $p->reference : ''), self::money($p->amount), $p->recorder?->name,
        ])->all();

        $summary = ['Payments' => $payments->count(), 'Total collected (₱)' => self::money($payments->sum('amount'))];
        foreach ($payments->groupBy('method') as $method => $group) {
            $summary[(Payment::METHODS[$method] ?? $method) . ' (₱)'] = self::money($group->sum('amount'));
        }

        return new Report('collections', 'Collections',
            array_filter([
                'Period' => ($from ? date('M j, Y', strtotime($from)) : 'The beginning') . ' to ' . ($to ? date('M j, Y', strtotime($to)) : 'today'),
                'Term' => $term ? $term->name . ' · ' . $term->academicYear->name : null,
                'Paid by' => ! empty($f['method']) ? Payment::METHODS[$f['method']] ?? null : null,
            ]),
            ['Date', 'OR number', 'Student ID', 'Student', 'Program', 'Term', 'For', 'Paid by', 'Amount (₱)', 'Recorded by'],
            $rows, $summary, 'landscape',
            'Voided payments are left out. Each official receipt number appears once.');
    }

    private static function balances(array $f): Report
    {
        $term = ! empty($f['term']) && $f['term'] !== 'all' ? Term::with('academicYear')->find($f['term']) : Term::with('academicYear')->where('is_current', true)->first();
        if (! $term) {
            throw ValidationException::withMessages(['term' => 'Choose a term.']);
        }

        $summaries = Assessment::summaries($term);
        $students = Student::withTrashed()->with('program')->whereIn('id', $summaries->keys())
            ->when(! empty($f['program']), fn ($q) => $q->where('program_id', (int) $f['program']))
            ->orderBy('last_name')->orderBy('first_name')->get();
        $show = $f['balance'] ?? '';
        $midtermPast = $term->midterm_payment_due_on?->lt(today());
        $finalPast = $term->final_payment_due_on?->lt(today());

        $rows = [];
        $totals = ['assessed' => 0, 'paid' => 0, 'balance' => 0];
        foreach ($students as $student) {
            $s = $summaries[$student->id];
            // Overdue: past the midterm date, more than half still unpaid; past the finals date, anything unpaid.
            $overdueAmount = $finalPast ? max(0, $s['balance']) : ($midtermPast ? max(0, round($s['assessed'] / 2, 2) - $s['paid']) : 0);
            if (($show === '' && $s['balance'] <= 0) || ($show === 'overdue' && $overdueAmount <= 0)) {
                continue;
            }
            $rows[] = [
                $student->student_number, $student->full_name, $student->program?->code, $student->year_level,
                \App\Support\Num::number($s['units']), self::money($s['assessed']), self::money($s['paid']), self::money($s['balance']),
                $s['balance'] <= 0 ? 'Paid' : ($overdueAmount > 0 ? 'Overdue ' . self::money($overdueAmount) : 'With balance'),
            ];
            foreach ($totals as $key => $value) {
                $totals[$key] = $value + $s[$key];
            }
        }

        return new Report('balances', 'Student balances',
            array_filter([
                'Term' => $term->name . ' · ' . $term->academicYear->name,
                'Program' => ! empty($f['program']) ? Program::find($f['program'])?->code : null,
                'Showing' => ['' => 'Students with a balance', 'overdue' => 'Overdue only', 'all' => 'Every enrolled student'][$show] ?? null,
                'Due dates' => 'Midterm ' . ($term->midterm_payment_due_on?->format('M j, Y') ?? 'not set') . ' · Finals ' . ($term->final_payment_due_on?->format('M j, Y') ?? 'not set'),
            ]),
            ['Student ID', 'Student', 'Program', 'Year', 'Units', 'Total fees (₱)', 'Paid (₱)', 'Balance (₱)', 'Status'],
            $rows,
            ['Students' => count($rows), 'Total fees (₱)' => self::money($totals['assessed']), 'Collected (₱)' => self::money($totals['paid']), 'Outstanding (₱)' => self::money($totals['balance'])],
            'landscape',
            'Half of the fees is due by the midterm due date and the rest by the finals due date. A negative balance was paid in advance.');
    }

    /** "1234.50": a plain number, so it lines up on the right and stays a number in Excel. */
    private static function money(float|string|null $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
