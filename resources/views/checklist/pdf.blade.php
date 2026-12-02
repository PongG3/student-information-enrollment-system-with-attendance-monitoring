<!DOCTYPE html>
{{-- Curriculum checklist: a student's progress through their program's curriculum, year by year and semester by
     semester, in the SIES Campus Portal look (see pdf/_styles). Rendered to PDF by dompdf. --}}
@php
    use App\Models\Subject;
    use App\Services\CurriculumChecklist;
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
    $fullName = trim($student->last_name . ', ' . $student->first_name . ($student->middle_name ? ' ' . $student->middle_name : '') . ($student->suffix ? ' ' . $student->suffix : ''));
    $yearNames = [1 => 'First Year', 2 => 'Second Year', 3 => 'Third Year', 4 => 'Fourth Year', 5 => 'Fifth Year', 6 => 'Sixth Year'];
    $tone = ['passed' => 'pass', 'credited' => 'pass', 'taking' => 'now', 'requested' => 'now', 'failed' => 'fail', 'inc' => 'fail', 'drp' => 'fail', 'not_taken' => 'muted'];
@endphp
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Curriculum checklist · {{ $student->full_name }}</title>
    <style>
        @include('pdf._styles')
        .pass { color: #0f766e; font-weight: bold; }
        .fail { color: #b42318; font-weight: bold; }
        .now { color: #102f55; font-weight: bold; }
        .year { font-size: 9px; font-weight: bold; color: #102f55; letter-spacing: .8px; margin: 8px 0 5px; }
        .bar { height: 6px; background: #eef2f8; border-radius: 3px; }
        .bar div { height: 6px; background: #23b5a2; border-radius: 3px; }
        .grid td { font-size: 7.6px; padding: 4px 5px; }
    </style>
</head>
<body>
    @include('pdf._header', ['kind' => $copy, 'docTitle' => 'Curriculum Checklist', 'docSub' => $program->name . ' (' . $program->code . ')'])

    <div class="card">
        <div class="card-title">Student</div>
        <table class="facts">
            <tr>
                <td style="width: 22%"><div class="label">Student ID</div><div class="value">{{ $student->student_number }}</div></td>
                <td><div class="label">Name</div><div class="value">{{ $fullName }}</div></td>
                <td style="width: 18%"><div class="label">Program · Year</div><div class="value">{{ $program->code }} · Year {{ $student->year_level }}</div></td>
                <td style="width: 26%">
                    <div class="label">Units earned</div>
                    <div class="value">{{ $num($totals['earned']) }} of {{ $num($totals['units']) }} · {{ $totals['percent'] }}%</div>
                    <div class="bar" style="margin-top: 3px"><div style="width: {{ $totals['percent'] }}%"></div></div>
                </td>
            </tr>
        </table>
    </div>

    <table class="tiles" style="margin-bottom: 6px"><tr>
        @foreach ([['Passed / credited', $totals['done']], ['Taking now', $totals['taking']], ['Not passed', $totals['not_passed']], ['Not taken', $totals['remaining']], ['GWA', \App\Services\StudentGrades::gwa($gwa)]] as [$label, $value])
            <td><div class="tile"><div class="num">{{ $value }}</div><div class="lbl">{{ $label }}</div></div></td>
        @endforeach
    </tr></table>

    @foreach ($years as $year => $semesters)
        <div class="year">{{ $year ? strtoupper($yearNames[$year] ?? Subject::ordinal($year) . ' Year') : 'NOT PLACED IN A YEAR' }}</div>
        @foreach ($semesters as $semester => $rows)
            <div class="card">
                <div class="card-title">{{ $semester ? Subject::SEMESTERS[$semester] : 'No semester' }}<span class="count">{{ $rows->whereIn('status', ['passed', 'credited'])->count() }} of {{ $rows->count() }} done</span></div>
                <table class="grid">
                    <thead><tr>
                        <th style="width: 11%">Code</th><th>Title</th><th class="c" style="width: 6%">Units</th>
                        <th style="width: 16%">Prerequisite</th><th class="c" style="width: 7%">Grade</th><th style="width: 24%">Status</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td class="code">{{ $row['subject']->code }}</td>
                                <td>{{ $row['subject']->title }}</td>
                                <td class="c">{{ $row['subject']->is_credit ? $num($row['units']) : '(' . $num($row['units']) . ')' }}</td>
                                <td>{{ $row['prerequisites']->pluck('code')->implode(', ') ?: 'None' }}</td>
                                <td class="c code">{{ $row['grade'] ?? '' }}</td>
                                <td>
                                    <span class="{{ $tone[$row['status']] }}">{{ CurriculumChecklist::LABELS[$row['status']] }}</span>
                                    @if ($row['when'])<span class="muted"> · {{ $row['status'] === 'credited' ? 'at ' . $row['when'] : $row['when'] }}</span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endforeach
    @endforeach

    <div class="note">
        Passed: official grade 1.00–3.00 approved by the registrar's office · Credited: taken at another school · Taking: enrolled, grade not yet approved ·
        Not passed: 5.00, INC or DRP. Units earned count credit subjects placed in the curriculum; units in parentheses are non-credit.<br>
        Generated by the SIES Campus Portal. Printed {{ $generatedAt->format('F j, Y g:i A') }} by {{ $generatedBy }}.
    </div>
</body>
</html>
