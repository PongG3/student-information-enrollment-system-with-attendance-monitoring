{{-- A staff member's profile, opened from their name in User Management. Read-only: the account is changed with
     Edit; department, office, contact number and photo are kept by the staff member on their own My Profile. --}}
@php
    $groups = [
        ['Account', [
            ['Email (sign-in)', $user->email, true],
            ['Role', $roleLabel, false],
            ...($user->admin_number ? [['Admin ID', $user->admin_number, false]] : []),
            ['Status', $user->is_active ? 'Active, can sign in' : 'Inactive, cannot sign in', false],
            ['Member since', $user->created_at?->format('M j, Y') ?? '—', false],
            ['Last sign-in', $lastSignIn ? $lastSignIn->created_at->format('M j, Y g:i A') . ' · ' . $lastSignIn->created_at->diffForHumans() : 'Has not signed in yet', true],
            ...($user->must_change_password ? [['Password', 'Must choose a new password at next sign-in', true]] : []),
        ]],
        ['Work details', [
            ['Department / specialization', $user->department ?: 'Not set', true],
            ['Office', $user->office ?: 'Not set', false],
            ['Contact number', $user->contact_number ?: 'Not set', false],
        ]],
    ];
@endphp
<x-app-layout :title="$user->name" subtitle="Staff profile" :back="route('users.index')" back-label="Back to User Management">
    <x-slot:actions>
        <a href="{{ route('users.edit', $user) }}" data-dialog class="btn btn-outline-secondary"><x-icon name="pencil" :size="16" /> Edit account</a>
    </x-slot:actions>

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card-sies p-4 h-100">
                <div class="profile-head">
                    <div class="profile-photo-wrap">
                        @if ($user->photoUrl())
                            <img src="{{ $user->photoUrl() }}" alt="Photo of {{ $user->name }}" class="profile-avatar profile-photo">
                        @else
                            <div class="profile-avatar" aria-hidden="true">{{ $user->initials() }}</div>
                        @endif
                    </div>
                    <div class="min-w-0">
                        <h2 class="h5 fw-bold mb-1">{{ $user->name }}@if ($user->is(auth()->user())) <span class="text-secondary small fw-normal">(you)</span>@endif</h2>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <x-status-badge value="current" :label="$roleLabel" />
                            <x-status-badge :value="$user->is_active ? 'active' : 'inactive'" />
                        </div>
                        @if ($user->department)<div class="small text-secondary mt-1">{{ $user->department }}</div>@endif
                    </div>
                </div>

                @foreach ($groups as [$heading, $fields])
                    <section class="profile-group" aria-label="{{ $heading }}">
                        <h3 class="profile-group-title">{{ $heading }}</h3>
                        <dl class="profile-details">
                            @foreach ($fields as [$label, $value, $wide])
                                <div @class(['is-wide' => $wide])>
                                    <dt>{{ $label }}</dt>
                                    <dd @class(['text-secondary' => $value === 'Not set'])>{{ $value }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </section>
                @endforeach
                <p class="small text-secondary mt-3 mb-0">Work details and the photo are kept by {{ $user->is(auth()->user()) ? 'you on My Profile' : 'the staff member on their own profile' }}.</p>
            </div>
        </div>

        <div class="col-lg-7">
            @if ($teaching !== null)
                <div class="card-sies mb-4">
                    <div class="card-header-sies">
                        <h2 class="h6 fw-bold mb-0">Teaching this term</h2>
                        <span class="small text-secondary">{{ $term->name }} · {{ $term->academicYear->name }}</span>
                    </div>
                    <div class="row g-0 text-center border-bottom">
                        @foreach ([['Classes', $teaching['classes']->count()], ['Students', $teaching['students']], ['Hours a week', \App\Support\Num::number($teaching['hours'])]] as [$label, $value])
                            <div class="col-4 py-3">
                                <div class="fs-4 fw-bold text-navy">{{ $value }}</div>
                                <div class="small text-secondary">{{ $label }}</div>
                            </div>
                        @endforeach
                    </div>
                    @if ($teaching['classes']->isEmpty())
                        <x-empty-state icon="classes" message="No classes assigned this term." />
                    @else
                        <ul class="list-group list-group-flush">
                            @foreach ($teaching['classes'] as $class)
                                <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                                    <div class="min-w-0">
                                        <a href="{{ route('classes.show', $class) }}" class="fw-semibold text-decoration-none">{{ $class->subject->code }}</a>
                                        <span class="small text-secondary">· {{ $class->subject->title }} · {{ $class->block_label }}</span>
                                        <div class="small text-secondary">{{ $class->scheduleSummary() }}</div>
                                    </div>
                                    <span class="small text-nowrap">{{ $class->enrolled_count }} {{ \Illuminate\Support\Str::plural('student', $class->enrolled_count) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif

            <div class="card-sies">
                <div class="card-header-sies">
                    <h2 class="h6 fw-bold mb-0">Recent activity</h2>
                    <a href="{{ route('audit-logs.index', ['user' => $user->id]) }}" class="small fw-semibold text-decoration-none">Full activity log →</a>
                </div>
                @if ($activity->isEmpty())
                    <x-empty-state message="Nothing recorded yet." />
                @else
                    <ul class="activity-list">
                        @foreach ($activity as $log)
                            <li>
                                <div class="activity-text">{{ $log->description }}</div>
                                <div class="activity-meta"><time datetime="{{ $log->created_at->toIso8601String() }}" title="{{ $log->created_at->format('M j, Y g:i A') }}">{{ $log->created_at->diffForHumans() }}</time></div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
