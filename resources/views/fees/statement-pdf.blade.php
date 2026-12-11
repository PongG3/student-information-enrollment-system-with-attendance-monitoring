<!DOCTYPE html>
{{-- Statement of Account: a student's fees for one term (assessment, discounts, payments, balance and the two dues),
     in the SIES Campus Portal look (see pdf/_styles). Rendered to PDF by dompdf. --}}
@php
    use App\Support\Num;
    $a = $account;
    $term = $a['term'];
    $fullName = trim($student->last_name . ', ' . $student->first_name . ($student->middle_name ? ' ' . $student->middle_name : '') . ($student->suffix ? ' ' . $student->suffix : ''));
@endphp
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Statement of Account · {{ $student->full_name }}</title>
    <style>
        @include('pdf._styles')
        .due { color: #b42318; font-weight: bold; }
        .ok { color: #0f766e; font-weight: bold; }
        .void td { color: #8a97ab; }
        .void .amt { text-decoration: line-through; }
    </style>
</head>
<body>
    @include('pdf._header', ['kind' => $copy, 'docTitle' => 'Statement of Account', 'docSub' => $term->name . ' · Academic Year ' . $term->academicYear->name])

    <div class="card">
        <div class="card-title">Student</div>
        <table class="facts">
            <tr>
                <td style="width: 22%"><div class="label">Student ID</div><div class="value">{{ $student->student_number }}</div></td>
                <td><div class="label">Name</div><div class="value">{{ $fullName }}</div></td>
                <td style="width: 22%"><div class="label">Program · Year</div><div class="value">{{ $student->program?->code }} · Year {{ $student->standingIn($term)['year'] }}</div></td>
                <td style="width: 18%"><div class="label">Units enrolled</div><div class="value">{{ Num::number($a['units']) }}</div></td>
            </tr>
        </table>
    </div>

    <table class="tiles" style="margin-bottom: 10px"><tr>
        <td><div class="tile"><div class="num">{{ Num::peso($a['assessed']) }}</div><div class="lbl">Total fees</div></div></td>
        <td><div class="tile"><div class="num">{{ Num::peso($a['paid']) }}</div><div class="lbl">Paid</div></div></td>
        <td><div class="tile"><div class="num">{{ Num::peso(abs($a['balance'])) }}</div><div class="lbl">{{ $a['balance'] < 0 ? 'Paid in advance' : 'Balance' }}</div></div></td>
    </tr></table>

    <div class="card">
        <div class="card-title">Assessment<span class="count">{{ $a['classes']->count() }} {{ \Illuminate\Support\Str::plural('class', $a['classes']->count()) }}</span></div>
        <table class="grid">
            <thead><tr><th>Fee</th><th>Computation</th><th class="r" style="width: 22%">Amount</th></tr></thead>
            <tbody>
                @forelse ($a['lines'] as $line)
                    <tr><td>{{ $line['label'] }}</td><td class="muted">{{ $line['detail'] }}</td><td class="r">{{ Num::peso($line['amount']) }}</td></tr>
                @empty
                    @if ($a['adjustments']->isEmpty())<tr><td colspan="3" class="empty">No fees: not enrolled in a class this term.</td></tr>@endif
                @endforelse
                @foreach ($a['adjustments'] as $adjustment)
                    <tr><td>{{ $adjustment->label }}</td><td class="muted">{{ $adjustment->amount < 0 ? 'Discount' : 'Added charge' }}</td><td class="r">{{ Num::peso($adjustment->amount) }}</td></tr>
                @endforeach
                <tr class="totals"><td colspan="2">Total fees</td><td class="r">{{ Num::peso($a['assessed']) }}</td></tr>
            </tbody>
        </table>
    </div>

    @if ($a['dues'])
        <div class="card">
            <div class="card-title">Payment schedule</div>
            <table class="grid">
                <thead><tr><th>Due</th><th>Date</th><th class="r">Amount</th><th class="r">Paid</th><th class="r">Left</th></tr></thead>
                <tbody>
                    @foreach ($a['dues'] as $due)
                        <tr>
                            <td>{{ $due['label'] }}</td>
                            <td>{{ $due['due_on']?->format('M j, Y') ?? 'Not set' }}</td>
                            <td class="r">{{ Num::peso($due['amount']) }}</td>
                            <td class="r">{{ Num::peso($due['paid']) }}</td>
                            <td class="r {{ $due['left'] <= 0 ? 'ok' : ($due['overdue'] ? 'due' : '') }}">{{ $due['left'] <= 0 ? 'Paid' : Num::peso($due['left']) . ($due['overdue'] ? ' overdue' : '') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="card">
        <div class="card-title">Payments<span class="count">{{ $a['payments']->whereNull('voided_at')->count() }}</span></div>
        <table class="grid">
            <thead><tr><th style="width: 18%">OR number</th><th style="width: 16%">Date</th><th>For</th><th>Paid by</th><th class="r" style="width: 22%">Amount</th></tr></thead>
            <tbody>
                @forelse ($a['payments'] as $payment)
                    <tr @class(['void' => $payment->isVoided()])>
                        <td class="code">{{ $payment->receipt_number }}</td>
                        <td>{{ $payment->paid_on->format('M j, Y') }}</td>
                        <td>{{ $payment->purposeLabel() }}</td>
                        <td>{{ $payment->methodLabel() }}{{ $payment->reference ? ' · Ref. ' . $payment->reference : '' }}{{ $payment->isVoided() ? ' · VOIDED' : '' }}</td>
                        <td class="r amt">{{ Num::peso($payment->amount) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">No payments yet.</td></tr>
                @endforelse
                <tr class="totals"><td colspan="4">Total paid</td><td class="r">{{ Num::peso($a['paid']) }}</td></tr>
                <tr class="totals"><td colspan="3">{{ $a['balance'] < 0 ? 'Paid in advance' : 'Balance' }}</td><td class="r">{{ Num::peso(abs($a['balance'])) }}</td></tr>
            </tbody>
        </table>
    </div>

    <div class="note">
        Tuition is the units of the enrolled classes × the rate per unit; laboratory fees are charged for each class with laboratory units.
        Half of the total is due by the midterm due date and the rest by the finals due date. Voided payments do not count.
        Keep your official receipts. Generated by the SIES Campus Portal. Printed {{ $generatedAt->format('F j, Y g:i A') }} by {{ $generatedBy }}.
    </div>

    @include('pdf._print')
</body>
</html>
