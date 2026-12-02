@php
    use App\Models\Subject;
    use App\Services\CurriculumChecklist;
    $num = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
    $yearNames = [1 => 'First Year', 2 => 'Second Year', 3 => 'Third Year', 4 => 'Fourth Year', 5 => 'Fifth Year', 6 => 'Sixth Year'];
@endphp
<x-app-layout :title="$isStaff ? 'Curriculum checklist · ' . $student->full_name : 'My Checklist'"
    :back="$isStaff ? route('students.show', ['student' => $student, 'tab' => 'enrollments']) : null" back-label="Back to student">
    @if ($years->isNotEmpty())
        <x-slot:actions>
            <a href="{{ $isStaff ? route('students.checklist.pdf', $student) : route('student.checklist.pdf') }}" data-download class="btn btn-outline-secondary">
                <x-icon name="download" :size="16" /> Checklist (PDF)
            </a>
        </x-slot:actions>
    @endif

    @if (! $program || $years->isEmpty())
        <div class="card-sies">
            <x-empty-state icon="layers" :message="$program ? 'The ' . $program->code . ' curriculum has no subjects yet.' : 'No program is set for this student.'" />
        </div>
    @else
        {{-- Progress: units earned out of the curriculum, and counts. --}}
        <div class="card-sies p-3 mb-3">
            <div class="d-flex flex-wrap align-items-end gap-2 mb-2">
                <div class="me-auto">
                    <div class="fw-semibold">{{ $student->student_number }} · {{ $student->full_name }}</div>
                    <div class="small text-secondary">{{ $program->name }} ({{ $program->code }}) · Year {{ $student->year_level }}</div>
                </div>
                <div class="text-end">
                    <span class="h4 fw-bold mb-0">{{ $num($totals['earned']) }}</span>
                    <span class="text-secondary">of {{ $num($totals['units']) }} units earned · {{ $totals['percent'] }}%</span>
                </div>
            </div>
            <div class="progress" style="height: 8px" role="progressbar" aria-label="Units earned" aria-valuenow="{{ $totals['percent'] }}" aria-valuemin="0" aria-valuemax="100">
                <div class="progress-bar" style="width: {{ $totals['percent'] }}%; background: var(--sies-teal, #23b5a2)"></div>
            </div>
        </div>

        <div class="row g-3 mb-3">
            @foreach ([['Passed / credited', $totals['done']], ['Taking now', $totals['taking']], ['Not passed', $totals['not_passed']], ['Not taken', $totals['remaining']], ['Can take now', $totals['can_take']], ['GWA', \App\Services\StudentGrades::gwa($gwa)]] as [$label, $value])
                <div class="col-4 col-md-2"><div class="card-sies p-3 text-center"><div class="h5 fw-bold mb-0">{{ $value }}</div><div class="small text-secondary">{{ $label }}</div></div></div>
            @endforeach
        </div>

        <div class="year-tabs" role="tablist" aria-label="Year level" data-year-tabs>
            @foreach ($years->keys() as $year)
                <button type="button" class="year-tab" role="tab" data-year-tab="{{ $year }}" aria-selected="false">{{ $year ? Subject::ordinal($year) . ' Year' : 'Not placed' }}</button>
            @endforeach
            <button type="button" class="year-tab" role="tab" data-year-tab="all" aria-selected="false">All years</button>
        </div>

        @foreach ($years as $year => $semesters)
            <section class="curriculum-year-block" data-curriculum-year="{{ $year }}">
                <h2 class="curriculum-year">{{ $year ? strtoupper($yearNames[$year] ?? Subject::ordinal($year) . ' Year') : 'Not placed in a year yet' }}</h2>
                <div class="row g-3">
                    @foreach ($semesters as $semester => $rows)
                        <div class="col-xxl-6">
                            <div class="card-sies mb-0">
                                <div class="card-header-sies">
                                    <h3 class="h6 fw-bold fst-italic mb-0">{{ $semester ? Subject::SEMESTERS[$semester] : 'No semester yet' }}</h3>
                                    <span class="small text-secondary">{{ $rows->whereIn('status', ['passed', 'credited'])->count() }} of {{ $rows->count() }} done</span>
                                </div>
                                <div class="table-responsive">
                                    <table class="table table-sies curriculum-table mb-0">
                                        <thead><tr><th scope="col">Code</th><th scope="col">Title</th><th scope="col" class="text-center">Units</th><th scope="col">Prerequisite</th><th scope="col">Status</th></tr></thead>
                                        <tbody>
                                            @foreach ($rows as $row)
                                                @php($subject = $row['subject'])
                                                <tr>
                                                    <td class="fw-semibold">{{ $subject->code }}</td>
                                                    <td>{{ $subject->title }}</td>
                                                    <td class="text-center">{{ $subject->is_credit ? $num($row['units']) : '(' . $num($row['units']) . ')' }}</td>
                                                    <td class="small">{{ $row['prerequisites']->pluck('code')->implode(', ') ?: 'None' }}</td>
                                                    <td class="small">
                                                        @if ($row['status'] === 'not_taken' && $row['can_take'])
                                                            <x-status-badge value="open" label="Can take now" />
                                                        @else
                                                            <x-status-badge :value="CurriculumChecklist::TONES[$row['status']]" :label="CurriculumChecklist::LABELS[$row['status']] . ($row['grade'] ? ' · ' . $row['grade'] : '')" />
                                                        @endif
                                                        @if ($row['when'])<div class="text-secondary">{{ $row['status'] === 'credited' ? 'At ' . $row['when'] : $row['when'] }}</div>@endif
                                                        @if ($row['status'] === 'taking' && $row['ended'])<div class="text-secondary">Grade not yet approved</div>@endif
                                                        @foreach (collect($row['history'])->reject(fn ($h) => $h['passed']) as $h)
                                                            @if ($row['status'] !== 'failed' && $row['status'] !== 'inc' && $row['status'] !== 'drp')
                                                                <div class="text-secondary">Earlier: {{ $h['grade'] }} · {{ $h['when'] }}</div>
                                                            @endif
                                                        @endforeach
                                                        @if ($row['can_take'] && $row['status'] !== 'not_taken')
                                                            <div class="text-success fw-semibold">Can retake now</div>
                                                        @elseif (in_array($row['status'], ['not_taken', 'failed', 'inc', 'drp'], true) && $row['needs'])
                                                            <div class="text-secondary">Needs {{ $row['needs'] }}</div>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endforeach

        @push('scripts')
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    const tabs = [...document.querySelectorAll('[data-year-tab]')];
                    const show = (year) => {
                        tabs.forEach((t) => { const on = t.dataset.yearTab === year; t.classList.toggle('active', on); t.setAttribute('aria-selected', on ? 'true' : 'false'); });
                        document.querySelectorAll('[data-curriculum-year]').forEach((b) => b.classList.toggle('is-hidden-year', year !== 'all' && b.dataset.curriculumYear !== year));
                    };
                    tabs.forEach((t) => t.addEventListener('click', () => show(t.dataset.yearTab)));
                    // Start at the student's own year.
                    const own = '{{ $student->year_level }}';
                    show(tabs.some((t) => t.dataset.yearTab === own) ? own : tabs[0].dataset.yearTab);
                });
            </script>
        @endpush
    @endif
</x-app-layout>
