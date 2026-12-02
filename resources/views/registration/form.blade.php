<!DOCTYPE html>
{{-- Certificate of Registration for one student and one term, in the SIES Campus Portal's own look (navy, teal,
     soft borders, small capital labels), inspired by the school's paper registration form. Rendered by dompdf,
     so the layout uses tables only. --}}
@php
    $u = fn ($v) => number_format((float) $v, 2);
    $n = fn ($v) => \App\Support\Num::number($v);
    $fullName = trim($student->last_name . ', ' . $student->first_name . ($student->middle_name ? ' ' . $student->middle_name : '') . ($student->suffix ? ' ' . $student->suffix : ''));
    $section = $student->section ? ($student->program?->code ?? '') . ' ' . $student->year_level . '-' . $student->section : '—';
@endphp
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Certificate of Registration · {{ $student->full_name }}</title>
    <style>
        @include('pdf._styles')
        /* The form's own: the validation box (teal). */
        .validation { border: 1.5px solid #23b5a2; border-radius: 7px; padding: 8px 10px; }
        .validation .status { font-size: 13px; font-weight: bold; color: #0f766e; letter-spacing: .5px; }
        .validation td { padding: 2px 0; font-size: 7.8px; }
        .validation .k { color: #5f6c80; width: 42%; }
        .validation .v { color: #102f55; font-weight: bold; }
        .lab { color: #0f766e; font-weight: bold; }
        .tile .num { font-size: 15px; }
        .due { color: #b42318; font-weight: bold; }
        .ok { color: #0f766e; font-weight: bold; }
        /* Fees: tighter rows, so a long fee list still fits on the page. */
        .grid.fees td { padding: 2.6px 6px; }
        .grid.fees .muted { display: inline; margin-left: 4px; }
    </style>
</head>
<body>
    @include('pdf._header', ['kind' => $copy, 'docTitle' => 'Certificate of Registration', 'docSub' => $term->name . ' · Academic Year ' . $term->academicYear->name])

    {{-- Student --}}
    <div class="card">
        <div class="card-title">STUDENT</div>
        <table class="facts">
            <tr>
                <td style="width: 24%"><div class="label">Student ID</div><div class="value">{{ $student->student_number }}</div></td>
                <td colspan="2"><div class="label">Name</div><div class="value">{{ $fullName }}</div></td>
                <td style="width: 20%"><div class="label">Status</div><div class="value"><span class="pill pill-teal">ENROLLED</span></div></td>
            </tr>
            <tr>
                <td><div class="label">Program</div><div class="value">{{ $student->program?->code }}</div></td>
                <td style="width: 34%"><div class="label">&nbsp;</div><div class="value" style="font-weight: normal">{{ $student->program?->name }}</div></td>
                <td><div class="label">Year · Block</div><div class="value">Year {{ $student->year_level }} · {{ $section }}</div></td>
                <td><div class="label">Type</div><div class="value">{{ ucfirst((string) $student->student_type) ?: '—' }}</div></td>
            </tr>
            <tr>
                <td colspan="3"><div class="label">Address</div><div class="value" style="font-weight: normal">{{ $student->address ?: '—' }}</div></td>
                <td><div class="label">Semester</div><div class="value">{{ ucfirst(strtolower($semester)) }}</div></td>
            </tr>
        </table>
    </div>

    {{-- Enrolled subjects --}}
    <div class="card" style="margin-top: 10px">
        <div class="card-title">ENROLLED SUBJECTS</div>
        <table class="grid">
            <thead>
                <tr>
                    <th style="width: 12%">Schedule code</th>
                    <th>Subject</th>
                    <th style="width: 22%">Schedule · Room</th>
                    <th style="width: 15%">Teacher</th>
                    <th class="c" style="width: 6%">Lec</th>
                    <th class="c" style="width: 6%">Lab</th>
                    <th class="c" style="width: 6%">Hrs</th>
                    <th class="r" style="width: 7%">Units</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td class="code">{{ $row['code'] }}<div class="muted">{{ $row['block'] }}</div></td>
                        <td><span class="code">{{ $row['subject'] }}</span><div>{{ $row['title'] }}</div></td>
                        <td>
                            @foreach ($row['times'] as $i => $time)
                                <div>{{ $time }} <span class="muted">· {{ $row['rooms'][$i] ?? 'TBA' }}</span></div>
                            @endforeach
                            @if ($row['times'] === [])<span class="muted">To be announced</span>@endif
                        </td>
                        <td>{{ $row['teacher'] }}</td>
                        <td class="c">{{ $n($row['lec']) }}</td>
                        <td class="c {{ $row['lab'] > 0 ? 'lab' : '' }}">{{ $n($row['lab']) }}</td>
                        <td class="c">{{ $row['hours'] }}</td>
                        <td class="r code">{{ $u($row['units']) }}</td>
                    </tr>
                @endforeach
                <tr class="totals">
                    <td colspan="4">Total · {{ $rows->count() }} {{ \Illuminate\Support\Str::plural('subject', $rows->count()) }}</td>
                    <td class="c">{{ $n($rows->sum('lec')) }}</td>
                    <td class="c">{{ $n($rows->sum('lab')) }}</td>
                    <td class="c">{{ $totalHours }}</td>
                    <td class="r">{{ $u($totalUnits) }}</td>
                </tr>
            </tbody>
        </table>
    </div>

    {{-- Assessment of fees: only once the term has fees set up (or the student has a discount or charge) --}}
    @if (! empty($account) && ($account['lines'] || $account['adjustments']->isNotEmpty()))
        @php $peso = fn ($v) => \App\Support\Num::peso($v); @endphp
        <div class="card" style="margin-top: 10px">
            <div class="card-title">ASSESSMENT OF FEES</div>
            <table><tr>
                <td style="width: 56%; padding-right: 10px; vertical-align: top">
                    <table class="grid fees">
                        <thead><tr><th>Fee</th><th class="r" style="width: 32%">Amount</th></tr></thead>
                        <tbody>
                            @foreach ($account['lines'] as $line)
                                <tr><td>{{ $line['label'] }}@if ($line['detail'])<div class="muted">{{ $line['detail'] }}</div>@endif</td><td class="r">{{ $peso($line['amount']) }}</td></tr>
                            @endforeach
                            @foreach ($account['adjustments'] as $adjustment)
                                <tr><td>{{ $adjustment->label }}<div class="muted">{{ $adjustment->amount < 0 ? 'Discount' : 'Added charge' }}</div></td><td class="r">{{ $peso($adjustment->amount) }}</td></tr>
                            @endforeach
                            <tr class="totals"><td>Total fees</td><td class="r">{{ $peso($account['assessed']) }}</td></tr>
                        </tbody>
                    </table>
                </td>
                <td style="vertical-align: top">
                    <table class="grid fees">
                        <thead><tr><th>Due</th><th>Date</th><th class="r">Amount</th></tr></thead>
                        <tbody>
                            @foreach ($account['dues'] as $due)
                                <tr>
                                    <td>{{ $due['label'] }}</td>
                                    <td>{{ $due['due_on']?->format('M j, Y') ?? 'Not set' }}</td>
                                    <td class="r">{{ $peso($due['amount']) }}@if ($due['left'] <= 0)<div class="ok">Paid</div>@elseif ($due['paid'] > 0 || $due['overdue'])<div class="{{ $due['overdue'] ? 'due' : 'muted' }}">{{ $peso($due['left']) }} left{{ $due['overdue'] ? ', overdue' : '' }}</div>@endif</td>
                                </tr>
                            @endforeach
                            <tr><td colspan="2">Paid so far</td><td class="r">{{ $peso($account['paid']) }}</td></tr>
                            <tr class="totals"><td colspan="2">{{ $account['balance'] < 0 ? 'Paid in advance' : 'Balance' }}</td><td class="r">{{ $peso(abs($account['balance'])) }}</td></tr>
                        </tbody>
                    </table>
                </td>
            </tr></table>
        </div>
    @endif

    {{-- Validation and summary --}}
    <table style="margin-top: 12px"><tr>
        <td style="width: 44%; padding-right: 10px">
            <div class="validation">
                <div class="status">&#10003; OFFICIALLY ENROLLED</div>
                <table style="margin-top: 4px">
                    <tr><td class="k">Validation no.</td><td class="v">{{ $validationNo }}</td></tr>
                    <tr><td class="k">Validated by</td><td class="v">{{ $validatedBy }}</td></tr>
                    <tr><td class="k">Date</td><td class="v">{{ $validatedOn?->format('F j, Y') ?? '—' }}</td></tr>
                </table>
            </div>
        </td>
        <td>
            <table><tr>
                <td style="padding-right: 6px"><div class="tile"><div class="num">{{ $rows->count() }}</div><div class="lbl">SUBJECTS</div></div></td>
                <td style="padding-right: 6px"><div class="tile"><div class="num">{{ $n($totalUnits) }}</div><div class="lbl">UNITS</div></div></td>
                <td><div class="tile"><div class="num">{{ $totalHours }}</div><div class="lbl">HOURS / WEEK</div></div></td>
            </tr></table>
            <div class="sign" style="margin-top: 30px">Student signature</div>
        </td>
    </tr></table>

    <div class="note">
        Generated by the SIES Campus Portal for {{ $term->name }} · {{ $term->academicYear->name }}. It lists officially enrolled subjects only;
        pending or approved requests are not included. Fees are as of the printing date; half is due by the midterm due date and the rest by the finals due date. Validated in the system, so no signature from the Registrar is needed.
        Printed {{ $generatedAt->format('F j, Y g:i A') }} by {{ $generatedBy }}.
    </div>
</body>
</html>
