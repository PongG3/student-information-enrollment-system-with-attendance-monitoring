@php
    $num = fn ($v) => \App\Support\Num::number($v);
@endphp
<x-app-layout :title="'Curriculum · ' . $program->code" :subtitle="$program->name . ' · ' . $count . ' ' . \Illuminate\Support\Str::plural('subject', $count) . ' · ' . $num($summary['total']) . ' units in all'"
    :back="route('subjects.index')" back-label="Back to subjects">
    <x-slot:actions>
        {{-- Another program's curriculum. --}}
        <div class="dropdown">
            <button type="button" class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">{{ $program->code }}</button>
            <ul class="dropdown-menu dropdown-menu-end">
                @foreach ($programs as $other)
                    <li><a class="dropdown-item {{ $other->id === $program->id ? 'active' : '' }}" href="{{ route('curriculum.show', $other) }}">{{ $other->code }} · {{ $other->name }}</a></li>
                @endforeach
            </ul>
        </div>
        @if ($years->isNotEmpty())
            <a href="{{ route('curriculum.print', $program) }}" target="_blank" class="btn btn-outline-secondary"><x-icon name="file" :size="16" /> Print</a>
            <a href="{{ route('curriculum.pdf', $program) }}" data-download class="btn btn-outline-secondary"><x-icon name="download" :size="16" /> Curriculum (PDF)</a>
        @endif
        @if ($canEdit)
            <button type="button" class="btn btn-navy" data-bs-toggle="modal" data-bs-target="#placeModal"><x-icon name="plus" :size="16" /> Add subject</button>
        @endif
    </x-slot:actions>

    <div class="print-only curriculum-print-head">
        @if (\App\Support\SchoolBranding::hasRealName())
            <div class="school">{{ \App\Support\SchoolBranding::name() }}</div>
        @endif
        <div class="fw-bold">{{ $program->name }} ({{ $program->code }})</div>
        <div class="small">Curriculum</div>
    </div>

    @if ($years->isEmpty())
        <div class="card-sies">
            <x-empty-state icon="book" :message="'The ' . $program->code . ' curriculum has no subjects yet.'">
                @if ($canEdit)
                    <button type="button" class="btn btn-navy btn-sm-sies" data-bs-toggle="modal" data-bs-target="#placeModal"><x-icon name="plus" :size="14" /> Add subject</button>
                @endif
            </x-empty-state>
        </div>
    @endif

    {{-- One year at a time: small buttons for each year (and All). Printing always shows every year. --}}
    @if ($years->isNotEmpty())
        <div class="year-tabs no-print" role="tablist" aria-label="Year level" data-year-tabs>
            @foreach ($years->keys() as $year)
                <button type="button" class="year-tab" role="tab" data-year-tab="{{ $year }}" aria-selected="false">
                    {{ $year ? \App\Models\Subject::ordinal($year) . ' Year' : 'Not placed' }}
                </button>
            @endforeach
            <button type="button" class="year-tab" role="tab" data-year-tab="all" aria-selected="false">All years</button>
            @if ($summary['groups'] !== [])
                <button type="button" class="year-tab year-tab-summary" data-bs-toggle="modal" data-bs-target="#summaryModal">Summary</button>
            @endif
        </div>
        @push('scripts')
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    // The chosen year is kept in the address (#year-2) and for this program while you work, so it
                    // stays after Edit or Remove reloads the page.
                    const key = 'curriculum-year-{{ $program->id }}';
                    const tabs = [...document.querySelectorAll('[data-year-tab]')];
                    const show = (year) => {
                        if (!tabs.some((t) => t.dataset.yearTab === year)) year = tabs[0].dataset.yearTab;
                        tabs.forEach((t) => {
                            const on = t.dataset.yearTab === year;
                            t.classList.toggle('active', on);
                            t.setAttribute('aria-selected', on ? 'true' : 'false');
                        });
                        document.querySelectorAll('[data-curriculum-year]').forEach((block) => {
                            block.classList.toggle('is-hidden-year', year !== 'all' && block.dataset.curriculumYear !== year);
                        });
                        try { sessionStorage.setItem(key, year); } catch (e) {}
                        history.replaceState(null, '', '#year-' + year);
                    };
                    tabs.forEach((t) => t.addEventListener('click', () => show(t.dataset.yearTab)));
                    let start = (location.hash.match(/^#year-(\w+)$/) || [])[1];
                    try { start ??= sessionStorage.getItem(key); } catch (e) {}
                    show(start ?? tabs[0].dataset.yearTab);
                });
            </script>
        @endpush
    @endif

    @foreach ($years as $year => $semesters)
        <section class="curriculum-year-block" data-curriculum-year="{{ $year }}">
        <h2 class="curriculum-year">{{ $year ? \App\Models\Subject::yearHeading($year) : 'Not placed in a year yet' }}</h2>
        {{-- One semester per row: side by side, the tables were too narrow and hid Edit and Remove behind a scrollbar. --}}
        <div class="row g-3 curriculum-semesters">
        @foreach ($semesters as $semester => $subjects)
            @php
                $sum = \App\Http\Controllers\CurriculumController::totals($subjects);
            @endphp
            <div class="col-12">
            <div class="card-sies mb-0 curriculum-block">
                <div class="card-header-sies">
                    <h3 class="h6 fw-bold fst-italic mb-0">{{ $semester ? \App\Models\Subject::SEMESTERS[$semester] : 'No semester yet' }}</h3>
                    <span class="small text-secondary">{{ $subjects->count() }} {{ \Illuminate\Support\Str::plural('subject', $subjects->count()) }} · {{ $num($sum['units']) }} units</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sies curriculum-table mb-0">
                        <thead>
                            <tr>
                                <th scope="col" rowspan="2">Course code</th>
                                <th scope="col" rowspan="2" class="curriculum-title">Course title</th>
                                <th scope="colgroup" colspan="2" class="text-center">Credit unit</th>
                                <th scope="colgroup" colspan="2" class="text-center">Contact hrs</th>
                                <th scope="col" rowspan="2">Prerequisite</th>
                                <th scope="col" rowspan="2" class="print-only-cell">Sem / Yr taken</th>
                                @if ($canEdit)<th scope="col" rowspan="2" class="text-end no-print">Actions</th>@endif
                            </tr>
                            <tr><th class="text-center">Lec</th><th class="text-center">Lab</th><th class="text-center">Lec</th><th class="text-center">Lab</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($subjects as $subject)
                                @php
                                    $v = $subject->entry;
                                    $standing = $v['standing_year'] ? \App\Models\Subject::ordinal((int) $v['standing_year']) . ' year standing' : null;
                                    $needs = $subject->entryPrerequisites->push($standing)->filter()->map(fn ($p) => '<span class="prereq">' . e($p) . '</span>')->implode(', ');
                                    $wrap = fn ($x) => $subject->is_credit ? $x : '(' . $x . ')';
                                @endphp
                                <tr>
                                    <td class="fw-semibold text-nowrap">{{ $subject->code }}</td>
                                    <td class="curriculum-title">
                                        {{ $subject->title }}
                                        @unless ($subject->is_credit)<span class="small text-secondary">(non-credit)</span>@endunless
                                    </td>
                                    <td class="text-center">{{ $wrap($num($v['lec_units'])) }}</td>
                                    <td class="text-center">{{ $v['lab_units'] ? $num($v['lab_units']) : '' }}</td>
                                    <td class="text-center">{{ $v['lec_hours'] ? $wrap($v['lec_hours']) : '' }}</td>
                                    <td class="text-center">{{ $v['lab_hours'] ?: '' }}</td>
                                    <td class="small">{!! $needs ?: 'None' !!}</td>
                                    {{-- The sheet's "Sem/Yr taken" column: on paper only (the page already groups by semester). --}}
                                    <td class="small text-nowrap print-only-cell">
                                        @if ($semester === 3)
                                            Mid-year / {{ \App\Models\Subject::ordinal($year) }} year
                                        @elseif ($semester && $year)
                                            {{ \App\Models\Subject::ordinal($semester) }} sem / {{ \App\Models\Subject::ordinal($year) }} year
                                        @else
                                            —
                                        @endif
                                    </td>
                                    @if ($canEdit)
                                        <td class="text-end text-nowrap no-print">
                                            <button type="button" class="btn btn-outline-secondary btn-xs-sies" data-bs-toggle="modal" data-bs-target="#entryModal"
                                                data-action="{{ route('curriculum.update', [$program, $subject]) }}"
                                                data-label="{{ $subject->code }} · {{ $subject->title }}"
                                                data-entry="{{ json_encode([
                                                    'year_level' => $subject->pivot->year_level ?? 1, 'semester' => $subject->pivot->semester ?? 1, 'course_group' => $v['group'],
                                                    'lec_units' => $v['lec_units'], 'lab_units' => $v['lab_units'], 'lec_hours' => $v['lec_hours'], 'lab_hours' => $v['lab_hours'],
                                                    'standing_year' => $v['standing_year'], 'prerequisite_ids' => $subject->entryPrerequisiteIds->values(),
                                                ]) }}">Edit</button>
                                            <button type="button" class="btn btn-outline-danger btn-xs-sies" data-bs-toggle="modal" data-bs-target="#confirmModal"
                                                data-confirm-title="Take {{ $subject->code }} out of the {{ $program->code }} curriculum?"
                                                data-confirm-message="{{ $subject->isMajor() ? $program->code . ' students will no longer be able to take it.' : 'It stays open to every program; it is only taken off this curriculum.' }}"
                                                data-confirm-action="{{ route('curriculum.destroy', [$program, $subject]) }}" data-confirm-method="DELETE"
                                                data-confirm-variant="danger" data-confirm-button="Take out">Remove</button>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                            <tr class="curriculum-total">
                                <td class="fst-italic fw-bold">Total</td>
                                <td><span class="fw-bold">{{ $num($sum['units']) }} units</span> <span class="small text-secondary">(lec + lab)</span></td>
                                <td class="text-center fw-bold">{{ $num($sum['lec_units']) }}</td>
                                <td class="text-center fw-bold">{{ $num($sum['lab_units']) }}</td>
                                <td class="text-center fw-bold">{{ $sum['lec_hours'] }}</td>
                                <td class="text-center fw-bold">{{ $sum['lab_hours'] }}</td>
                                <td class="small text-secondary">{{ $sum['non_credit'] ? '+ (' . $num($sum['non_credit']) . ') non-credit' : '' }}</td><td class="print-only-cell"></td>@if ($canEdit)<td class="no-print"></td>@endif
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
            </div>
        @endforeach
        </div>
        </section>
    @endforeach

    {{-- Summary: on screen it opens from the Summary button; on paper it follows the last year. --}}
    @if ($summary['groups'] !== [])
        <div class="card-sies curriculum-summary mb-4 print-only">
            <div class="card-header-sies"><h2 class="h6 fw-bold mb-0">Summary</h2></div>
            @include('curriculum._summary')
        </div>
        <x-modal id="summaryModal" :title="'Summary · ' . $program->code">
            <div class="modal-body p-0">
                @include('curriculum._summary')
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-navy px-4" data-bs-dismiss="modal">Close</button>
            </div>
        </x-modal>
    @endif

    @if ($canEdit)
        {{-- Add a subject to the curriculum. --}}
        <x-modal id="placeModal" title="Add subject">
            <form method="POST" action="{{ route('curriculum.store', $program) }}" novalidate>
                @csrf
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="place_subject" class="form-label fw-semibold small">Subject <span class="text-danger">*</span></label>
                        <select id="place_subject" name="subject_id" @class(['form-select', 'is-invalid' => $errors->has('subject_id')])>
                            <option value="">Choose a subject…</option>
                            @foreach ($available as $option)
                                <option value="{{ $option->id }}" @selected((string) old('subject_id') === (string) $option->id)>{{ $option->code }} · {{ $option->title }}{{ $option->category === 'minor' ? ' (minor)' : '' }}</option>
                            @endforeach
                        </select>
                        @error('subject_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        <div class="form-text">A subject that is not listed yet is added first in Subject Management.</div>
                    </div>
                    <div class="row g-3">
                        <div class="col-6">
                            <label for="place_year" class="form-label fw-semibold small">Year level <span class="text-danger">*</span></label>
                            <select id="place_year" name="year_level" class="form-select">
                                @foreach (\App\Models\Subject::YEAR_LEVELS as $y)
                                    <option value="{{ $y }}" @selected((string) old('year_level', 1) === (string) $y)>{{ \App\Models\Subject::ordinal($y) }} year</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6">
                            <label for="place_semester" class="form-label fw-semibold small">Semester <span class="text-danger">*</span></label>
                            <select id="place_semester" name="semester" class="form-select">
                                @foreach (\App\Models\Subject::SEMESTERS as $value => $label)
                                    <option value="{{ $value }}" @selected((string) old('semester', 1) === (string) $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="form-text mt-2">Its group, units and prerequisites start from the subject's own; change them with Edit.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-navy px-4">Add</button>
                </div>
            </form>
        </x-modal>

        {{-- Edit a subject as it stands in this curriculum (only this program is affected). --}}
        <x-modal id="entryModal" title="Edit in curriculum" size="modal-lg modal-dialog-scrollable">
            <form method="POST" action="#" novalidate data-entry-form>
                @csrf
                @method('PUT')
                <div class="modal-body">
                    <p class="fw-semibold mb-1" data-entry-label></p>
                    <p class="small text-secondary">These apply to the {{ $program->code }} curriculum only. Leave units, hours or standing empty to use the subject's own.</p>
                    <div class="row g-3">
                        <div class="col-sm-4">
                            <label class="form-label fw-semibold small" for="entry_year">Year level</label>
                            <select id="entry_year" name="year_level" class="form-select">
                                @foreach (\App\Models\Subject::YEAR_LEVELS as $y)<option value="{{ $y }}">{{ \App\Models\Subject::ordinal($y) }} year</option>@endforeach
                            </select>
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label fw-semibold small" for="entry_semester">Semester</label>
                            <select id="entry_semester" name="semester" class="form-select">
                                @foreach (\App\Models\Subject::SEMESTERS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label fw-semibold small" for="entry_group">Course group</label>
                            <select id="entry_group" name="course_group" class="form-select">
                                @foreach (\App\Models\Subject::COURSE_GROUPS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                            </select>
                        </div>
                        @foreach (['lec_units' => 'Lec units', 'lab_units' => 'Lab units', 'lec_hours' => 'Lec hours', 'lab_hours' => 'Lab hours'] as $field => $label)
                            <div class="col-6 col-sm-3">
                                <label class="form-label fw-semibold small" for="entry_{{ $field }}">{{ $label }}</label>
                                <input type="number" id="entry_{{ $field }}" name="{{ $field }}" class="form-control" min="0" step="{{ str_ends_with($field, 'units') ? '0.5' : '1' }}">
                            </div>
                        @endforeach
                        <div class="col-sm-6">
                            <label class="form-label fw-semibold small" for="entry_standing">Year standing needed</label>
                            <select id="entry_standing" name="standing_year" class="form-select">
                                <option value="">None</option>
                                @foreach (\App\Models\Subject::YEAR_LEVELS as $y)<option value="{{ $y }}">{{ \App\Models\Subject::ordinal($y) }} year standing</option>@endforeach
                            </select>
                        </div>
                    </div>
                    <fieldset class="mt-3">
                        <legend class="form-label fw-semibold small mb-1">Prerequisites in {{ $program->code }}</legend>
                        <div class="program-checks prerequisite-checks">
                            @foreach ($inCurriculum as $option)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="prerequisite_ids[]" value="{{ $option->id }}" id="entryPrereq{{ $option->id }}">
                                    <label class="form-check-label" for="entryPrereq{{ $option->id }}"><strong>{{ $option->code }}</strong> <span class="text-secondary small">{{ $option->title }}</span></label>
                                </div>
                            @endforeach
                        </div>
                    </fieldset>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-navy px-4">Save</button>
                </div>
            </form>
        </x-modal>

        @push('scripts')
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    const modal = document.getElementById('entryModal');
                    const form = modal.querySelector('[data-entry-form]');
                    modal.addEventListener('show.bs.modal', (event) => {
                        const button = event.relatedTarget;
                        if (!button) return;
                        const entry = JSON.parse(button.dataset.entry);
                        form.action = button.dataset.action;
                        modal.querySelector('[data-entry-label]').textContent = button.dataset.label;
                        ['year_level', 'semester', 'course_group', 'lec_units', 'lab_units', 'lec_hours', 'lab_hours', 'standing_year']
                            .forEach((name) => { form.elements[name].value = entry[name] ?? ''; });
                        const wanted = (entry.prerequisite_ids || []).map(String);
                        form.querySelectorAll('input[name="prerequisite_ids[]"]').forEach((box) => {
                            box.checked = wanted.includes(box.value);
                            box.closest('.form-check').hidden = button.dataset.action.endsWith('/' + box.value);   // not itself
                        });
                    });
                    @if ($errors->hasAny(['subject_id']))
                        bootstrap.Modal.getOrCreateInstance(document.getElementById('placeModal')).show();
                    @endif
                });
            </script>
        @endpush
    @endif
</x-app-layout>
