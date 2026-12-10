<!DOCTYPE html>
{{-- Everything held about one student (Data Privacy Act access request), in the SIES Campus Portal look
     (see pdf/_styles). Rendered to PDF by dompdf. --}}
@php
    $facts = [
        ['Student ID', $student->student_number], ['Name', $student->full_name],
        ['Gender', $student->gender], ['Date of birth', $student->birth_date?->format('F j, Y')],
        ['Program · Year · Block', $student->program?->code . ' · Year ' . $student->year_level . ($student->section ? ' · ' . $student->section : '')],
        ['Student type', ucfirst((string) $student->student_type)],
        ['Status', $student->trashed() ? 'Archived' : ucfirst((string) $student->status)], ['Email (record)', $student->email],
        ['Contact number', $student->contact_number], ['Previous school', $student->previous_school],
        ['Portal account', $student->user ? $student->user->email . ($student->user->is_active ? '' : ' (inactive)') : 'None'],
        ['Photo on file', $student->photo_path ? 'Yes' : 'No'],
        ['Privacy consent', $student->privacy_consent_at?->format('F j, Y g:i A') ?? 'Not recorded'], ['Record created', $student->created_at?->format('F j, Y')],
    ];
@endphp
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Personal data · {{ $student->full_name }}</title>
    <style>@include('pdf._styles')</style>
</head>
<body>
    @include('pdf._header', ['kind' => 'Data privacy', 'docTitle' => 'Personal data held about a student', 'docSub' => 'Data Privacy Act of 2012 (RA 10173)'])

    <div class="card">
        <div class="card-title">Student record</div>
        <table class="facts">
            @foreach (array_chunk($facts, 3) as $row)
                <tr>
                    @foreach ($row as [$label, $value])
                        <td style="width: 33%"><div class="label">{{ $label }}</div><div class="value">{{ $value ?: '—' }}</div></td>
                    @endforeach
                </tr>
            @endforeach
            <tr><td colspan="3"><div class="label">Address</div><div class="value" style="font-weight: normal">{{ $student->address ?: '—' }}</div></td></tr>
        </table>
    </div>

    <div class="card">
        <div class="card-title">Parents / guardians<span class="count">{{ $student->guardians->count() }}</span></div>
        <table class="grid">
            <thead><tr><th>Name</th><th>Relationship</th><th>Contact number</th><th>Email</th><th>Address</th><th>Emergency</th></tr></thead>
            <tbody>
                @forelse ($student->guardians as $g)
                    <tr><td class="code">{{ $g->full_name }}</td><td>{{ $g->relationship }}</td><td>{{ $g->contact_number }}</td><td>{{ $g->email ?: '—' }}</td><td>{{ $g->address ?: '—' }}</td><td>{{ $g->is_emergency_contact ? 'Yes' : 'No' }}</td></tr>
                @empty
                    <tr><td colspan="6" class="empty">None recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card">
        <div class="card-title">Admission requirements<span class="count">{{ $requirements->count() }}</span></div>
        <table class="grid">
            <thead><tr><th>Requirement</th><th>Status</th><th>Submitted</th><th>Verified</th><th>Scan on file</th></tr></thead>
            <tbody>
                @forelse ($requirements as $r)
                    <tr><td class="code">{{ $r->requirement?->name }}</td><td>{{ ucfirst($r->status) }}</td><td>{{ $r->submitted_at?->format('M j, Y') ?? '—' }}</td><td>{{ $r->verified_at?->format('M j, Y') ?? '—' }}</td><td>{{ $r->file_path ? 'Yes' : 'No' }}</td></tr>
                @empty
                    <tr><td colspan="5" class="empty">None recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card">
        <div class="card-title">Enrollment<span class="count">{{ $enrollments->count() }}</span></div>
        <table class="grid">
            <thead><tr><th>Term</th><th>Class</th><th>Status</th><th>Requested</th><th>Reason</th></tr></thead>
            <tbody>
                @forelse ($enrollments as $e)
                    <tr>
                        <td>{{ $e->classOffering?->term?->name }} · {{ $e->classOffering?->term?->academicYear?->name }}</td>
                        <td><span class="code">{{ $e->classOffering?->subject?->code }}</span> <span class="muted">· {{ $e->classOffering?->class_code }}</span></td>
                        <td>{{ ucfirst($e->status) }}</td>
                        <td>{{ $e->requested_at?->format('M j, Y') ?? '—' }}</td>
                        <td>{{ $e->status_reason ?: '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="empty">None recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card">
        <div class="card-title">Attendance<span class="count">{{ $attendance->count() }} {{ \Illuminate\Support\Str::plural('record', $attendance->count()) }}</span></div>
        <table class="grid">
            <thead><tr><th>Date</th><th>Class</th><th>Status</th><th>Remarks</th></tr></thead>
            <tbody>
                @forelse ($attendance as $a)
                    <tr><td>{{ $a->session->session_date->format('M j, Y') }}</td><td class="code">{{ $a->session->classOffering?->subject?->code }}</td><td>{{ ucfirst($a->status) }}</td><td>{{ $a->remarks ?: '—' }}</td></tr>
                @empty
                    <tr><td colspan="4" class="empty">None recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card">
        <div class="card-title">Excuse letters<span class="count">{{ $excuses->count() }}</span></div>
        <table class="grid">
            <thead><tr><th>Date</th><th>Class</th><th>Reason</th><th>Decision</th><th>Teacher's note</th></tr></thead>
            <tbody>
                @forelse ($excuses as $x)
                    <tr><td>{{ $x->date->format('M j, Y') }}</td><td class="code">{{ $x->classOffering?->subject?->code }}</td><td>{{ $x->reason }}</td><td>{{ ucfirst($x->status) }}</td><td>{{ $x->decision_note ?: '—' }}</td></tr>
                @empty
                    <tr><td colspan="5" class="empty">None sent.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="card">
        <div class="card-title">Changes to this record<span class="count">{{ $history->count() }}</span></div>
        <table class="grid">
            <thead><tr><th style="width: 22%">When</th><th style="width: 22%">By</th><th>What</th></tr></thead>
            <tbody>
                @forelse ($history as $log)
                    <tr><td>{{ $log->created_at->format('M j, Y g:i A') }}</td><td>{{ $log->user?->name ?? 'System' }}</td><td>{{ $log->description }}</td></tr>
                @empty
                    <tr><td colspan="3" class="empty">None recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="note">
        Every record about this student in the SIES Campus Portal. To have any of it corrected, contact the registrar's
        office{{ \App\Support\PrivacyContact::line() ? ' or the Data Protection Officer: ' . \App\Support\PrivacyContact::line() : '' }}.<br>
        Prepared {{ $generatedAt->format('F j, Y g:i A') }} by {{ $generatedBy }}.
    </div>

    @include('pdf._print')
</body>
</html>
