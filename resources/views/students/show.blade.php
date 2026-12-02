@php
    // Grades and enrollments are permanent school records: a student with them is never deleted from the Archive.
    $keptForGood = \App\Services\ArchivePurge::hasHistory($student);
    $details = [
        ['Program', $student->program->code . ' · ' . $student->program->name, true],
        ['Year level / type', 'Year ' . $student->year_level . ' · ' . ucfirst($student->student_type), false],
        ['Block section', $student->block_section ?? 'Not assigned', false],
        ['Gender', $student->gender, false],
        ['Date of birth', $student->birth_date->format('M j, Y'), false],
        ['Email', $student->email ?: '—', true],
        ['Contact number', $student->contact_number ?: '—', false],
        ['Previous school', $student->previous_school ?: '—', false],
        ['Address', $student->address ?: '—', true],
    ];
    $verified = $requirements->where('status', 'verified')->count();
@endphp
<x-app-layout :title="$student->full_name" :subtitle="$student->student_number . ' · ' . $student->program->name"
    :back="route('students.index')" back-label="Back to student records">
    @unless ($student->trashed())
        <x-slot:actions>
            <a href="{{ route('students.checklist', $student) }}" class="btn btn-outline-secondary" title="Progress through the program's curriculum">
                <x-icon name="layers" :size="16" /> Checklist
            </a>
            <a href="{{ route('students.personal-data', $student) }}" data-download class="btn btn-outline-secondary" title="Everything held about this student, for a data privacy request">
                <x-icon name="file" :size="16" /> Personal data (PDF)
            </a>
            {{-- Registration form (PDF) of a term with officially enrolled classes: one button, or a list when there are several terms. --}}
            @php
                $formTerms = $enrollments->where('status', 'enrolled')->map(fn ($e) => $e->classOffering->term)->unique('id')->sortByDesc('start_date')->values();
            @endphp
            @if ($formTerms->count() === 1)
                <a href="{{ route('students.registration-form', [$student, 'term' => $formTerms->first()->id]) }}" data-download class="btn btn-outline-secondary"
                   title="{{ $formTerms->first()->name }} · {{ $formTerms->first()->academicYear->name }}">
                    <x-icon name="download" :size="16" /> Registration form
                </a>
            @elseif ($formTerms->count() > 1)
                <div class="dropdown">
                    <button type="button" class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                        <x-icon name="download" :size="16" /> Registration form
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        @foreach ($formTerms as $formTerm)
                            <li><a class="dropdown-item" data-download href="{{ route('students.registration-form', [$student, 'term' => $formTerm->id]) }}">{{ $formTerm->name }} · {{ $formTerm->academicYear->name }}</a></li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <a href="{{ route('students.edit', $student) }}" data-dialog data-dialog-size="xl" class="btn btn-outline-secondary">Edit</a>
            @if ($student->status === 'active')
                <a href="{{ route('enrollments.create', ['student' => $student->id]) }}" data-dialog data-dialog-size="xl" class="btn btn-navy"><x-icon name="plus" :size="16" /> Add enrollment</a>
            @endif
            @if ($openClasses->isNotEmpty())
                {{-- Open classes are cancelled in the same step (one reason), instead of one by one first. --}}
                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancelClassesModal" data-archive="1">Archive</button>
            @else
                <button type="button" class="btn btn-outline-danger"
                    data-bs-toggle="modal" data-bs-target="#confirmModal"
                    data-confirm-title="Archive student?"
                    data-confirm-message="{{ $keptForGood ? $student->full_name . ' is hidden from lists. Their grades and enrollments are permanent school records, so the record is kept and can be restored at any time.' : $student->full_name . ' is hidden from lists. After ' . \App\Services\ArchivePurge::DAYS . ' days the record is deleted for good, with their documents and portal account. Restore it before then to keep it.' }}"
                    data-confirm-action="{{ route('students.archive', $student) }}"
                    data-confirm-method="DELETE" data-confirm-variant="danger"
                    data-confirm-button="Archive">Archive</button>
            @endif
        </x-slot:actions>
    @endunless

    @if (session('temp_password'))
        <div class="alert alert-warning d-flex flex-wrap align-items-center gap-3" role="alert">
            <div class="flex-grow-1">
                <div class="fw-semibold mb-1">Temporary password for {{ session('temp_for') }}</div>
                <div class="temp-password user-select-all" id="tempPassword">{{ session('temp_password') }}</div>
                <div class="small mt-2">Copy it now and give it to the student in person. It is shown only once, and they must choose a new password at their first sign-in.</div>
            </div>
            <button type="button" class="btn btn-outline-secondary btn-sm-sies" data-copy="#tempPassword">Copy</button>
        </div>
    @endif

    @if ($student->trashed())
        <div class="alert alert-secondary d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>This student is archived. The record is read-only. @if ($keptForGood) It is kept for good because it has grades and enrollments (permanent school records). @else It is deleted for good on <strong>{{ \App\Services\ArchivePurge::deletesOn($student->deleted_at)->format('M j, Y') }}</strong> ({{ \App\Services\ArchivePurge::daysLeft($student->deleted_at) }} days left) unless it is restored. @endif</span>
            <button type="button" class="btn btn-outline-success btn-sm-sies"
                data-bs-toggle="modal" data-bs-target="#confirmModal"
                data-confirm-title="Restore student?"
                data-confirm-message="{{ $student->full_name }} will appear in the student list again."
                data-confirm-action="{{ route('students.restore', $student) }}"
                data-confirm-button="Restore">Restore</button>
        </div>
    @endif

    <div class="row g-4">
        <div class="col-xl-4 col-lg-5">
            <div class="card-sies p-4 mb-4">
                <div class="profile-head">
                    @if ($student->photo_path)
                        <img src="{{ route('students.photo', $student) }}" alt="Photo of {{ $student->full_name }}" class="profile-avatar profile-photo">
                    @else
                        <div class="profile-avatar" aria-hidden="true">{{ strtoupper(substr($student->first_name, 0, 1) . substr($student->last_name, 0, 1)) }}</div>
                    @endif
                    <div class="min-w-0">
                        <h2 class="h5 fw-bold mb-1">{{ $student->full_name }}</h2>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="text-secondary small">{{ $student->student_number }}</span>
                            @if ($student->trashed()) <x-status-badge value="inactive" label="Archived" />
                            @else <x-status-badge :value="$student->status" />
                            @endif
                        </div>
                    </div>
                </div>
                @if ($student->pending_photo_path)
                    {{-- A photo the student submitted: approve it as the official ID photo, or reject it. --}}
                    <div class="photo-review mb-3">
                        <img src="{{ route('students.photo.pending', $student) }}" alt="Photo submitted by {{ $student->full_name }}" class="photo-review-img">
                        <div class="min-w-0">
                            <div class="fw-semibold small">New photo waiting for approval</div>
                            <div class="small text-secondary mb-2">Sent {{ $student->pending_photo_at?->format('M j, Y g:i A') }}. Check it is a clear, formal ID photo.</div>
                            <div class="d-flex gap-2">
                                <form method="POST" action="{{ route('students.photo.approve', $student) }}">@csrf<button class="btn btn-outline-success btn-sm-sies">Approve</button></form>
                                <button type="button" class="btn btn-quiet-danger btn-sm-sies"
                                    data-bs-toggle="modal" data-bs-target="#reasonModal"
                                    data-reason-title="Reject this photo?"
                                    data-reason-message="Tell {{ $student->first_name }} what to fix (for example: not a formal photo, face not clear). They get it by email and on their profile."
                                    data-reason-action="{{ route('students.photo.reject', $student) }}"
                                    data-reason-button="Reject photo">Reject</button>
                            </div>
                        </div>
                    </div>
                @endif
                <dl class="profile-details">
                    @foreach ($details as [$label, $value, $wide])
                        <div @class(['is-wide' => $wide])><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </div>

        </div>

        <div class="col-xl-8 col-lg-7">
            @php
                $tabs = [
                    'requirements' => ['Requirements', 'file', $verified . '/' . $requirements->count()],
                    'enrollments' => ['Enrollment history', 'clipboard', $enrollments->count()],
                    'guardians' => ['Guardians', 'students', $student->guardians->count()],
                    'fees' => ['Fees', 'wallet', ! $account ? '—' : ($account['balance'] > 0 ? \App\Support\Num::peso($account['balance']) : 'paid')],
                ];
                if (! $student->trashed()) {
                    $tabs['account'] = ['Portal account', 'key', $student->user ? ($student->user->is_active ? 'active' : 'off') : 'none'];
                }
                // After a change on another tab (e.g. crediting a subject), open that tab again.
                $openTab = session('tab') ?? request('tab') ?? ($errors->hasAny(['subject_id', 'school', 'note']) ? 'enrollments'
                    : ($errors->hasAny(['receipt_number', 'amount', 'paid_on', 'method', 'reference', 'label', 'adjust_amount']) ? 'fees' : 'requirements'));
                $openTab = isset($tabs[$openTab]) ? $openTab : 'requirements';
            @endphp
            <ul class="form-tabs" role="tablist" aria-label="Student record">
                @foreach ($tabs as $key => [$label, $icon, $count])
                    <li role="presentation">
                        <button type="button" role="tab" id="tab-{{ $key }}" data-bs-toggle="tab" data-bs-target="#pane-{{ $key }}"
                            aria-controls="pane-{{ $key }}" aria-selected="{{ $key === $openTab ? 'true' : 'false' }}" @class(['form-tab', 'active' => $key === $openTab])>
                            <x-icon :name="$icon" :size="16" /> {{ $label }} <span class="status-tab-count">{{ $count }}</span>
                        </button>
                    </li>
                @endforeach
            </ul>
            <div class="tab-content">
            <div @class(['tab-pane fade', 'show active' => $openTab === 'requirements']) id="pane-requirements" role="tabpanel" aria-labelledby="tab-requirements" tabindex="0">
                <div class="card-sies">
                    <div class="card-header-sies">
                        <h2 class="h6 fw-bold mb-0">Requirements</h2>
                        @if ($requirements->isNotEmpty())
                            <span class="small fw-semibold">{{ $verified }} of {{ $requirements->count() }} verified</span>
                        @endif
                    </div>
                    @if ($requirements->isEmpty())
                        <x-empty-state icon="file" message="No requirements are set up." />
                    @else
                        <div class="table-responsive">
                            <table class="table table-sies align-middle">
                                <thead><tr><th scope="col">Requirement</th><th scope="col">Status</th><th scope="col">Verified by</th>@unless ($student->trashed())<th scope="col" class="text-end">Actions</th>@endunless</tr></thead>
                                <tbody>
                                    @foreach ($requirements as $row)
                                        <tr>
                                            <td class="fw-semibold">{{ $row->requirement->name }}
                                                @unless ($row->requirement->is_required)<span class="text-secondary small fw-normal">(optional)</span>@endunless
                                            </td>
                                            <td>
                                                <x-status-badge :value="$row->status" />
                                                @if ($row->file_path)
                                                    @php $kind = \App\Http\Controllers\RequirementUploadController::viewKind($row); @endphp
                                                    @if ($kind)
                                                        {{-- Opens the scan in the viewer window (Download and Back inside). --}}
                                                        <button type="button" class="btn btn-link btn-sm p-0 ms-1 align-baseline small doc-open" data-bs-toggle="modal" data-bs-target="#docViewer"
                                                            data-doc-name="{{ $row->requirement->name }}" data-doc-file="{{ $row->file_name }}" data-doc-kind="{{ $kind }}"
                                                            data-doc-view="{{ route('requirements.view', $row) }}" data-doc-download="{{ route('requirements.file', $row) }}">
                                                            <x-icon name="file" :size="13" /> Open document
                                                        </button>
                                                    @else
                                                        <a href="{{ route('requirements.file', $row) }}" class="small ms-1">Download document</a>
                                                    @endif
                                                @endif
                                                @if ($row->isReturned())
                                                    <div class="small text-secondary mt-1">Returned {{ $row->returned_at->format('M j') }}{{ $row->returner ? ' by ' . $row->returner->name : '' }}: “{{ $row->returned_reason }}”</div>
                                                @endif
                                            </td>
                                            <td class="small text-secondary">
                                                @if ($row->verified_at && $row->verifier)
                                                    {{-- The name opens a small window with who verified it and when. --}}
                                                    <button type="button" class="btn btn-link p-0 align-baseline small fw-semibold text-decoration-none verifier-link"
                                                        data-bs-toggle="modal" data-bs-target="#verifierModal"
                                                        data-document="{{ $row->requirement->name }}"
                                                        data-name="{{ $row->verifier->name }}"
                                                        data-email="{{ $row->verifier->email }}"
                                                        data-role="{{ \App\Support\RoleLabel::for($row->verifier->role) }}{{ $row->verifier->admin_number ? ' · ' . $row->verifier->admin_number : '' }}"
                                                        data-when="{{ $row->verified_at->format('l, F j, Y \a\t g:i A') }}">{{ $row->verifier->name }}</button>
                                                    · {{ $row->verified_at->format('M j, Y') }}
                                                @elseif ($row->verified_at)
                                                    Staff · {{ $row->verified_at->format('M j, Y') }}
                                                @else — @endif
                                            </td>
                                            @unless ($student->trashed())
                                                <td class="text-end text-nowrap">
                                                    @php
                                                        $docName = $row->requirement->name;
                                                        $docActions = [
                                                            // On a verified document the same action takes a mistaken verification back:
                                                            // it says so ("Undo verify") instead of "Mark submitted".
                                                            'submitted' => $row->status === 'verified'
                                                                ? ['Undo verify', 'secondary', "Undo the verification of {$docName}?",
                                                                    "The document stays on file and goes back to Submitted, waiting to be checked again. {$student->first_name} is not asked to upload it again.", 'Undo verify']
                                                                : ['Mark submitted', 'secondary', "Mark {$docName} as submitted?",
                                                                    "Use this when {$student->first_name} handed in the paper copy at the office.", 'Mark submitted'],
                                                            'verified' => ['Verify', 'success', "Verify {$docName}?",
                                                                ($row->file_path ? 'Check the scan first (Open document). ' : '') . "Verified documents count toward enrollment approval, and {$student->first_name} can no longer replace it.", 'Verify'],
                                                        ];
                                                    @endphp
                                                    @foreach ($docActions as $status => [$label, $variant, $title, $message, $button])
                                                        @if ($row->status !== $status)
                                                            <button type="button" class="btn btn-outline-{{ $variant }} btn-sm-sies" data-bs-toggle="modal" data-bs-target="#confirmModal"
                                                                data-confirm-title="{{ $title }}" data-confirm-message="{{ $message }}"
                                                                data-confirm-action="{{ route('students.requirements.update', [$student, $row->requirement]) }}"
                                                                data-confirm-fields="{{ json_encode(['status' => $status]) }}"
                                                                data-confirm-button="{{ $button }}">{{ $label }}</button>
                                                        @endif
                                                    @endforeach
                                                    {{-- Sending a document back always asks for a reason, which the student is told. --}}
                                                    @if ($row->status !== 'pending' || $row->file_path)
                                                        <button type="button" class="btn btn-outline-danger btn-sm-sies" data-bs-toggle="modal" data-bs-target="#returnDocModal"
                                                            data-return-action="{{ route('students.requirements.return', [$student, $row->requirement]) }}"
                                                            data-return-name="{{ $row->requirement->name }}"
                                                            data-return-id="{{ $row->requirement->id }}"
                                                            data-return-has-file="{{ $row->file_path ? '1' : '0' }}">Return…</button>
                                                    @endif
                                                </td>
                                            @endunless
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
            <div @class(['tab-pane fade', 'show active' => $openTab === 'enrollments']) id="pane-enrollments" role="tabpanel" aria-labelledby="tab-enrollments" tabindex="0">
                <div class="card-sies">
                    @php
                        // Terms with officially enrolled classes: each has a Certificate of Registration.
                        $corTerms = $enrollments->where('status', 'enrolled')->map(fn ($e) => $e->classOffering->term)
                            ->unique('id')->sortByDesc('start_date')->values();
                    @endphp
                    <div class="card-header-sies">
                        <h2 class="h6 fw-bold mb-0">Enrollment history</h2>
                        @if ($openClasses->isNotEmpty())
                            {{-- Drops the whole term (leave of absence...) without archiving the record. --}}
                            <button type="button" class="btn btn-outline-danger btn-sm-sies ms-auto" data-bs-toggle="modal" data-bs-target="#cancelClassesModal" data-archive="0">
                                Cancel all open classes ({{ $openClasses->count() }})
                            </button>
                        @endif
                        @if ($enrollments->contains(fn ($e) => $e->status === 'enrolled' && $e->hasOfficialGrade()))
                            <a href="{{ route('students.grades-report', $student) }}" data-download class="btn btn-outline-secondary btn-sm-sies {{ $openClasses->isEmpty() ? 'ms-auto' : '' }}">
                                <x-icon name="file" :size="14" /> Report of grades
                            </a>
                        @endif
                        @if ($corTerms->isNotEmpty())
                            <div class="dropdown">
                                <button type="button" class="btn btn-outline-secondary btn-sm-sies dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false">
                                    <x-icon name="file" :size="14" /> Registration form
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li><h3 class="dropdown-header">Certificate of Registration (PDF)</h3></li>
                                    @foreach ($corTerms as $corTerm)
                                        <li><a class="dropdown-item" data-download href="{{ route('students.registration-form', [$student, 'term' => $corTerm->id]) }}">{{ $corTerm->name }} · {{ $corTerm->academicYear->name }}</a></li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </div>
                    @if ($enrollments->isEmpty())
                        <x-empty-state icon="clipboard" message="This student has not requested any class yet.">
                            @if (! $student->trashed() && $student->status === 'active')
                                <a href="{{ route('enrollments.create', ['student' => $student->id]) }}" data-dialog data-dialog-size="xl" class="btn btn-navy btn-sm-sies">Add enrollment</a>
                            @endif
                        </x-empty-state>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sies table-hover">
                                <thead><tr><th scope="col">Class</th><th scope="col">Subject</th><th scope="col">Term</th><th scope="col">Status</th><th scope="col">Grade</th></tr></thead>
                                <tbody>
                                    @foreach ($enrollments as $enrollment)
                                        <tr>
                                            <td class="fw-semibold"><a href="{{ route('classes.show', $enrollment->classOffering) }}">{{ $enrollment->classOffering->class_code }}</a></td>
                                            <td>{{ $enrollment->classOffering->subject->code }} · {{ $enrollment->classOffering->subject->title }}</td>
                                            <td>{{ $enrollment->classOffering->term->name }} · {{ $enrollment->classOffering->term->academicYear->name }}</td>
                                            <td>
                                                <x-status-badge :value="$enrollment->status" />
                                                @if ($enrollment->status_reason)<div class="text-secondary small">{{ $enrollment->status_reason }}</div>@endif
                                                @if ($drop = $dropReports->get($enrollment->id))
                                                    {{-- A teacher reported the student as dropping: the registrar decides on the Drop Reports page. --}}
                                                    <div class="small mt-1">
                                                        <x-status-badge value="pending" label="Drop reported" />
                                                        <span class="text-secondary">by {{ $drop->reporter->name }}: {{ $drop->summary() }}</span>
                                                        <a href="{{ route('drop-reports.index') }}" class="fw-semibold text-decoration-none ms-1">Decide →</a>
                                                    </div>
                                                @endif
                                            </td>
                                            {{-- Official grade once the registrar approved the class's grades; otherwise where it stands. --}}
                                            <td class="text-nowrap">
                                                @php($sheetStatus = $enrollment->classOffering->gradeSheet?->status)
                                                @if ($enrollment->status !== 'enrolled')
                                                    <span class="text-secondary">—</span>
                                                @elseif ($sheetStatus === 'approved' && $enrollment->grade)
                                                    <span class="fw-bold">{{ $enrollment->grade->mark() }}</span>
                                                    <span class="small {{ $enrollment->grade->passed() ? 'text-success' : 'text-danger' }}">{{ $enrollment->grade->remark() }}</span>
                                                @elseif ($sheetStatus === 'submitted')
                                                    <span class="small text-secondary">Awaiting approval</span>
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

                {{-- Credited subjects (transferees): passed at another school; they count as completed for prerequisites. --}}
                <div class="card-sies mt-3" id="credited-subjects">
                    <div class="card-header-sies">
                        <div>
                            <h2 class="h6 fw-bold mb-0">Credited subjects</h2>
                            <span class="small text-secondary">Passed at another school. They count as completed for prerequisites.</span>
                        </div>
                        @unless ($student->trashed())
                            <button type="button" class="btn btn-outline-secondary btn-sm-sies" data-bs-toggle="collapse" data-bs-target="#creditForm"
                                aria-expanded="{{ $errors->hasAny(['subject_id', 'school', 'note']) ? 'true' : 'false' }}" aria-controls="creditForm">
                                <x-icon name="plus" :size="14" /> Credit a subject
                            </button>
                        @endunless
                    </div>
                    @unless ($student->trashed())
                        <div class="collapse {{ $errors->hasAny(['subject_id', 'school', 'note']) ? 'show' : '' }}" id="creditForm">
                            <form method="POST" action="{{ route('students.credits.store', $student) }}" class="credit-form" novalidate>
                                @csrf
                                <div class="row g-2 align-items-start">
                                    <div class="col-md-4">
                                        <label for="creditSubject" class="form-label small fw-semibold">Subject <span class="text-danger">*</span></label>
                                        <select id="creditSubject" name="subject_id" class="form-select @error('subject_id') is-invalid @enderror">
                                            <option value="">Choose a subject</option>
                                            @foreach ($creditOptions as $option)
                                                @unless ($credits->contains('subject_id', $option->id))
                                                    <option value="{{ $option->id }}" @selected((string) old('subject_id') === (string) $option->id)>{{ $option->code }} · {{ $option->title }}</option>
                                                @endunless
                                            @endforeach
                                        </select>
                                        @error('subject_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-md-4">
                                        <label for="creditSchool" class="form-label small fw-semibold">Taken at (school) <span class="text-danger">*</span></label>
                                        <input id="creditSchool" name="school" maxlength="150" value="{{ old('school', $student->previous_school) }}" class="form-control @error('school') is-invalid @enderror" placeholder="e.g. Sample State University">
                                        @error('school')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </div>
                                    <div class="col-md-4">
                                        <label for="creditNote" class="form-label small fw-semibold">Note <span class="text-secondary fw-normal">(optional)</span></label>
                                        <input id="creditNote" name="note" maxlength="255" value="{{ old('note') }}" class="form-control" placeholder="e.g. Grade 1.75, TOR checked">
                                    </div>
                                </div>
                                <div class="d-flex justify-content-end gap-2 mt-2">
                                    <button type="button" class="btn btn-outline-secondary btn-sm-sies" data-bs-toggle="collapse" data-bs-target="#creditForm">Cancel</button>
                                    <button class="btn btn-navy btn-sm-sies">Credit subject</button>
                                </div>
                            </form>
                        </div>
                    @endunless
                    @if ($credits->isEmpty())
                        <div class="px-3 py-3 small text-secondary">No credited subjects.{{ $student->student_type === 'transferee' ? ' Add the subjects this transferee already passed.' : '' }}</div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sies align-middle mb-0">
                                <thead><tr><th scope="col">Subject</th><th scope="col">Taken at</th><th scope="col">Credited</th>@unless ($student->trashed())<th scope="col" class="text-end"><span class="visually-hidden">Actions</span></th>@endunless</tr></thead>
                                <tbody>
                                    @foreach ($credits as $credit)
                                        <tr>
                                            <td><span class="fw-semibold">{{ $credit->subject->code }}</span> · {{ $credit->subject->title }}
                                                @if ($credit->note)<div class="small text-secondary">{{ $credit->note }}</div>@endif
                                            </td>
                                            <td>{{ $credit->school }}</td>
                                            <td class="small text-secondary">{{ $credit->created_at->format('M j, Y') }}{{ $credit->creditor ? ' · ' . $credit->creditor->name : '' }}</td>
                                            @unless ($student->trashed())
                                                <td class="text-end">
                                                    <button type="button" class="btn btn-quiet-danger btn-sm-sies" data-bs-toggle="modal" data-bs-target="#confirmModal"
                                                        data-confirm-title="Remove the credit for {{ $credit->subject->code }}?"
                                                        data-confirm-message="{{ $student->first_name }} will need to take {{ $credit->subject->code }} here before any subject that requires it."
                                                        data-confirm-action="{{ route('students.credits.destroy', [$student, $credit]) }}"
                                                        data-confirm-method="DELETE" data-confirm-variant="danger" data-confirm-button="Remove">Remove</button>
                                                </td>
                                            @endunless
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
            <div class="tab-pane fade" id="pane-guardians" role="tabpanel" aria-labelledby="tab-guardians" tabindex="0">
                <div class="card-sies">
                    <div class="card-header-sies"><h2 class="h6 fw-bold mb-0">Parents / guardians</h2></div>
                    @if ($student->guardians->isEmpty())
                        <x-empty-state icon="students" message="No guardian recorded." />
                    @else
                        <div class="table-responsive">
                            <table class="table table-sies">
                                <thead><tr><th scope="col">Name</th><th scope="col">Relationship</th><th scope="col">Contact</th><th scope="col">Emergency</th></tr></thead>
                                <tbody>
                                    @foreach ($student->guardians->sortByDesc('is_emergency_contact') as $guardian)
                                        <tr>
                                            <td class="fw-semibold">{{ $guardian->full_name }}</td>
                                            <td>{{ $guardian->relationship }}</td>
                                            <td>{{ $guardian->contact_number }}</td>
                                            <td>@if ($guardian->is_emergency_contact)<x-status-badge value="current" label="Emergency" />@else — @endif</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
            <div @class(['tab-pane fade', 'show active' => $openTab === 'fees']) id="pane-fees" role="tabpanel" aria-labelledby="tab-fees" tabindex="0">
                @include('students._fees')
            </div>
            @unless ($student->trashed())
            <div class="tab-pane fade" id="pane-account" role="tabpanel" aria-labelledby="tab-account" tabindex="0">
                    <section class="card-sies p-4" aria-labelledby="account-heading">
                        <div class="section-head mb-3">
                            <span class="section-icon" aria-hidden="true"><x-icon name="key" :size="18" /></span>
                            <div>
                                <h2 class="section-title" id="account-heading">Portal account</h2>
                                <p class="section-help">Lets the student see their own classes, schedule and attendance.</p>
                            </div>
                        </div>
                        @if ($student->user)
                            <dl class="profile-details mb-3">
                                <div class="is-wide"><dt>Sign-in email</dt><dd>{{ $student->user->email }}</dd></div>
                                <div class="is-wide"><dt>Status</dt>
                                    <dd>
                                        <x-status-badge :value="$student->user->is_active ? 'active' : 'inactive'" />
                                        @if ($student->user->must_change_password)<div class="text-secondary small mt-1">Has not chosen their own password yet.</div>@endif
                                    </dd>
                                </div>
                            </dl>
                            <div class="d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-outline-secondary btn-sm-sies"
                                    data-bs-toggle="modal" data-bs-target="#confirmModal"
                                    data-confirm-title="Reset password?"
                                    data-confirm-message="A new temporary password is created. The student is signed out everywhere and must choose a new password."
                                    data-confirm-action="{{ route('students.account.reset', $student) }}"
                                    data-confirm-button="Reset password">Reset password</button>
                                <button type="button" class="btn btn-outline-{{ $student->user->is_active ? 'danger' : 'success' }} btn-sm-sies"
                                    data-bs-toggle="modal" data-bs-target="#confirmModal"
                                    data-confirm-title="{{ $student->user->is_active ? 'Deactivate account?' : 'Activate account?' }}"
                                    data-confirm-message="{{ $student->user->is_active ? 'The student can no longer sign in.' : 'The student can sign in again.' }}"
                                    data-confirm-action="{{ route('students.account.status', $student) }}"
                                    data-confirm-button="{{ $student->user->is_active ? 'Deactivate' : 'Activate' }}"
                                    @if ($student->user->is_active) data-confirm-variant="danger" @endif>{{ $student->user->is_active ? 'Deactivate' : 'Activate' }}</button>
                            </div>
                        @else
                            <p class="small text-secondary">No sign-in account yet.</p>
                            <form method="POST" action="{{ route('students.account.store', $student) }}" novalidate>
                                @csrf
                                <x-field name="email" type="email" label="Sign-in email" :value="old('email', $student->email)" required />
                                <button type="submit" class="btn btn-navy btn-sm-sies">Create account</button>
                            </form>
                        @endif
                    </section>
            </div>
            @endunless
            </div>
        </div>
    </div>

    <x-reason-modal />

    {{-- Document viewer: the student's scan (PDF or photo) shown here, with Download and Back. --}}
    <div class="modal fade" id="docViewer" tabindex="-1" aria-labelledby="docViewerTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-xl modal-fullscreen-sm-down">
            <div class="modal-content">
                <div class="modal-header">
                    <div class="min-w-0">
                        <h2 class="modal-title h5 fw-bold" id="docViewerTitle" data-doc-title>Document</h2>
                        <div class="small text-secondary text-truncate" data-doc-filename></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body doc-viewer-body">
                    <div class="doc-viewer-loading small text-secondary" data-doc-loading>Opening the document…</div>
                    <iframe class="doc-viewer-frame" title="Submitted document" data-doc-frame hidden></iframe>
                    <img class="doc-viewer-image" alt="Submitted document" data-doc-image hidden>
                    <div class="small text-secondary mt-2 d-none d-sm-block">Check that every part is readable before you verify it.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">← Back</button>
                    <a href="#" class="btn btn-navy px-4" data-doc-download data-download><x-icon name="download" :size="16" /> Download</a>
                </div>
            </div>
        </div>
    </div>

    {{-- Return a document to the student: confirm, and say why (the student sees the reason and gets an email). --}}
    <div class="modal fade" id="returnDocModal" tabindex="-1" aria-labelledby="returnDocTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="" class="modal-content" novalidate data-return-form>
                @csrf
                <input type="hidden" name="_requirement" value="{{ old('_requirement') }}" data-return-id>
                <div class="modal-header">
                    <div>
                        <h2 class="modal-title h5 fw-bold" id="returnDocTitle">Return this document?</h2>
                        <div class="small text-secondary" data-return-name></div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning py-2 small mb-3">
                        It goes back to <strong>Pending</strong> for {{ $student->first_name }}<span data-return-file-note>, and the uploaded scan is deleted</span>.
                        {{ $student->first_name }} will need to hand it in again.
                    </div>
                    <label for="returnReason" class="form-label fw-semibold small">Message to {{ $student->first_name }} <span class="text-danger">*</span></label>
                    <textarea id="returnReason" name="reason" rows="4" maxlength="500" class="form-control @error('reason') is-invalid @enderror"
                        placeholder="e.g. The scan is blurry and the birth date cannot be read. Please upload a clearer copy.">{{ old('reason') }}</textarea>
                    <div class="invalid-feedback" data-return-error>{{ $errors->first('reason') ?: 'Tell the student why the document is being returned.' }}</div>
                    <div class="form-text d-flex justify-content-between">
                        <span>Shown on {{ $student->first_name }}'s profile and sent by email. Also saved in the audit log.</span>
                        <span data-return-count>0 / 500</span>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger px-4">Return document</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Cancel all open classes in one step (one reason), with or without archiving the record. --}}
    @if ($openClasses->isNotEmpty())
        @php($openCount = $openClasses->count())
        <x-modal id="cancelClassesModal" title="Cancel all open classes?">
            <form method="POST" action="{{ route('students.cancel-open-classes', $student) }}" novalidate>
                @csrf
                <input type="hidden" name="archive" value="{{ old('archive', 0) }}" data-cancel-archive>
                <div class="modal-body">
                    <p class="mb-2">{{ $student->full_name }} has {{ $openCount }} open {{ \Illuminate\Support\Str::plural('class', $openCount) }}:</p>
                    <ul class="list-unstyled small mb-3 open-classes">
                        @foreach ($openClasses as $enrollment)
                            <li class="d-flex justify-content-between gap-2 py-1">
                                <span><strong>{{ $enrollment->classOffering->subject->code }}</strong> · {{ $enrollment->classOffering->subject->title }}
                                    <span class="text-secondary">({{ $enrollment->classOffering->term->name }})</span></span>
                                <x-status-badge :value="$enrollment->status" />
                            </li>
                        @endforeach
                    </ul>
                    <p class="small text-secondary">Enrolled classes become <strong>dropped</strong> (attendance until today is kept); pending and approved requests are <strong>cancelled</strong>. Seats are freed and {{ $student->first_name }} gets one email listing them.</p>
                    <p class="small text-secondary d-none" data-archive-note>The record is then archived. Their grades and enrollments are permanent school records, so it is kept and can be restored at any time.</p>
                    <x-field name="cancel_reason" type="textarea" label="Reason (for all of them)" required maxlength="255" placeholder="e.g. Transferred to another school" />
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Back</button>
                    <button type="submit" class="btn btn-danger px-4" data-cancel-submit
                        data-label-archive="Cancel {{ $openCount }} {{ \Illuminate\Support\Str::plural('class', $openCount) }} and archive"
                        data-label-only="Cancel {{ $openCount }} {{ \Illuminate\Support\Str::plural('class', $openCount) }}">Cancel {{ $openCount }} {{ \Illuminate\Support\Str::plural('class', $openCount) }}</button>
                </div>
            </form>
        </x-modal>
    @endif

    {{-- Who verified a document: opened from the name in the Verified by column. --}}
    <x-modal id="verifierModal" title="Verified by">
        <div class="modal-body">
            <dl class="verifier-details mb-0">
                <dt>Name</dt><dd data-verifier="name"></dd>
                <dt>Email</dt><dd><a href="#" data-verifier="email"></a></dd>
                <dt>Role</dt><dd data-verifier="role"></dd>
                <dt>Document</dt><dd data-verifier="document"></dd>
                <dt>Verified on</dt><dd data-verifier="when"></dd>
            </dl>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-navy px-4" data-bs-dismiss="modal">Close</button>
        </div>
    </x-modal>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                // Cancel all open classes: the Archive button also archives; "Cancel all open classes" does not.
                const cancelModal = document.getElementById('cancelClassesModal');
                const setArchive = (archive) => {
                    cancelModal.querySelector('[data-cancel-archive]').value = archive ? 1 : 0;
                    const submit = cancelModal.querySelector('[data-cancel-submit]');
                    submit.textContent = archive ? submit.dataset.labelArchive : submit.dataset.labelOnly;
                    cancelModal.querySelector('.modal-title').textContent = archive ? 'Archive this student?' : 'Cancel all open classes?';
                    cancelModal.querySelector('[data-archive-note]').classList.toggle('d-none', ! archive);
                };
                cancelModal?.addEventListener('show.bs.modal', (event) => {
                    if (event.relatedTarget) setArchive(event.relatedTarget.dataset.archive === '1');
                });
                @if ($errors->has('cancel_reason') && $openClasses->isNotEmpty())
                    setArchive(@json((bool) old('archive')));
                    bootstrap.Modal.getOrCreateInstance(cancelModal).show();
                @endif

                // Verified by: fill the window with the clicked name's details.
                document.getElementById('verifierModal')?.addEventListener('show.bs.modal', (event) => {
                    const data = event.relatedTarget?.dataset ?? {};
                    event.target.querySelectorAll('[data-verifier]').forEach((el) => { el.textContent = data[el.dataset.verifier] || '—'; });
                    event.target.querySelector('[data-verifier="email"]').href = data.email ? 'mailto:' + data.email : '#';
                });

                // Document viewer: load the clicked scan; empty it again on close (nothing keeps loading behind).
                const viewer = document.getElementById('docViewer');
                const frame = viewer.querySelector('[data-doc-frame]');
                const image = viewer.querySelector('[data-doc-image]');
                const loading = viewer.querySelector('[data-doc-loading]');
                const loaded = () => { loading.hidden = true; };
                frame.addEventListener('load', loaded);
                image.addEventListener('load', loaded);
                image.addEventListener('error', () => { loading.hidden = false; loading.textContent = 'The document could not be shown. Use Download to open it.'; });
                viewer.addEventListener('show.bs.modal', (event) => {
                    const button = event.relatedTarget;
                    if (!button) return;
                    viewer.querySelector('[data-doc-title]').textContent = button.dataset.docName;
                    viewer.querySelector('[data-doc-filename]').textContent = button.dataset.docFile || '';
                    viewer.querySelector('[data-doc-download]').href = button.dataset.docDownload;
                    loading.hidden = false;
                    loading.textContent = 'Opening the document…';
                    const isPdf = button.dataset.docKind === 'pdf';
                    frame.hidden = !isPdf;
                    image.hidden = isPdf;
                    // PDFs open fitted to the width, without the browser's page-thumbnail panel.
                    if (isPdf) { frame.src = button.dataset.docView + '#navpanes=0&view=FitH'; } else { image.src = button.dataset.docView; }
                });
                viewer.addEventListener('hidden.bs.modal', () => { frame.src = 'about:blank'; image.removeAttribute('src'); });

                const modal = document.getElementById('returnDocModal');
                const form = modal.querySelector('[data-return-form]');
                const reason = modal.querySelector('#returnReason');
                const count = modal.querySelector('[data-return-count]');
                const setCount = () => { count.textContent = `${reason.value.length} / 500`; };
                reason.addEventListener('input', () => { setCount(); if (reason.value.trim().length >= 5) reason.classList.remove('is-invalid'); });

                modal.addEventListener('show.bs.modal', (event) => {
                    const button = event.relatedTarget;
                    if (!button) return;   // reopened after a server error: keep what was typed
                    form.action = button.dataset.returnAction;
                    modal.querySelector('[data-return-name]').textContent = button.dataset.returnName;
                    modal.querySelector('[data-return-id]').value = button.dataset.returnId;
                    modal.querySelector('[data-return-file-note]').hidden = button.dataset.returnHasFile !== '1';
                    reason.value = '';
                    reason.classList.remove('is-invalid');
                    setCount();
                });
                modal.addEventListener('shown.bs.modal', () => reason.focus());

                // No reason, no return: the window stays open and says so.
                form.addEventListener('submit', (event) => {
                    if (reason.value.trim().length >= 5) return;
                    event.preventDefault();
                    event.stopImmediatePropagation();
                    modal.querySelector('[data-return-error]').textContent = reason.value.trim() === ''
                        ? 'Tell the student why the document is being returned.'
                        : 'Write a reason of at least 5 characters.';
                    reason.classList.add('is-invalid');
                    reason.focus();
                }, true);

                @if ($errors->has('reason') && ($reopen = $requirements->firstWhere('requirement.id', (int) old('_requirement'))))
                    form.action = @json(route('students.requirements.return', [$student, $reopen->requirement]));
                    modal.querySelector('[data-return-name]').textContent = @json($reopen->requirement->name);
                    modal.querySelector('[data-return-file-note]').hidden = {{ $reopen->file_path ? 'false' : 'true' }};
                    setCount();
                    bootstrap.Modal.getOrCreateInstance(modal).show();
                @endif
            });
        </script>
    @endpush
</x-app-layout>
