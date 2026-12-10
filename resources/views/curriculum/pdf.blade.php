<!DOCTYPE html>
{{-- A program's curriculum, year by year and semester by semester, in the SIES Campus Portal look (see pdf/_styles).
     Rendered to PDF by dompdf. Needs: $program, $years, $summary, $count, $generatedAt, $generatedBy. --}}
@php
    use App\Http\Controllers\CurriculumController;
    use App\Models\Subject;
    $num = fn ($v) => \App\Support\Num::number($v);
    $letters = range('A', 'Z');
@endphp
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Curriculum · {{ $program->code }}</title>
    <style>
        @include('pdf._styles')
        .year { font-size: 9px; font-weight: bold; color: #102f55; letter-spacing: .8px; margin: 8px 0 5px; page-break-after: avoid; }
        .card { page-break-inside: avoid; }
        .grid td { font-size: 7.6px; padding: 4px 5px; }
        .nc { color: #8a97ab; font-size: 6.8px; }
        .summary { width: 55%; }
        .summary td { font-size: 8px; padding: 4px 9px; border-bottom: 1px solid #eef2f8; }
        .summary .r { text-align: right; font-weight: bold; }
        .summary .all td { border-top: 2px solid #102f55; border-bottom: 0; font-weight: bold; color: #102f55; }
    </style>
</head>
<body>
    @include('pdf._header', [
        'kind' => $program->code,
        'docTitle' => 'Curriculum',
        'docSub' => $program->name . ' · ' . $count . ' ' . \Illuminate\Support\Str::plural('subject', $count) . ' · ' . $num($summary['total']) . ' units',
    ])

    @foreach ($years as $year => $semesters)
        <div class="year">{{ $year ? Subject::yearHeading($year) : 'NOT PLACED IN A YEAR' }}</div>
        @foreach ($semesters as $semester => $subjects)
            @php
                $sum = CurriculumController::totals($subjects);
            @endphp
            <div class="card">
                <div class="card-title">{{ $semester ? Subject::SEMESTERS[$semester] : 'No semester' }}<span class="count">{{ $subjects->count() }} {{ \Illuminate\Support\Str::plural('subject', $subjects->count()) }} · {{ $num($sum['units']) }} units</span></div>
                {{-- One header row: dompdf sizes columns from the first row, so a two-row header (Credit unit over
                     Lec / Lab) would widen the number columns and squeeze the titles. --}}
                <table class="grid">
                    <thead>
                        <tr>
                            <th style="width: 10%">Code</th>
                            <th>Title</th>
                            <th class="c" style="width: 7%">Lec units</th>
                            <th class="c" style="width: 7%">Lab units</th>
                            <th class="c" style="width: 7%">Lec hrs</th>
                            <th class="c" style="width: 7%">Lab hrs</th>
                            <th style="width: 22%">Prerequisite</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($subjects as $subject)
                            @php
                                $v = $subject->entry;
                                $wrap = fn ($x) => $subject->is_credit ? $x : '(' . $x . ')';
                                $standing = $v['standing_year'] ? Subject::ordinal((int) $v['standing_year']) . ' year standing' : null;
                            @endphp
                            <tr>
                                <td class="code">{{ $subject->code }}</td>
                                <td>{{ $subject->title }}@unless ($subject->is_credit) <span class="nc">(non-credit)</span>@endunless</td>
                                <td class="c">{{ $wrap($num($v['lec_units'])) }}</td>
                                <td class="c">{{ $v['lab_units'] ? $num($v['lab_units']) : '' }}</td>
                                <td class="c">{{ $v['lec_hours'] ? $wrap($v['lec_hours']) : '' }}</td>
                                <td class="c">{{ $v['lab_hours'] ?: '' }}</td>
                                <td>{{ $subject->entryPrerequisites->push($standing)->filter()->implode(', ') ?: 'None' }}</td>
                            </tr>
                        @endforeach
                        <tr class="totals">
                            <td>Total</td>
                            <td>{{ $num($sum['units']) }} units <span class="nc">(lec + lab)</span></td>
                            <td class="c">{{ $num($sum['lec_units']) }}</td>
                            <td class="c">{{ $num($sum['lab_units']) }}</td>
                            <td class="c">{{ $sum['lec_hours'] }}</td>
                            <td class="c">{{ $sum['lab_hours'] }}</td>
                            <td class="nc">{{ $sum['non_credit'] ? '+ (' . $num($sum['non_credit']) . ') non-credit' : '' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        @endforeach
    @endforeach

    @if ($summary['groups'] !== [])
        <div class="card summary">
            <div class="card-title">Summary</div>
            <table style="width: 100%; border-collapse: collapse">
                @foreach ($summary['groups'] as $i => $group)
                    <tr>
                        <td>{{ $letters[$i] }}. {{ $group['label'] }}</td>
                        <td class="r">{{ $group['non_credit'] ? '(' . $num($group['units']) . ')' : $num($group['units']) }}</td>
                    </tr>
                @endforeach
                <tr class="all"><td style="text-align: right">TOTAL UNITS</td><td class="r">{{ $num($summary['total']) }}</td></tr>
            </table>
        </div>
    @endif

    <div class="note">
        Units in parentheses are non-credit and are not counted in the totals. A subject's prerequisites must be passed before it is taken.<br>
        Generated by the SIES Campus Portal. Printed {{ $generatedAt->format('F j, Y g:i A') }} by {{ $generatedBy }}.
    </div>

    @include('pdf._print')
</body>
</html>
