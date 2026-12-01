@php
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
    $yearNames = [1 => 'First Year', 2 => 'Second Year', 3 => 'Third Year', 4 => 'Fourth Year', 5 => 'Fifth Year', 6 => 'Sixth Year'];
@endphp
<x-app-layout :title="'Curriculum · ' . $program->code" :subtitle="$program->name . ' · ' . $count . ' ' . \Illuminate\Support\Str::plural('subject', $count) . ' · ' . $num($total['units']) . ' units in all'"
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
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><x-icon name="file" :size="16" /> Print</button>
        @if ($canEdit)
            <button type="button" class="btn btn-navy" data-bs-toggle="modal" data-bs-target="#placeModal" data-mode="add"><x-icon name="plus" :size="16" /> Add subject</button>
        @endif
    </x-slot:actions>

    <div class="print-only curriculum-print-head">
        <div class="fw-bold">{{ $program->name }} ({{ $program->code }})</div>
        <div class="small">Curriculum</div>
    </div>

    @if ($years->isEmpty())
        <div class="card-sies">
            <x-empty-state icon="book" :message="'The ' . $program->code . ' curriculum has no subjects yet.'">
                @if ($canEdit)
                    <button type="button" class="btn btn-navy btn-sm-sies" data-bs-toggle="modal" data-bs-target="#placeModal" data-mode="add"><x-icon name="plus" :size="14" /> Add subject</button>
                @endif
            </x-empty-state>
        </div>
    @endif

    @foreach ($years as $year => $semesters)
        <h2 class="curriculum-year">{{ $year ? strtoupper($yearNames[$year] ?? \App\Models\Subject::ordinal($year) . ' Year') : 'Not placed in a year yet' }}</h2>
        @foreach ($semesters as $semester => $subjects)
            @php
                $sum = \App\Http\Controllers\CurriculumController::totals($subjects);
            @endphp
            <div class="card-sies mb-4 curriculum-block">
                <div class="card-header-sies">
                    <h3 class="h6 fw-bold fst-italic mb-0">{{ $semester ? \App\Models\Subject::SEMESTERS[$semester] : 'No semester yet' }}</h3>
                    <span class="small text-secondary">{{ $subjects->count() }} {{ \Illuminate\Support\Str::plural('subject', $subjects->count()) }} · {{ $num($sum['units']) }} units</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sies curriculum-table mb-0">
                        <thead>
                            <tr>
                                <th scope="col" rowspan="2">Course code</th>
                                <th scope="col" rowspan="2">Course title</th>
                                <th scope="colgroup" colspan="2" class="text-center">Credit unit</th>
                                <th scope="colgroup" colspan="2" class="text-center">Contact hrs</th>
                                <th scope="col" rowspan="2">Prerequisite</th>
                                <th scope="col" rowspan="2">Sem / Yr taken</th>
                                @if ($canEdit)<th scope="col" rowspan="2" class="text-end no-print">Actions</th>@endif
                            </tr>
                            <tr><th class="text-center">Lec</th><th class="text-center">Lab</th><th class="text-center">Lec</th><th class="text-center">Lab</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($subjects as $subject)
                                @php
                                    $needs = $subject->prerequisites->pluck('code')->push($subject->standingLabel())->filter()->implode(', ');
                                @endphp
                                <tr>
                                    <td class="fw-semibold text-nowrap">{{ $subject->code }}</td>
                                    <td>
                                        {{ $subject->title }}
                                        @unless ($subject->is_credit)<span class="small text-secondary">(non-credit)</span>@endunless
                                    </td>
                                    <td class="text-center">{{ $subject->is_credit ? $num($subject->lec_units) : '[' . $num($subject->lec_units) . ']' }}</td>
                                    <td class="text-center">{{ $num($subject->lab_units) }}</td>
                                    <td class="text-center">{{ $subject->is_credit ? $subject->lec_hours : '[' . $subject->lec_hours . ']' }}</td>
                                    <td class="text-center">{{ $subject->lab_hours }}</td>
                                    <td class="small">{{ $needs ?: 'None' }}</td>
                                    <td class="small text-nowrap">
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
                                            <button type="button" class="btn btn-outline-secondary btn-sm-sies" data-bs-toggle="modal" data-bs-target="#placeModal" data-mode="move"
                                                data-action="{{ route('curriculum.update', [$program, $subject]) }}" data-subject="{{ $subject->id }}"
                                                data-label="{{ $subject->code }} · {{ $subject->title }}" data-year="{{ $subject->pivot->year_level }}" data-semester="{{ $subject->pivot->semester }}">Move</button>
                                            <button type="button" class="btn btn-outline-danger btn-sm-sies" data-bs-toggle="modal" data-bs-target="#confirmModal"
                                                data-confirm-title="Take {{ $subject->code }} out of the {{ $program->code }} curriculum?"
                                                data-confirm-message="{{ $subject->isMajor() ? $program->code . ' students will no longer be able to take it.' : 'It stays open to every program; it is only taken off this curriculum.' }}"
                                                data-confirm-action="{{ route('curriculum.destroy', [$program, $subject]) }}" data-confirm-method="DELETE"
                                                data-confirm-variant="danger" data-confirm-button="Take out">Remove</button>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                            <tr class="curriculum-total">
                                <td class="fst-italic fw-bold">Total</td><td></td>
                                <td class="text-center fw-bold">{{ $num($sum['lec_units']) }}</td>
                                <td class="text-center fw-bold">{{ $num($sum['lab_units']) }}</td>
                                <td class="text-center fw-bold">{{ $sum['lec_hours'] }}</td>
                                <td class="text-center fw-bold">{{ $sum['lab_hours'] }}</td>
                                <td></td><td></td>@if ($canEdit)<td class="no-print"></td>@endif
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        @endforeach
    @endforeach

    @if ($canEdit)
        {{-- Add a subject to the curriculum, or move one to another year / semester. --}}
        <x-modal id="placeModal" title="Add subject">
            <form method="POST" action="{{ route('curriculum.store', $program) }}" novalidate data-place-form data-store="{{ route('curriculum.store', $program) }}">
                @csrf
                <input type="hidden" name="_method" value="POST" data-place-method>
                <div class="modal-body">
                    <div class="mb-3" data-place-choose>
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
                    <p class="fw-semibold mb-3" data-place-label hidden></p>
                    <div class="row g-3">
                        <div class="col-6">
                            <label for="place_year" class="form-label fw-semibold small">Year level <span class="text-danger">*</span></label>
                            <select id="place_year" name="year_level" @class(['form-select', 'is-invalid' => $errors->has('year_level')])>
                                @foreach (\App\Models\Subject::YEAR_LEVELS as $y)
                                    <option value="{{ $y }}" @selected((string) old('year_level', 1) === (string) $y)>{{ \App\Models\Subject::ordinal($y) }} year</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6">
                            <label for="place_semester" class="form-label fw-semibold small">Semester <span class="text-danger">*</span></label>
                            <select id="place_semester" name="semester" @class(['form-select', 'is-invalid' => $errors->has('semester')])>
                                @foreach (\App\Models\Subject::SEMESTERS as $value => $label)
                                    <option value="{{ $value }}" @selected((string) old('semester', 1) === (string) $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-navy px-4" data-place-submit>Add</button>
                </div>
            </form>
        </x-modal>

        @push('scripts')
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    const modal = document.getElementById('placeModal');
                    const form = modal.querySelector('[data-place-form]');
                    modal.addEventListener('show.bs.modal', (event) => {
                        const data = event.relatedTarget?.dataset;
                        if (!data) return;   // reopened after an error: keep what was typed
                        const move = data.mode === 'move';
                        modal.querySelector('.modal-title').textContent = move ? 'Move subject' : 'Add subject';
                        modal.querySelector('[data-place-choose]').hidden = move;
                        modal.querySelector('[data-place-label]').hidden = !move;
                        modal.querySelector('[data-place-label]').textContent = data.label || '';
                        modal.querySelector('[data-place-submit]').textContent = move ? 'Move' : 'Add';
                        form.action = move ? data.action : form.dataset.store;
                        form.querySelector('[data-place-method]').value = move ? 'PUT' : 'POST';
                        if (move) {
                            form.subject_id.value = '';
                            form.year_level.value = data.year || 1;
                            form.semester.value = data.semester || 1;
                        }
                    });
                    @if ($errors->hasAny(['subject_id', 'year_level', 'semester']))
                        bootstrap.Modal.getOrCreateInstance(modal).show();
                    @endif
                });
            </script>
        @endpush
    @endif
</x-app-layout>
