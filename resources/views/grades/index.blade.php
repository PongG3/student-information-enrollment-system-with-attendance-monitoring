<x-app-layout :title="$isTeacher ? 'Grades' : 'Grade Approval'">
    <div class="card-sies">
        <div class="card-header-sies">
            <form method="GET" action="{{ route('grades.index') }}" class="filter-bar" role="search" aria-label="Filter grade sheets" data-live-filter>
                <input type="search" name="search" value="{{ $search }}" class="form-control" placeholder="Search class, subject{{ $isTeacher ? '' : ', teacher' }} or section" aria-label="Search grade sheets" maxlength="100">
                <select name="term" class="form-select" aria-label="Term">
                    @foreach ($terms as $term)
                        <option value="{{ $term->id }}" @selected((string) $termId === (string) $term->id)>
                            {{ $term->name }} · {{ $term->academicYear->name }}{{ $term->is_current ? ' (current)' : '' }}
                        </option>
                    @endforeach
                </select>
                <select name="status" class="form-select" aria-label="Status">
                    <option value="" @selected($status === '')>Every status</option>
                    @foreach (\App\Models\GradeSheet::LABELS as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}{{ $value === 'draft' ? ' / not started' : '' }} ({{ $counts[$value] ?? 0 }})</option>
                    @endforeach
                    <option value="late" @selected($status === 'late')>Late ({{ $counts['late'] ?? 0 }})</option>
                </select>
                <noscript><button class="btn btn-outline-secondary btn-sm-sies">Show</button></noscript>
            </form>
            @if ($dueOn)
                <span class="small {{ $dueOn->lt(today()) ? 'text-danger fw-semibold' : 'text-secondary' }}">Grades due {{ $dueOn->format('M j, Y') }}</span>
            @endif
        </div>

        <div class="live-results" data-live-region="results">
        @if ($classes->isEmpty())
            <x-empty-state icon="file" :message="$search !== '' ? 'No grade sheets match “' . $search . '”.' : ($status === 'submitted' ? 'No grade sheets are waiting for approval.' : 'No classes with enrolled students for this selection.')" />
        @else
            <div class="table-responsive" data-fit-viewport>
                <table class="table table-sies table-hover align-middle">
                    <thead><tr>
                        <th scope="col">Class</th><th scope="col">Subject</th>@unless ($isTeacher)<th scope="col">Teacher</th>@endunless
                        <th scope="col">Students</th><th scope="col">Grades</th><th scope="col" class="text-end">Actions</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($classes as $class)
                            @php($sheet = $class->gradeSheet)
                            @php($state = $sheet?->status ?? 'draft')
                            <tr>
                                <td class="fw-semibold">{{ $class->class_code }}<div class="text-secondary small fw-normal">{{ $class->block_label }}</div></td>
                                <td>{{ $class->subject->code }}<div class="text-secondary small">{{ $class->subject->title }}</div></td>
                                @unless ($isTeacher)<td>{{ $class->teacher?->name ?? 'TBA' }}</td>@endunless
                                <td>{{ $class->enrolled_count }}</td>
                                <td>
                                    <x-status-badge :value="\App\Models\GradeSheet::BADGES[$state]"
                                        :label="$sheet ? $sheet->label() : 'Not started'" />
                                    @if (\App\Services\GradeDeadline::isLate($class))<x-status-badge value="rejected" label="Late" class="ms-1" />@endif
                                    @if ($sheet?->submitted_at && $state === 'submitted')<div class="small text-secondary">{{ $sheet->submitted_at->format('M j, Y') }}</div>@endif
                                    @if ($state === 'approved' && $sheet->reviewer)<div class="small text-secondary">by {{ $sheet->reviewer->name }}</div>@endif
                                    @if ($state === 'returned' && $sheet->return_note)<div class="small text-secondary">“{{ \Illuminate\Support\Str::limit($sheet->return_note, 60) }}”</div>@endif
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('grades.show', $class) }}" class="btn {{ ($isTeacher && in_array($state, ['draft', 'returned'], true)) || (! $isTeacher && $state === 'submitted') ? 'btn-navy' : 'btn-outline-secondary' }} btn-sm-sies">
                                        @if ($isTeacher && in_array($state, ['draft', 'returned'], true)) Enter grades
                                        @elseif (! $isTeacher && $state === 'submitted') Review
                                        @else View @endif
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        </div>
    </div>
</x-app-layout>
