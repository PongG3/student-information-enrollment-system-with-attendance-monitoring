<x-app-layout :title="$class->class_code . ' · ' . $class->subject->title"
    :subtitle="$class->term->name . ' · ' . $class->term->academicYear->name"
    :back="$isStaff ? route('classes.index', ['term' => $class->term_id]) : route('teacher.classes', ['term' => $class->term_id])"
    back-label="Back to classes">
    @if ($errors->has('enrollment'))
        {{-- From "Enroll section": the students who could not be enrolled, each with the reason. --}}
        <div class="alert alert-danger">
            <div class="fw-semibold mb-1">Not enrolled:</div>
            <ul class="mb-0 ps-3">
                @foreach ($errors->get('enrollment') as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card-sies p-4 h-100">
                <div class="d-flex justify-content-between align-items-start mb-3">
                    <h2 class="h6 fw-bold mb-0">Class details</h2>
                    <x-status-badge :value="$class->status" />
                </div>
                <dl class="mb-0 small">
                    <dt class="text-secondary">Subject</dt>
                    <dd>{{ $class->subject->code }} · {{ $class->subject->title }} ({{ \App\Support\Num::number($class->subject->units) }} units)</dd>
                    <dt class="text-secondary">Schedule code</dt>
                    <dd class="fw-semibold">{{ $class->class_code }}</dd>
                    <dt class="text-secondary">Block</dt>
                    <dd>{{ $class->block_label }}@unless ($class->program_id) <span class="text-secondary">· open to any block</span>@endunless</dd>
                    <dt class="text-secondary">Teacher</dt>
                    <dd>{{ $class->teacher->name }}</dd>
                    <dt class="text-secondary">Schedule</dt>
                    <dd>
                        @foreach ($class->meetings->sortBy(['day_of_week', 'start_time']) as $meeting)
                            <div>{{ \App\Models\ClassMeeting::DAYS[$meeting->day_of_week] }}
                                {{ \App\Services\ScheduleChecker::time($meeting->start_time) }} to {{ \App\Services\ScheduleChecker::time($meeting->end_time) }}
                                @if ($meeting->room) · {{ $meeting->room }} @endif</div>
                        @endforeach
                    </dd>
                    <dt class="text-secondary">Seats</dt>
                    <dd>{{ $seatsTaken }} taken of {{ $class->capacity }}</dd>
                </dl>

                <div class="d-flex flex-wrap gap-2 mt-3">
                    @if ($isStaff && ! $class->term->isClosed())
                        <a href="{{ route('classes.edit', $class) }}" data-dialog data-dialog-size="xl" class="btn btn-outline-secondary btn-sm-sies">Edit class</a>
                    @endif
                    <a href="{{ route('attendance.sheet', ['class_offering' => $class->id]) }}" class="btn btn-outline-secondary btn-sm-sies">Attendance sheet</a>
                    <a href="{{ route('attendance.summary', $class) }}" class="btn btn-outline-secondary btn-sm-sies">Attendance summary</a>
                    <a href="{{ route('grades.show', $class) }}" class="btn btn-outline-secondary btn-sm-sies">Grade sheet</a>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card-sies">
                <div class="card-header-sies">
                    <div>
                        <h2 class="h6 fw-bold mb-0">{{ $isStaff ? 'Students who requested this class' : 'Class roster' }}</h2>
                        <span class="text-secondary small">{{ $roster->count() }} {{ \Illuminate\Support\Str::plural('student', $roster->count()) }}</span>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        @if ($sectionToEnroll > 0)
                            {{-- The whole section at once; each student is still checked on their own. --}}
                            <button type="button" class="btn btn-navy btn-sm-sies"
                                data-bs-toggle="modal" data-bs-target="#confirmModal"
                                data-confirm-title="Enroll {{ $sectionToEnroll }} {{ \Illuminate\Support\Str::plural('student', $sectionToEnroll) }} of {{ $class->block_label }}?"
                                data-confirm-message="Every student of {{ $class->block_label }} who is not in {{ $class->subject->code }} yet. Each one is checked on their own (seats, schedule, documents and the unit limit); anyone who cannot be enrolled is listed with the reason. Enrolled students are emailed."
                                data-confirm-action="{{ route('enrollments.section', $class) }}"
                                data-confirm-button="Enroll section">Enroll {{ $class->block_label }} ({{ $sectionToEnroll }})</button>
                        @endif
                        <x-export-menu small title="Class list" :pdf="route('classes.roster', $class)" />
                    </div>
                </div>

                @if ($roster->isEmpty())
                    <x-empty-state icon="students" :message="$isStaff ? 'No student has requested this class yet.' : 'No students are enrolled yet.'" />
                @else
                    <div class="table-responsive">
                        <table class="table table-sies table-hover">
                            <thead>
                                <tr><th scope="col">Student ID</th><th scope="col">Name</th><th scope="col">Program</th><th scope="col">Year</th>@if ($isStaff)<th scope="col">Status</th>@endif
                                    <th scope="col" class="text-end">Drop</th></tr>
                            </thead>
                            <tbody>
                                @foreach ($roster as $enrollment)
                                    @php($student = $enrollment->student)
                                    <tr>
                                        <td class="fw-semibold">
                                            @if ($isStaff)
                                                <a href="{{ route('students.show', $student) }}" class="text-decoration-none">{{ $student->student_number }}</a>
                                            @else
                                                {{ $student->student_number }}
                                            @endif
                                        </td>
                                        <td>{{ $student->full_name }}</td>
                                        <td>{{ $student->program->code }}</td>
                                        <td>{{ $student->year_level }}</td>
                                        @if ($isStaff)<td><x-status-badge :value="$enrollment->status" /></td>@endif
                                        {{-- Drop report: the teacher reports, the registrar decides. Shows where it stands. --}}
                                        <td class="text-end text-nowrap">
                                            @php($report = $dropReports->get($enrollment->id))
                                            @if ($report && $report->status === 'pending' && $enrollment->status === 'enrolled')
                                                <x-status-badge value="pending" label="Drop reported" />
                                            @elseif ($report && $report->status === 'declined' && $enrollment->status === 'enrolled')
                                                <span title="{{ $report->decision_note ? 'Note: ' . $report->decision_note : '' }}"><x-status-badge value="inactive" label="Drop declined" /></span>
                                                @if ($canReport)
                                                    <button type="button" class="btn btn-link btn-sm p-0 ms-1 small" data-bs-toggle="modal" data-bs-target="#dropReportModal"
                                                        data-enrollment="{{ $enrollment->id }}" data-student="{{ $student->full_name }}">Report again</button>
                                                @endif
                                            @elseif ($report && $report->status === 'confirmed' && $enrollment->status !== 'enrolled')
                                                <x-status-badge value="rejected" label="Dropped" />
                                            @elseif ($canReport && $enrollment->status === 'enrolled')
                                                <button type="button" class="btn btn-outline-danger btn-sm-sies" data-bs-toggle="modal" data-bs-target="#dropReportModal"
                                                    data-enrollment="{{ $enrollment->id }}" data-student="{{ $student->full_name }}">Report as dropping</button>
                                            @else
                                                <span class="text-secondary">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    @if ($canReport)
        <x-modal id="dropReportModal" title="Report as dropping" size="modal-compact">
            <form method="POST" action="{{ route('drop-reports.store', $class) }}" novalidate>
                @csrf
                <input type="hidden" name="enrollment_id" data-drop-enrollment>
                <div class="modal-body">
                    <p class="small text-secondary"><strong data-drop-student></strong> stays enrolled until the registrar's office confirms the drop. You will see here whether it was confirmed or declined.</p>
                    <label for="drop_reason" class="form-label fw-semibold small">Reason <span class="text-danger">*</span></label>
                    <select id="drop_reason" name="drop_reason" class="form-select mb-3">
                        @foreach (\App\Models\DropReport::REASONS as $reason)
                            <option value="{{ $reason }}">{{ $reason }}</option>
                        @endforeach
                    </select>
                    <x-field name="drop_note" label="Details (optional)" maxlength="255" placeholder="e.g. Absent since Nov 3, not answering messages" />
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger px-4">Send report</button>
                </div>
            </form>
        </x-modal>
        @push('scripts')
            <script>
                document.getElementById('dropReportModal').addEventListener('show.bs.modal', (event) => {
                    const data = event.relatedTarget?.dataset ?? {};
                    event.target.querySelector('[data-drop-enrollment]').value = data.enrollment || '';
                    event.target.querySelector('[data-drop-student]').textContent = data.student || 'The student';
                });
            </script>
        @endpush
    @endif
</x-app-layout>
