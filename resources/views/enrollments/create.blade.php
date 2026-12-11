<x-app-layout title="New Enrollment Request" subtitle="Choose the student, then the classes they want. Each class is checked before it is saved."
    :back="route('enrollments.index')" back-label="Back to requests" :dialog-size="isset($student) && $student ? 'xl' : 'mid'">
    @if (! $term)
        <div class="card-sies p-4">
            <div class="alert alert-warning mb-3">Enrollment is closed. No new requests can be recorded right now.</div>
            <p class="text-secondary small mb-3">An administrator can open it on <strong>Academic Years &amp; Terms</strong> by making a term current and choosing Open enrollment.</p>
            <a href="{{ route('enrollments.index') }}" class="btn btn-outline-secondary btn-sm-sies" data-dialog-close>Back to requests</a>
        </div>
    @elseif (! $student)
        @include('enrollments._steps', ['step' => 1])
        <div class="card-sies p-4 card-narrow">
            <h2 class="section-title mb-1">Find the student</h2>
            <p class="text-secondary small">Enrolling for {{ $term->name }} · {{ $term->academicYear->name }}. Only active students appear.</p>

            <form method="GET" class="filter-bar mb-3">
                <input type="search" name="q" value="{{ request('q') }}" class="form-control flex-grow-1" placeholder="Student ID or name" aria-label="Student ID or name" autofocus>
                <button class="btn btn-navy btn-sm-sies px-3">Search</button>
            </form>

            @if (request()->filled('q'))
                @if ($results->isEmpty())
                    <x-empty-state icon="students" message="No active student matches that search." />
                @else
                    <div class="table-responsive">
                        <table class="table table-sies align-middle">
                            <thead><tr><th scope="col">Student ID</th><th scope="col">Name</th><th scope="col">Program</th><th scope="col"></th></tr></thead>
                            <tbody>
                                @foreach ($results as $result)
                                    <tr>
                                        <td class="fw-semibold text-nowrap">{{ $result->student_number }}</td>
                                        <td>{{ $result->full_name }}</td>
                                        <td class="text-nowrap">{{ $result->program->code }} · Year {{ $result->year_level }}</td>
                                        <td class="text-end"><a href="{{ route('enrollments.create', ['student' => $result->id]) }}" class="btn btn-outline-secondary btn-sm-sies">Choose</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            @endif
        </div>
    @else
        @if ($errors->has('enrollment'))
            <div class="alert alert-danger">
                <div class="fw-semibold mb-1">Nothing was saved:</div>
                <ul class="mb-0 ps-3">
                    @foreach ($errors->get('enrollment') as $message)<li>{{ $message }}</li>@endforeach
                </ul>
            </div>
        @endif
        @foreach (['class_ids', 'student_id'] as $field)
            @error($field)<div class="alert alert-danger">{{ $message }}</div>@enderror
        @endforeach

        @include('enrollments._steps', ['step' => 2])
        {{-- One slim strip: who is being enrolled, for which term, and how many units they already hold. --}}
        <div class="card-sies student-strip mb-3">
            <span class="avatar" aria-hidden="true">{{ strtoupper(substr($student->first_name, 0, 1) . substr($student->last_name, 0, 1)) }}</span>
            <div class="min-w-0">
                <div class="fw-bold text-navy">{{ $student->full_name }}</div>
                <div class="text-secondary small">{{ $student->student_number }} · {{ $student->block_section ?? ($student->program->code . ' · Year ' . $student->year_level) }}</div>
            </div>
            <div class="small student-strip-term">
                <div>{{ $term->name }} · {{ $term->academicYear->name }}</div>
                <div class="text-secondary">Units held: {{ \App\Support\Num::number($units) }} of {{ \App\Support\Num::number($maxUnits) }}</div>
            </div>
            <a href="{{ route('enrollments.create') }}" class="btn btn-outline-secondary btn-sm-sies">Change student</a>
        </div>

        <form method="POST" action="{{ route('enrollments.store') }}">
            @csrf
            <input type="hidden" name="student_id" value="{{ $student->id }}">

            <div class="card-sies">
                <div class="card-header-sies">
                    <h2 class="h6 fw-bold mb-0">Choose classes</h2>
                    @php
                        $blockCount = $rows->filter(fn ($r) => $r['block'] && ! $r['existing'] && count($r['problems']) === 0)->count();
                    @endphp
                    @if ($blockCount > 0)
                        {{-- A regular student: every class of their block in one click. --}}
                        <button type="button" class="btn btn-outline-secondary btn-sm-sies ms-auto" data-choose-block>
                            Choose all {{ $student->block_section }} classes ({{ $blockCount }})
                        </button>
                    @else
                        <span class="text-secondary small">Open classes this term</span>
                    @endif
                </div>

                @if ($rows->isEmpty())
                    <x-empty-state icon="classes" message="No open classes found." />
                @else
                    <div class="table-responsive" data-fit-viewport>
                        <table class="table table-sies align-middle">
                            <thead><tr><th scope="col" class="select-col"><span class="visually-hidden">Choose</span></th><th scope="col">Class</th><th scope="col">Teacher</th><th scope="col">Schedule</th><th scope="col">Units</th><th scope="col">Seats left</th></tr></thead>
                            <tbody>
                                @foreach ($rows as $row)
                                    @php
                                        $class = $row['class'];
                                        $blocked = $row['existing'] || count($row['problems']) > 0;
                                    @endphp
                                    <tr class="{{ $blocked ? 'text-secondary' : '' }}">
                                        <td class="select-col">
                                            @unless ($blocked)
                                                <input class="form-check-input" type="checkbox" name="class_ids[]" value="{{ $class->id }}"
                                                    id="class{{ $class->id }}" data-units="{{ (float) $class->subject->units }}" @if ($row['block']) data-block-class @endif @checked(is_array(old('class_ids')) && in_array($class->id, old('class_ids')))
                                                    aria-label="Choose {{ $class->class_code }}">
                                            @endunless
                                        </td>
                                        <td>
                                            <label for="class{{ $class->id }}" class="fw-semibold">{{ $class->class_code }}</label> <span class="small text-secondary">{{ $class->block_label }}</span>
                                            @if ($row['block'])<span class="badge badge-soft badge-soft-primary ms-1">Their block</span>@endif
                                            <div class="small">{{ $class->subject->code }} · {{ $class->subject->title }}</div>
                                            @if ($row['existing'])
                                                <div class="small mt-1">Already requested: <x-status-badge :value="$row['existing']->status" /></div>
                                            @endif
                                            @foreach ($row['problems'] as $problem)
                                                <div class="small text-danger">{{ $problem }}</div>
                                            @endforeach
                                        </td>
                                        <td class="small">{{ $class->teacher->name }}</td>
                                        <td class="small">{{ $class->scheduleSummary() }}</td>
                                        <td>{{ \App\Support\Num::number($class->subject->units) }}</td>
                                        <td>{{ max(0, $class->capacity - $class->seats_taken) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- Always in view, however long the class list: what is chosen so far, and the action. --}}
            <x-form-actions sticky class="mt-3" submit="Record as pending" :cancel="route('enrollments.index')">
                {{-- Enroll at once: requested, approved and enrolled in one step (asks first). --}}
                <button type="submit" name="enroll_now" value="1" class="btn btn-outline-secondary px-4" data-enroll-now>Enroll now</button>
                <x-slot:lead>
                    <span class="small" data-selection-summary data-held="{{ (float) $units }}" data-max="{{ (float) $maxUnits }}" aria-live="polite">
                        <strong data-selected-count>0</strong> classes chosen ·
                        <strong data-selected-units>0</strong> units
                        <span class="text-secondary">(term total <span data-total-units>{{ \App\Support\Num::number($units) }}</span> of {{ \App\Support\Num::number($maxUnits) }})</span>
                    </span>
                </x-slot:lead>
            </x-form-actions>
        </form>
        @push('scripts')
            <script>
                (() => {
                    document.querySelector('[data-choose-block]')?.addEventListener('click', (event) => {
                        const boxes = [...document.querySelectorAll('[data-block-class]')];
                        boxes.forEach((box) => { box.checked = true; });
                        boxes[0]?.form.dispatchEvent(new Event('change', { bubbles: true }));
                    });
                    let confirmed = false;
                    document.querySelector('[data-enroll-now]')?.addEventListener('click', async (event) => {
                        if (confirmed) return;
                        event.preventDefault();
                        const button = event.currentTarget;
                        const count = button.form.querySelectorAll('input[name="class_ids[]"]:checked').length;
                        if (count === 0) { button.form.requestSubmit(button); return; }
                        const ok = await window.siesConfirm({
                            title: `Enroll in ${count} ${count === 1 ? 'class' : 'classes'} now?`,
                            message: 'The classes are approved and enrolled at once (no pending step). The student is emailed their schedule.',
                            button: 'Enroll now',
                        });
                        if (!ok) return;
                        confirmed = true;
                        button.form.requestSubmit(button);
                    });
                })();
            </script>
        @endpush
    @endif
</x-app-layout>
