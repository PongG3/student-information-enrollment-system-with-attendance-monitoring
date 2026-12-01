<x-app-layout title="Drop Reports" subtitle="Teachers report students who stopped attending or want to drop a class. Confirm to drop them, or decline to keep them enrolled.">
    @foreach ($errors->get('drop') as $message)
        <div class="alert alert-danger py-2">{{ is_array($message) ? implode(' ', $message) : $message }}</div>
    @endforeach

    <div class="card-sies mb-4">
        <div class="card-header-sies">
            <h2 class="h6 fw-bold mb-0">Waiting for a decision</h2>
            <span class="small text-secondary">{{ $waiting->count() }} {{ \Illuminate\Support\Str::plural('report', $waiting->count()) }}</span>
        </div>
        @if ($waiting->isEmpty())
            <x-empty-state icon="clipboard" message="No drop reports are waiting." />
        @else
            {{-- Several at once: tick, then Confirm selected (asks first). --}}
            <form id="dropBulk" method="POST" action="{{ route('drop-reports.confirm-many') }}" class="bulk-bar" data-drop-bulk>
                @csrf
                <span class="small text-secondary" data-drop-count>Tick reports to confirm several at once.</span>
                <button type="submit" class="btn btn-outline-danger btn-sm-sies ms-auto" data-drop-confirm disabled>Confirm selected</button>
            </form>
            <div class="table-responsive" data-fit-viewport>
                <table class="table table-sies table-hover align-middle">
                    <thead><tr>
                        <th scope="col" class="select-col"><input type="checkbox" class="form-check-input" data-drop-all aria-label="Select every report"></th>
                        <th scope="col">Student</th><th scope="col">Class</th><th scope="col">Reported by</th><th scope="col">Reason</th><th scope="col">Attendance</th><th scope="col" class="text-end">Decision</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($waiting as $report)
                            @php
                                $enrollment = $report->enrollment;
                                $class = $enrollment->classOffering;
                                $stats = $attendance[$report->id];
                            @endphp
                            <tr>
                                <td class="select-col"><input type="checkbox" class="form-check-input" name="reports[]" value="{{ $report->id }}" form="dropBulk" data-drop-item aria-label="Select the report for {{ $enrollment->student->full_name }}"></td>
                                <td>
                                    <a href="{{ route('students.show', ['student' => $enrollment->student, 'tab' => 'enrollments']) }}" class="fw-semibold text-decoration-none">{{ $enrollment->student->full_name }}</a>
                                    <div class="small text-secondary">{{ $enrollment->student->student_number }} · {{ $enrollment->student->program?->code }} {{ $enrollment->student->year_level }}</div>
                                </td>
                                <td>{{ $class->subject->code }}<div class="small text-secondary">{{ $class->class_code }} · {{ $class->term->name }}</div></td>
                                <td>{{ $report->reporter->name }}<div class="small text-secondary">{{ $report->created_at->format('M j, Y') }}</div></td>
                                <td>{{ $report->reason }}@if ($report->note)<div class="small text-secondary">“{{ $report->note }}”</div>@endif</td>
                                <td class="small text-nowrap">
                                    @if ($stats['percentage'] === null)
                                        <span class="text-secondary">No sheets yet</span>
                                    @else
                                        <strong>{{ \App\Services\StudentPortalData::percent($stats['percentage']) }}</strong> attendance
                                        <div class="text-secondary">{{ $stats['counts']['absent'] }} absent · {{ $stats['counts']['late'] }} late</div>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    <button type="button" class="btn btn-outline-danger btn-sm-sies"
                                        data-bs-toggle="modal" data-bs-target="#confirmModal"
                                        data-confirm-title="Drop {{ $enrollment->student->full_name }} from {{ $class->subject->code }}?"
                                        data-confirm-message="The enrollment becomes dropped as of today (attendance until now is kept), the seat is freed and the student is emailed."
                                        data-confirm-action="{{ route('drop-reports.confirm', $report) }}" data-confirm-method="POST"
                                        data-confirm-variant="danger" data-confirm-button="Confirm drop">Confirm drop</button>
                                    <button type="button" class="btn btn-outline-secondary btn-sm-sies" data-bs-toggle="modal" data-bs-target="#declineModal"
                                        data-action="{{ route('drop-reports.decline', $report) }}" data-student="{{ $enrollment->student->full_name }}" data-class="{{ $class->subject->code }}">Decline</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="card-sies">
        <div class="card-header-sies"><h2 class="h6 fw-bold mb-0">Recently decided</h2></div>
        @if ($decided->isEmpty())
            <x-empty-state icon="file" message="No reports have been decided yet." />
        @else
            <div class="table-responsive">
                <table class="table table-sies">
                    <thead><tr><th scope="col">Student</th><th scope="col">Class</th><th scope="col">Reported by</th><th scope="col">Decision</th><th scope="col">By</th></tr></thead>
                    <tbody>
                        @foreach ($decided as $report)
                            <tr>
                                <td class="fw-semibold">{{ $report->enrollment->student->full_name }}</td>
                                <td>{{ $report->enrollment->classOffering->subject->code }}</td>
                                <td>{{ $report->reporter->name }}<div class="small text-secondary">{{ $report->reason }}</div></td>
                                <td>
                                    <x-status-badge :value="$report->status === 'confirmed' ? 'rejected' : 'inactive'" :label="$report->status === 'confirmed' ? 'Dropped' : 'Declined'" />
                                    @if ($report->decision_note)<div class="small text-secondary">“{{ $report->decision_note }}”</div>@endif
                                </td>
                                <td class="small">{{ $report->decider?->name }}<div class="text-secondary">{{ $report->decided_at?->format('M j, Y') }}</div></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <x-modal id="declineModal" title="Decline the report?">
        <form method="POST" action="#" novalidate>
            @csrf
            <div class="modal-body">
                <p class="small text-secondary"><strong data-decline-student></strong> stays enrolled in <span data-decline-class></span>. The teacher sees the report was declined.</p>
                <x-field name="decision_note" label="Note for the teacher (optional)" maxlength="255" placeholder="e.g. The student has an approved leave until Nov 20" />
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Back</button>
                <button type="submit" class="btn btn-navy px-4">Decline</button>
            </div>
        </form>
    </x-modal>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const decline = document.getElementById('declineModal');
                decline.addEventListener('show.bs.modal', (event) => {
                    const data = event.relatedTarget?.dataset ?? {};
                    decline.querySelector('form').action = data.action;
                    decline.querySelector('[data-decline-student]').textContent = data.student;
                    decline.querySelector('[data-decline-class]').textContent = data.class;
                });

                // Confirm several: the button counts the ticked reports and asks first.
                const bulk = document.querySelector('[data-drop-bulk]');
                if (!bulk) return;
                const items = () => [...document.querySelectorAll('[data-drop-item]')];
                const all = document.querySelector('[data-drop-all]');
                const button = bulk.querySelector('[data-drop-confirm]');
                const count = bulk.querySelector('[data-drop-count]');
                const idle = count.textContent;
                const update = () => {
                    const n = items().filter((b) => b.checked).length;
                    button.disabled = n === 0;
                    button.textContent = n ? `Confirm ${n}` : 'Confirm selected';
                    count.textContent = n ? `${n} report${n === 1 ? '' : 's'} selected` : idle;
                    all.checked = n > 0 && n === items().length;
                    all.indeterminate = n > 0 && n < items().length;
                };
                all.addEventListener('change', () => { items().forEach((b) => { b.checked = all.checked; }); update(); });
                items().forEach((b) => b.addEventListener('change', update));
                bulk.addEventListener('submit', async (event) => {
                    if (bulk.dataset.confirmed) return;
                    event.preventDefault();
                    const n = items().filter((b) => b.checked).length;
                    const ok = await window.siesConfirm({
                        title: `Confirm ${n} drop${n === 1 ? '' : 's'}?`,
                        message: 'Each student is dropped from that class as of today, the seats are freed and the students are emailed.',
                        button: 'Confirm drops', variant: 'danger',
                    });
                    if (!ok) return;
                    bulk.dataset.confirmed = '1';
                    button.classList.add('is-busy');
                    bulk.submit();
                });
            });
        </script>
    @endpush
</x-app-layout>
