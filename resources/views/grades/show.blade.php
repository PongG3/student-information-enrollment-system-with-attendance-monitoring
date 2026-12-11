@php
    use App\Support\GradeScale;
    $state = $sheet->status ?? 'draft';
    $badge = \App\Models\GradeSheet::BADGES[$state];
    $missingGrades = $state === 'approved' ? $rows->reject(fn ($e) => $e->grade->exists) : collect();
    $show = fn ($v) => $v === null ? '' : number_format((float) $v, 2);
@endphp
<x-app-layout :title="'Grades · ' . $class->subject->code . ' · ' . $class->class_code"
    :back="route('grades.index', ['term' => $class->term_id])" back-label="Back to grades">

    {{-- Where the sheet stands. --}}
    <div class="card-sies p-3 mb-3">
        <div class="d-flex flex-wrap align-items-center gap-3">
            <div class="me-auto">
                <div class="fw-semibold">{{ $class->subject->title }}</div>
                <div class="small text-secondary">{{ $class->block_label }} · {{ $class->teacher?->name ?? 'TBA' }} · {{ $class->term->name }} · {{ $class->term->academicYear->name }}</div>
            </div>
            <div class="text-end">
                <x-status-badge :value="$badge" :label="$sheet->exists ? $sheet->label() : 'Not started'" />
                <div class="small text-secondary mt-1">
                    @if ($state === 'submitted') Submitted {{ $sheet->submitted_at?->format('M j, Y g:i A') }}{{ $sheet->submitter ? ' by ' . $sheet->submitter->name : '' }}
                    @elseif ($state === 'approved') Approved {{ $sheet->reviewed_at?->format('M j, Y g:i A') }}{{ $sheet->reviewer ? ' by ' . $sheet->reviewer->name : '' }}
                    @elseif ($state === 'returned') Returned {{ $sheet->reviewed_at?->format('M j, Y g:i A') }}{{ $sheet->reviewer ? ' by ' . $sheet->reviewer->name : '' }}
                    @else Not submitted yet @endif
                    @if ($class->term->grades_due_on && in_array($state, ['draft', 'returned'], true))
                        <div class="{{ $class->term->grades_due_on->lt(today()) ? 'text-danger fw-semibold' : '' }}">
                            {{ $class->term->grades_due_on->lt(today()) ? 'Late: was due' : 'Due' }} {{ $class->term->grades_due_on->format('M j, Y') }}
                        </div>
                    @endif
                </div>
            </div>
        </div>
        @if ($state === 'returned' && $sheet->return_note)
            <div class="alert alert-warning py-2 small mt-3 mb-0"><strong>Note from the registrar's office:</strong> {{ $sheet->return_note }}</div>
        @endif
        @if ($missingGrades->isNotEmpty())
            <div class="alert alert-warning py-2 small mt-3 mb-0">
                <strong>No grade yet:</strong> {{ $missingGrades->map(fn ($e) => $e->student->full_name)->implode(', ') }}
                (enrolled after these grades were approved).
                @if ($canReview) Reopen the sheet so the teacher can add the grade. @endif
            </div>
        @endif
    </div>

    <div class="row g-3 mb-3">
        @foreach ([['Students', $summary['students'], 'navy'], ['Graded', $summary['graded'], 'blue'], ['Passed', $summary['passed'], 'green'], ['Failed', $summary['failed'], 'red'], ['INC', $summary['inc'], 'amber'], ['DRP', $summary['drp'], 'grey']] as [$label, $value, $tone])
            <div class="col-4 col-md-2"><div class="stat-card stat-tone stat-tone-{{ $tone }}"><div class="stat-label">{{ $label }}</div><div class="stat-value">{{ $value }}</div></div></div>
        @endforeach
    </div>

    @if ($errors->any())
        <div class="alert alert-danger py-2 small">
            <strong>Some grades need fixing:</strong>
            <ul class="mb-0">@foreach (collect($errors->all())->take(8) as $message)<li>{{ $message }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="card-sies">
        <div class="card-header-sies">
            <h2 class="h6 fw-bold mb-0">Grade sheet</h2>
            <span class="small text-secondary">
                @if ($canEdit) Type a grade (1.00–3.00, 5.00) or a percentage (e.g. 88 becomes 1.75). The rating is the average of both. @endif
            </span>
        </div>

        @if ($rows->isEmpty())
            <x-empty-state icon="students" message="No students are officially enrolled in this class." />
        @else
            <form id="gradeSheet" method="POST" action="{{ route('grades.save', $class) }}" novalidate data-grade-sheet>
                @csrf
                @method('PUT')
                <div class="table-responsive" data-fit-viewport>
                    <table class="table table-sies align-middle mb-0">
                        <thead><tr>
                            <th scope="col" class="text-secondary" style="width: 3rem">#</th>
                            <th scope="col">Student</th>
                            <th scope="col" style="width: 8rem">Midterm</th>
                            <th scope="col" style="width: 8rem">Final</th>
                            <th scope="col" style="width: 7.5rem">INC / DRP</th>
                            <th scope="col" style="width: 6rem">Rating</th>
                            <th scope="col" style="width: 7rem">Remark</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($rows as $i => $enrollment)
                                @php
                                    $grade = $enrollment->grade;
                                    $student = $enrollment->student;
                                    $key = "grades.{$enrollment->id}";
                                    $remark = $grade->remark();
                                @endphp
                                <tr data-grade-row>
                                    <td class="text-secondary">{{ $i + 1 }}</td>
                                    <td>
                                        <span class="fw-semibold">{{ $student->last_name }}, {{ $student->first_name }}</span>
                                        <div class="small text-secondary">{{ $student->student_number }} · {{ $student->program?->code }} {{ $student->year_level }}</div>
                                        {{-- Over the absence limit: the teacher may give DRP instead of a grade. --}}
                                        @php($att = $attendance[$enrollment->id])
                                        @if ($att['flagged'])
                                            <div class="small mt-1">
                                                <x-status-badge value="absent" :label="'Over absence limit · ' . $att['absent'] . ' ' . \Illuminate\Support\Str::plural('absence', $att['absent']) . ' (' . \App\Support\Num::number($att['rate']) . '%)'" />
                                                @if ($canEdit && $grade->special !== 'DRP')
                                                    <button type="button" class="btn btn-link btn-sm p-0 ms-1 small" data-mark-drp>Give DRP</button>
                                                @endif
                                            </div>
                                        @endif
                                    </td>
                                    @if ($canEdit)
                                        @foreach (['midterm', 'final'] as $field)
                                            <td>
                                                <input type="text" inputmode="decimal" maxlength="6" autocomplete="off"
                                                    name="grades[{{ $enrollment->id }}][{{ $field }}]"
                                                    value="{{ old("{$key}.{$field}", $show($grade->{$field})) }}"
                                                    class="form-control form-control-sm text-center @error("{$key}.{$field}") is-invalid @enderror"
                                                    aria-label="{{ ucfirst($field) }} grade of {{ $student->full_name }}" data-grade="{{ $field }}">
                                            </td>
                                        @endforeach
                                        <td>
                                            <select name="grades[{{ $enrollment->id }}][special]" class="form-select form-select-sm" aria-label="INC or DRP for {{ $student->full_name }}" data-grade="special">
                                                <option value="">—</option>
                                                @foreach (GradeScale::SPECIALS as $code => $label)
                                                    <option value="{{ $code }}" @selected(old("{$key}.special", $grade->special) === $code)>{{ $code }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                    @else
                                        <td class="text-center">{{ $grade->special ? '—' : GradeScale::format($grade->midterm) }}</td>
                                        <td class="text-center">{{ $grade->special ? '—' : GradeScale::format($grade->final) }}</td>
                                        <td>{{ $grade->special ?? '—' }}</td>
                                    @endif
                                    <td class="fw-bold" data-grade-rating>{{ $grade->isComplete() ? $grade->mark() : '—' }}</td>
                                    <td data-grade-remark>
                                        @if ($remark !== '')
                                            <span class="badge badge-soft {{ $grade->passed() ? 'badge-soft-success' : ($grade->special ? 'badge-soft-warning' : 'badge-soft-danger') }}">{{ $remark }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($canEdit)
                    <div class="d-flex flex-wrap gap-2 justify-content-end p-3 border-top">
                        <button type="submit" name="action" value="save" class="btn btn-outline-secondary">Save draft</button>
                        <button type="submit" name="action" value="submit" class="btn btn-navy px-4" data-grade-submit>Submit to registrar</button>
                    </div>
                @endif
            </form>
        @endif

        {{-- The registrar's decision. --}}
        @if ($canReview && $sheet->exists && in_array($state, ['submitted', 'approved'], true))
            <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center p-3 border-top">
                @if ($state === 'submitted')
                    <span class="small text-secondary me-auto">Approve to make these grades official. Students see them and prerequisites count them.</span>
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#returnGradesModal">Return to teacher</button>
                    <button type="button" class="btn btn-navy px-4" data-bs-toggle="modal" data-bs-target="#confirmModal"
                        data-confirm-title="Approve the grades of {{ $class->subject->code }}?"
                        data-confirm-message="{{ $summary['students'] }} students: {{ $summary['passed'] }} passed, {{ $summary['failed'] }} failed, {{ $summary['inc'] }} INC, {{ $summary['drp'] }} DRP. The grades become official and the students can see them."
                        data-confirm-action="{{ route('grades.approve', $sheet) }}" data-confirm-method="POST" data-confirm-button="Approve grades">Approve grades</button>
                @else
                    <span class="small text-secondary me-auto">These grades are official. To correct one, reopen the sheet with a reason; the teacher changes it and submits again.</span>
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#returnGradesModal">Reopen for correction</button>
                @endif
            </div>
        @endif
    </div>

    @if (collect($attendance)->where('flagged', true)->isNotEmpty())
        <div class="small text-secondary mt-3">
            Students marked "Over absence limit" were absent in more than {{ $threshold }}% of the recorded meetings (System Settings).
            You may give them DRP (dropped) instead of a grade.
        </div>
    @endif
    <div class="small text-secondary mt-3">
        Scale: 1.00 (97–100%) · 1.25 (94–96) · 1.50 (91–93) · 1.75 (88–90) · 2.00 (85–87) · 2.25 (82–84) · 2.50 (79–81) · 2.75 (76–78) · 3.00 (75) · 5.00 failed (below 75).
        INC: incomplete · DRP: dropped.
    </div>

    @if ($canReview && $sheet->exists && in_array($state, ['submitted', 'approved'], true))
        <x-modal id="returnGradesModal" size="modal-compact" :title="$state === 'approved' ? 'Reopen for correction' : 'Return to teacher'">
            <form method="POST" action="{{ route('grades.return', $sheet) }}" novalidate>
                @csrf
                <div class="modal-body">
                    <p class="small text-secondary">
                        {{ $state === 'approved' ? 'The grades stop being official until the teacher submits them again and you approve them.' : 'The teacher can change the grades and submit them again.' }}
                        They are emailed your note.
                    </p>
                    <x-field name="return_note" :label="$state === 'approved' ? 'Reason for the correction' : 'What needs to change'" maxlength="255" required
                        placeholder="e.g. Check the final grade of Reyes, Ana" />
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger px-4">{{ $state === 'approved' ? 'Reopen' : 'Return' }}</button>
                </div>
            </form>
        </x-modal>
    @endif

    @if ($canEdit)
        @push('scripts')
            <script>
                (() => {
                    const sheet = document.querySelector('[data-grade-sheet]');
                    if (!sheet) return;
                    const GRADES = @json(GradeScale::GRADES);
                    const PERCENT = @json(collect(GradeScale::PERCENT)->map(fn ($g, $min) => [$min, $g])->values());

                    // Same rules as App\Support\GradeScale.
                    const parse = (text) => {
                        text = (text || '').trim();
                        if (text === '') return null;
                        const value = Number(text);
                        if (Number.isNaN(value)) return false;
                        if (value <= 5) return GRADES.find((g) => Math.abs(g - value) < 0.001) ?? false;
                        if (value > 100) return false;
                        const hit = PERCENT.find(([min]) => value >= min);
                        return hit ? hit[1] : 5;
                    };
                    const rating = (m, f) => {
                        if (m === null || f === null) return null;
                        const avg = (m + f) / 2;
                        if (avg > 3.001) return 5;
                        return GRADES.reduce((best, g) => (Math.abs(g - avg) < Math.abs(best - avg) - 0.0001 ? g : best), GRADES[0]);
                    };
                    const badge = (text, tone) => `<span class="badge badge-soft badge-soft-${tone}">${text}</span>`;

                    const update = (row) => {
                        const special = row.querySelector('[data-grade="special"]').value;
                        const inputs = ['midterm', 'final'].map((f) => row.querySelector(`[data-grade="${f}"]`));
                        const values = inputs.map((input) => {
                            const v = parse(input.value);
                            input.classList.toggle('is-invalid', v === false);
                            input.disabled = special !== '';
                            return v === false ? null : v;
                        });
                        const out = row.querySelector('[data-grade-rating]');
                        const remark = row.querySelector('[data-grade-remark]');
                        if (special) {
                            out.textContent = special;
                            remark.innerHTML = badge(special === 'INC' ? 'Incomplete' : 'Dropped', 'warning');
                            return;
                        }
                        const r = rating(values[0], values[1]);
                        out.textContent = r === null ? '—' : r.toFixed(2);
                        remark.innerHTML = r === null ? '' : (r <= 3 ? badge('Passed', 'success') : badge('Failed', 'danger'));
                    };

                    // "Give DRP" for a student over the absence limit.
                    sheet.querySelectorAll('[data-mark-drp]').forEach((button) => button.addEventListener('click', () => {
                        const row = button.closest('[data-grade-row]');
                        row.querySelector('[data-grade="special"]').value = 'DRP';
                        update(row);
                        button.remove();
                    }));

                    sheet.querySelectorAll('[data-grade-row]').forEach((row) => {
                        update(row);
                        row.addEventListener('input', () => update(row));
                        row.addEventListener('change', () => update(row));
                        // A percentage turns into its grade when the teacher leaves the box.
                        row.querySelectorAll('input[data-grade]').forEach((input) => input.addEventListener('blur', () => {
                            const v = parse(input.value);
                            if (typeof v === 'number') input.value = v.toFixed(2);
                            update(row);
                        }));
                    });

                    // Disabled boxes are not sent; enable them just before sending so nothing is lost.
                    let confirmed = false;
                    sheet.addEventListener('submit', async (event) => {
                        const submitting = event.submitter?.value === 'submit';
                        if (submitting && !confirmed) {
                            event.preventDefault();
                            const button = event.submitter;
                            const ok = await window.siesConfirm({
                                title: 'Submit these grades?',
                                message: 'They go to the registrar\'s office for approval. You cannot change them unless they are returned to you.',
                                button: 'Submit grades',
                            });
                            if (!ok) return;
                            confirmed = true;
                            sheet.querySelectorAll('input[data-grade]').forEach((i) => { i.disabled = false; });
                            sheet.requestSubmit(button);
                            return;
                        }
                        sheet.querySelectorAll('input[data-grade]').forEach((i) => { i.disabled = false; });
                    });
                })();
            </script>
        @endpush
    @endif
</x-app-layout>
