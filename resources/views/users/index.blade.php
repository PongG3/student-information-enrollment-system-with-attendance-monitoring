<x-app-layout title="User Management" subtitle="Create staff accounts, assign roles, and control who can sign in.">
    <x-slot:actions>
        <a href="{{ route('users.create') }}" data-dialog class="btn btn-navy"><x-icon name="plus" :size="16" /> Add user</a>
    </x-slot:actions>

    {{-- Temporary passwords: kept (encrypted) until the user signs in and chooses their own, then removed. --}}
    @if ($temporary->isNotEmpty())
        <div class="card-sies mb-4 temp-passwords" id="temporaryPasswords">
            <div class="card-header-sies">
                <div>
                    <h2 class="h6 fw-bold mb-0">Temporary passwords <span class="count">{{ $temporary->count() }}</span></h2>
                    <div class="small text-secondary">Give these in person. Each one disappears from here once the user signs in and chooses their own password.</div>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-sies align-middle mb-0 table-stack">
                    <thead><tr><th scope="col">Name</th><th scope="col">Email</th><th scope="col">Temporary password</th><th scope="col">Given</th></tr></thead>
                    <tbody>
                        @foreach ($temporary as $tempUser)
                            @php($fresh = (int) session('temp_shown') === $tempUser->id)
                            <tr @class(['table-warning' => $fresh])>
                                <td class="fw-semibold">{{ $tempUser->name }}<div class="small text-secondary fw-normal">{{ $roleLabels[$tempUser->role] ?? ucfirst($tempUser->role) }}</div></td>
                                <td data-label="Email">{{ $tempUser->email }}</td>
                                <td data-label="Temporary password">
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <code class="temp-password-value" id="temp{{ $tempUser->id }}" data-temp-value="{{ $tempUser->temp_password }}" @if ($fresh) data-temp-open @endif>••••••••••••</code>
                                        <button type="button" class="btn btn-outline-secondary btn-sm-sies" data-temp-toggle="#temp{{ $tempUser->id }}" aria-label="Show the temporary password of {{ $tempUser->name }}">Show</button>
                                        <button type="button" class="btn btn-outline-secondary btn-sm-sies" data-temp-copy="#temp{{ $tempUser->id }}" aria-label="Copy the temporary password of {{ $tempUser->name }}">Copy</button>
                                    </div>
                                </td>
                                <td data-label="Given" class="small text-secondary text-nowrap" title="{{ $tempUser->temp_password_at?->format('M j, Y g:i A') }}">{{ $tempUser->temp_password_at?->diffForHumans() ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
        @push('scripts')
            <script>
                document.addEventListener('click', (event) => {
                    const toggle = event.target.closest('[data-temp-toggle]');
                    if (toggle) {
                        const code = document.querySelector(toggle.dataset.tempToggle);
                        const showing = code.textContent === code.dataset.tempValue;
                        code.textContent = showing ? '••••••••••••' : code.dataset.tempValue;
                        toggle.textContent = showing ? 'Show' : 'Hide';
                    }
                    const copy = event.target.closest('[data-temp-copy]');
                    if (copy) {
                        navigator.clipboard?.writeText(document.querySelector(copy.dataset.tempCopy).dataset.tempValue).then(() => {
                            copy.textContent = 'Copied';
                            setTimeout(() => { copy.textContent = 'Copy'; }, 1500);
                        });
                    }
                });
                // The password just given out is shown right away.
                document.querySelectorAll('[data-temp-open]').forEach((code) => document.querySelector('[data-temp-toggle="#' + code.id + '"]')?.click());
            </script>
        @endpush
    @endif

    <div class="card-sies">
        <div class="card-header-sies">
            {{-- Live: results update as you type (after a short pause) and when any filter changes. --}}
            <form method="GET" action="{{ route('users.index') }}" class="filter-bar" role="search" aria-label="Filter users" data-live-filter>
                <input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search name, email or Admin ID">
                <select name="role" class="form-select">
                    <option value="">All roles</option>
                    @foreach ($roleLabels as $value => $label)
                        <option value="{{ $value }}" @selected(request('role') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                {{-- Program: student accounts of that program (staff accounts have no program). --}}
                <select name="program" class="form-select" aria-label="Program">
                    <option value="">All programs</option>
                    @foreach ($programs as $program)
                        <option value="{{ $program->id }}" @selected((string) request('program') === (string) $program->id)>{{ $program->code }} · {{ $program->name }}</option>
                    @endforeach
                </select>
                <select name="status" class="form-select">
                    <option value="">All statuses</option>
                    <option value="active" @selected(request('status') === 'active')>Active</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
                </select>
                <noscript><button class="btn btn-outline-secondary btn-sm-sies">Filter</button></noscript>
                <span data-live-region="clear">@if (request()->hasAny(['search', 'role', 'program', 'status'])) <a href="{{ route('users.index') }}" class="btn btn-link btn-sm p-0 small" data-live-clear>Clear</a> @endif</span>
            </form>
        </div>

        <span class="visually-hidden" data-live-region="status" aria-live="polite">{{ number_format($users->total()) }} {{ \Illuminate\Support\Str::plural('user', $users->total()) }} found</span>
        <div class="live-results" data-live-region="results">
        @if ($users->isEmpty())
            <x-empty-state icon="user" message="No users match your filters." />
        @else
            {{-- Batch: tick accounts, then deactivate or activate them together (asks first). --}}
            <form id="usersBulk" method="POST" action="{{ route('users.bulk-status') }}" class="bulk-bar" data-select-rows
                  data-confirm-deactivate="They will be signed out at once and will not be able to sign in until activated again."
                  data-confirm-activate="They will be able to sign in again.">
                @csrf
                <span class="small text-secondary" data-select-count data-idle="Tick accounts to deactivate or activate several at once.">Tick accounts to deactivate or activate several at once.</span>
                <span class="d-flex gap-2 ms-auto">
                    <button type="submit" name="bulk_action" value="activate" class="btn btn-outline-success btn-sm-sies" data-select-button="Activate" disabled>Activate selected</button>
                    <button type="submit" name="bulk_action" value="deactivate" class="btn btn-outline-danger btn-sm-sies" data-select-button="Deactivate" disabled>Deactivate selected</button>
                </span>
            </form>
            <div class="table-responsive" data-fit-viewport>
                <table class="table table-sies table-hover">
                    <thead>
                        <tr>
                            <th scope="col" class="select-col"><input type="checkbox" class="form-check-input" data-select-all aria-label="Select every account on this page"></th>
                            <th scope="col">Name</th><th scope="col">Email</th><th scope="col">Role</th><th scope="col">Status</th><th scope="col" class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($users as $user)
                            <tr>
                                <td class="select-col">
                                    @unless ($user->is(auth()->user()))
                                        <input type="checkbox" class="form-check-input" name="users[]" value="{{ $user->id }}" form="usersBulk" data-select-item
                                               data-active="{{ $user->is_active ? 1 : 0 }}" aria-label="Select {{ $user->name }}">
                                    @endunless
                                </td>
                                <td class="fw-semibold">
                                    @php($record = $studentOf->get($user->id))
                                    <a href="{{ $record ? route('students.show', $record->id) : route('users.show', $user) }}" class="text-navy user-name-link">{{ $user->name }}</a>
                                    @if ($user->is(auth()->user())) <span class="text-secondary small">(you)</span> @endif
                                    @if ($user->admin_number)<div class="small text-secondary fw-normal font-monospace">{{ $user->admin_number }}</div>@endif
                                </td>
                                <td>{{ $user->email }}</td>
                                <td>
                                    {{ $roleLabels[$user->role] ?? ucfirst($user->role) }}
                                    @if ($record = $studentOf->get($user->id))
                                        <div class="small text-secondary">{{ $record->program?->code }} {{ $record->year_level }}</div>
                                    @endif
                                </td>
                                <td><x-status-badge :value="$user->is_active ? 'active' : 'inactive'" /></td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('users.edit', $user) }}" data-dialog class="btn btn-outline-secondary btn-sm-sies">Edit</a>
                                    @unless ($user->is(auth()->user()))
                                        <button type="button" class="btn btn-outline-secondary btn-sm-sies"
                                            data-bs-toggle="modal" data-bs-target="#confirmModal"
                                            data-confirm-title="Reset password?"
                                            data-confirm-message="{{ $user->name }} will be signed out and given a new temporary password."
                                            data-confirm-action="{{ route('users.reset-password', $user) }}"
                                            data-confirm-method="POST" data-confirm-button="Reset password">Reset password</button>
                                        <button type="button" class="btn btn-outline-{{ $user->is_active ? 'danger' : 'success' }} btn-sm-sies"
                                            data-bs-toggle="modal" data-bs-target="#confirmModal"
                                            data-confirm-title="{{ $user->is_active ? 'Deactivate account?' : 'Activate account?' }}"
                                            data-confirm-message="{{ $user->is_active ? $user->name . ' will be signed out and will not be able to sign in.' : $user->name . ' will be able to sign in again.' }}"
                                            data-confirm-action="{{ route('users.status', $user) }}"
                                            data-confirm-method="PATCH"
                                            data-confirm-variant="{{ $user->is_active ? 'danger' : 'primary' }}"
                                            data-confirm-button="{{ $user->is_active ? 'Deactivate' : 'Activate' }}">{{ $user->is_active ? 'Deactivate' : 'Activate' }}</button>
                                    @endunless
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-table-footer :items="$users" noun="user" />
        @endif
        </div>
    </div>
</x-app-layout>
