<x-app-layout title="Programs" subtitle="Degree programs offered by the school.">
    <x-slot:actions>
        <button type="button" class="btn btn-navy" data-bs-toggle="modal" data-bs-target="#programModal"><x-icon name="plus" :size="16" /> Add program</button>
    </x-slot:actions>

    <div class="card-sies">
        <div class="card-header-sies">
            {{-- Live: results update as you type (after a short pause) and when any filter changes. --}}
            <form method="GET" action="{{ route('programs.index') }}" class="filter-bar" role="search" aria-label="Search programs" data-live-filter>
                <input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search code or name">
                <noscript><button class="btn btn-outline-secondary btn-sm-sies">Search</button></noscript>
                <span data-live-region="clear">@if (request('search')) <a href="{{ route('programs.index') }}" class="btn btn-link btn-sm p-0 small" data-live-clear>Clear</a> @endif</span>
            </form>
        </div>

        <span class="visually-hidden" data-live-region="status" aria-live="polite">{{ number_format($programs->total()) }} {{ \Illuminate\Support\Str::plural('program', $programs->total()) }} found</span>
        <div class="live-results" data-live-region="results">
        @if ($programs->isEmpty())
            @if (request('search'))
                <x-empty-state message="Nothing matches your search." />
            @else
                <x-empty-state icon="layers" message="No programs yet.">
                    <button type="button" class="btn btn-navy btn-sm-sies" data-bs-toggle="modal" data-bs-target="#programModal"><x-icon name="plus" :size="14" /> Add program</button>
                </x-empty-state>
            @endif
        @else
            <div class="table-responsive" data-fit-viewport>
                <table class="table table-sies table-hover">
                    <thead><tr><th scope="col">Code</th><th scope="col">Name</th><th scope="col">Students</th><th scope="col">Status</th><th scope="col" class="text-end">Actions</th></tr></thead>
                    <tbody>
                        @foreach ($programs as $program)
                            <tr>
                                <td class="fw-semibold">{{ $program->code }}</td>
                                <td>{{ $program->name }}</td>
                                <td>{{ $program->students_count }}</td>
                                <td><x-status-badge :value="$program->is_active ? 'active' : 'inactive'" /></td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-outline-secondary btn-sm-sies"
                                        data-bs-toggle="modal" data-bs-target="#programModal"
                                        data-id="{{ $program->id }}"
                                        data-action="{{ route('programs.update', $program) }}"
                                        data-values="{{ json_encode(['code' => $program->code, 'name' => $program->name, 'is_active' => $program->is_active]) }}">Edit</button>
                                    @if ($program->all_students_count || $program->class_offerings_count)
                                        {{-- In use: kept for the students' records. The wrapper says why on hover, since a disabled button shows no hover text. --}}
                                        <span class="d-inline-block" tabindex="0"
                                            title="Has students or classes, so it can't be deleted. Set it to Inactive in Edit instead.">
                                            <button type="button" class="btn btn-outline-danger btn-sm-sies" disabled aria-label="Delete {{ $program->code }} (not possible: in use)">Delete</button>
                                        </span>
                                    @else
                                        <button type="button" class="btn btn-outline-danger btn-sm-sies"
                                            data-bs-toggle="modal" data-bs-target="#confirmModal"
                                            data-confirm-title="Delete {{ $program->code }}?"
                                            data-confirm-message="{{ $program->name }} will be deleted for good, with its curriculum and fees. This cannot be undone."
                                            data-confirm-action="{{ route('programs.destroy', $program) }}"
                                            data-confirm-method="DELETE" data-confirm-variant="danger" data-confirm-button="Delete">Delete</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-table-footer :items="$programs" noun="program" />
        @endif
        </div>
    </div>

    <x-form-modal id="programModal" add-title="Add program" edit-title="Edit program"
        :store-url="route('programs.store')" :update-url="route('programs.update', '__ID__')">
        <x-field name="code" label="Program code" required maxlength="20" placeholder="e.g. BSCS" />
        <x-field name="name" label="Program name" required maxlength="150" placeholder="e.g. BS Computer Science" />
        <x-check name="is_active" label="Active" :checked="true" help="Inactive programs cannot be chosen for new students." />
    </x-form-modal>
</x-app-layout>
