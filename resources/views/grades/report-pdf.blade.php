<!DOCTYPE html>
{{-- Report of Grades: a student's official (registrar-approved) grades, one term or every term, with the general
     weighted average. In the SIES Campus Portal look (see pdf/_styles). Rendered to PDF by dompdf. --}}
@php
    use App\Services\StudentGrades;
    use App\Support\GradeScale;
    $n = fn ($v) => \App\Support\Num::number($v);
    $fullName = trim($student->last_name . ', ' . $student->first_name . ($student->middle_name ? ' ' . $student->middle_name : '') . ($student->suffix ? ' ' . $student->suffix : ''));
@endphp
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Report of Grades · {{ $student->full_name }}</title>
    <style>
        @include('pdf._styles')
        .fail { color: #b42318; font-weight: bold; }
        .pass { color: #0f766e; font-weight: bold; }
        .rating { font-size: 9px; font-weight: bold; color: #102f55; }
    </style>
</head>
<body>
    @include('pdf._header', ['kind' => $copy, 'docTitle' => 'Report of Grades',
        'docSub' => $term ? $term->name . ' · Academic Year ' . $term->academicYear->name : 'All terms'])

    <div class="card">
        <div class="card-title">Student</div>
        <table class="facts">
            <tr>
                <td style="width: 24%"><div class="label">Student ID</div><div class="value">{{ $student->student_number }}</div></td>
                <td><div class="label">Name</div><div class="value">{{ $fullName }}</div></td>
                <td style="width: 30%"><div class="label">Program · Year</div><div class="value">{{ $student->program?->code }} · Year {{ $student->standingIn($term)['year'] }}</div></td>
            </tr>
        </table>
    </div>

    <table class="tiles" style="margin-bottom: 10px"><tr>
        <td><div class="tile"><div class="num">{{ StudentGrades::gwa($overall['gwa']) }}</div><div class="lbl">{{ $term ? 'GWA' : 'Cumulative GWA' }}</div></div></td>
        <td><div class="tile"><div class="num">{{ $terms->sum(fn ($t) => $t['rows']->count()) }}</div><div class="lbl">Subjects</div></div></td>
        <td><div class="tile"><div class="num">{{ $n($overall['units']) }}</div><div class="lbl">Units taken</div></div></td>
        <td><div class="tile"><div class="num">{{ $n($overall['earned']) }}</div><div class="lbl">Units earned</div></div></td>
    </tr></table>

    @foreach ($terms as $block)
        <div class="card">
            <div class="card-title">{{ $block['term']->name }} · {{ $block['term']->academicYear->name }}<span class="count">GWA {{ StudentGrades::gwa($block['gwa']) }}</span></div>
            <table class="grid">
                <thead>
                    <tr>
                        <th style="width: 12%">Subject</th>
                        <th>Descriptive title</th>
                        <th style="width: 17%">Teacher</th>
                        <th class="c" style="width: 7%">Units</th>
                        <th class="c" style="width: 8%">Midterm</th>
                        <th class="c" style="width: 8%">Final</th>
                        <th class="c" style="width: 8%">Rating</th>
                        <th style="width: 10%">Remark</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($block['rows'] as $row)
                        <tr>
                            <td class="code">{{ $row['code'] }}</td>
                            <td>{{ $row['title'] }}</td>
                            <td>{{ $row['teacher'] }}</td>
                            <td class="c">{{ $n($row['units']) }}</td>
                            <td class="c">{{ GradeScale::format($row['midterm']) }}</td>
                            <td class="c">{{ GradeScale::format($row['final']) }}</td>
                            <td class="c rating">{{ $row['mark'] }}</td>
                            <td class="{{ $row['passed'] ? 'pass' : 'fail' }}">{{ $row['remark'] }}</td>
                        </tr>
                    @endforeach
                    <tr class="totals">
                        <td colspan="3">Total · {{ $block['rows']->count() }} {{ \Illuminate\Support\Str::plural('subject', $block['rows']->count()) }} · {{ $n($block['earned']) }} units earned</td>
                        <td class="c">{{ $n($block['units']) }}</td>
                        <td colspan="2" class="r">GWA</td>
                        <td class="c">{{ StudentGrades::gwa($block['gwa']) }}</td>
                        <td></td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endforeach

    <div class="note">
        Grading scale: 1.00 (97–100) · 1.25 (94–96) · 1.50 (91–93) · 1.75 (88–90) · 2.00 (85–87) · 2.25 (82–84) · 2.50 (79–81) ·
        2.75 (76–78) · 3.00 (75, lowest passing) · 5.00 failed · INC incomplete · DRP dropped. The rating is the average of the midterm
        and final grades; the GWA is weighted by units and leaves out INC and DRP.<br>
        Official grades only (approved by the registrar's office). Generated by the SIES Campus Portal.
        Printed {{ $generatedAt->format('F j, Y g:i A') }} by {{ $generatedBy }}.
    </div>

    @include('pdf._print')
</body>
</html>
