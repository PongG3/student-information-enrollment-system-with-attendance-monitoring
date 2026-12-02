<?php

namespace App\Http\Controllers;

use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Requirement;
use App\Models\Student;
use App\Models\StudentRequirement;
use App\Services\StudentNumberGenerator;
use App\Notifications\Notice;
use App\Support\AuditLogger;
use App\Support\Notify;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Support\Like;

class StudentController extends Controller
{
    private const NAME_RULE = "regex:/^[\\pL\\s\\-\\.'’]+$/u";
    private const GUARDIAN_ROWS = 2;

    public function index(Request $request)
    {
        $students = $this->filtered($request)->paginate(15)->withQueryString();

        return view('students.index', [
            'students' => $students,
            'programs' => Program::orderBy('code')->get(),
            'sections' => Student::withTrashed()->whereNotNull('section')->distinct()->orderBy('section')->pluck('section'),
            'archived' => $request->boolean('archived'),
        ]);
    }

    public function export(Request $request)
    {
        $query = $this->filtered($request)->with('guardians');
        $total = (clone $query)->count();

        AuditLogger::log('student.exported', null, "Exported the student list ({$total} records)");

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // lets Excel read accents correctly

            fputcsv($out, [
                'Student ID', 'Last name', 'First name', 'Middle name', 'Suffix', 'Gender', 'Birth date',
                'Program', 'Year level', 'Section', 'Type', 'Status', 'Email', 'Contact number', 'Address',
                'Previous school', 'Guardian', 'Guardian relationship', 'Guardian contact', 'Emergency contact',
            ]);

            $query->chunk(200, function ($students) use ($out) {
                foreach ($students as $student) {
                    $guardian = $student->guardians->sortByDesc('is_emergency_contact')->first();

                    fputcsv($out, array_map([$this, 'csvSafe'], [
                        $student->student_number, $student->last_name, $student->first_name, $student->middle_name,
                        $student->suffix, $student->gender, $student->birth_date->toDateString(),
                        $student->program->code, $student->year_level, $student->section, $student->student_type, $student->status,
                        $student->email, $student->contact_number, $student->address, $student->previous_school,
                        $guardian?->full_name, $guardian?->relationship, $guardian?->contact_number,
                        $guardian?->is_emergency_contact ? 'Yes' : 'No',
                    ]));
                }
            });

            fclose($out);
        }, 'students-' . now()->format('Ymd-His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function create()
    {
        return view('students.form', $this->formData(new Student(['year_level' => 1, 'student_type' => 'new', 'status' => 'active']), []));
    }

    public function store(Request $request)
    {
        [$data, $guardians] = $this->validated($request);

        $student = DB::transaction(function () use ($request, $data, $guardians) {
            $data['student_number'] = StudentNumberGenerator::next();
            $data['status'] = Student::STATUS_ACTIVE;

            if ($request->hasFile('photo')) {
                $data['photo_path'] = $request->file('photo')->store('student-photos', 'local');
            }

            $student = Student::create($data);
            $student->guardians()->createMany($guardians);

            foreach (Requirement::where('is_active', true)->get() as $requirement) {
                StudentRequirement::firstOrCreate(['student_id' => $student->id, 'requirement_id' => $requirement->id]);
            }

            return $student;
        });

        AuditLogger::log('student.created', $student, "Registered student {$student->student_number} ({$student->full_name})");

        return redirect()->route('students.show', $student)->with('success', "Student registered with ID {$student->student_number}.");
    }

    public function show(Student $student)
    {
        $student->load(['program', 'guardians']);

        if (! $student->trashed()) {
            foreach (Requirement::where('is_active', true)->get() as $requirement) {
                StudentRequirement::firstOrCreate(['student_id' => $student->id, 'requirement_id' => $requirement->id]);
            }
        }

        // Fees: one term at a time (the newest with fees or payments, or the one picked on the Fees tab).
        $feeTerms = \App\Services\Assessment::termsFor($student);
        $feeTerm = $feeTerms->firstWhere('id', request()->integer('fee_term')) ?? $feeTerms->first();

        return view('students.show', [
            'student' => $student,
            'feeTerms' => $feeTerms,
            'account' => $feeTerm ? \App\Services\Assessment::for($student, $feeTerm) : null,
            'requirements' => StudentRequirement::with(['requirement', 'verifier'])
                ->where('student_id', $student->id)->get()
                ->sortBy(fn ($row) => $row->requirement->name),
            'enrollments' => $student->enrollments()->with(['classOffering.subject', 'classOffering.term.academicYear', 'classOffering.gradeSheet', 'grade'])->latest()->get(),
            'credits' => $student->creditedSubjects()->with(['subject', 'creditor'])->get()->sortBy(fn ($c) => $c->subject->code)->values(),
            'creditOptions' => \App\Models\Subject::where('is_active', true)->orderBy('code')->get(['id', 'code', 'title']),
            // Classes still open (they are cancelled together from the Archive window or "Cancel all open classes").
            'openClasses' => $student->trashed() ? collect() : \App\Services\EnrollmentWorkflow::openFor($student),
            // Teachers' drop reports still waiting, by enrollment.
            'dropReports' => \App\Models\DropReport::waiting()->with('reporter')
                ->whereHas('enrollment', fn ($e) => $e->where('student_id', $student->id))->get()->keyBy('enrollment_id'),
        ]);
    }

    public function edit(Student $student)
    {
        $student->load('guardians');

        $rows = $student->guardians->sortByDesc('is_emergency_contact')->values()->map(fn ($g) => [
            'full_name' => $g->full_name, 'relationship' => $g->relationship, 'contact_number' => $g->contact_number,
            'address' => $g->address, 'email' => $g->email, 'is_emergency_contact' => $g->is_emergency_contact,
        ])->all();

        return view('students.form', $this->formData($student, $rows));
    }

    public function update(Request $request, Student $student)
    {
        [$data, $guardians] = $this->validated($request, $student);

        $old = $student->only(['first_name', 'middle_name', 'last_name', 'suffix', 'gender', 'birth_date', 'program_id', 'year_level', 'section', 'student_type', 'status']);
        $oldPhoto = $student->photo_path;

        DB::transaction(function () use ($request, $student, $data, $guardians) {
            if ($request->hasFile('photo')) {
                $data['photo_path'] = $request->file('photo')->store('student-photos', 'local');
            }

            $student->update($data);
            $student->guardians()->delete();
            $student->guardians()->createMany($guardians);

            // One email per student: the record's email is also the portal sign-in email.
            if ($student->user_id && ! empty($data['email'])) {
                \App\Support\StudentEmail::sync($student->fresh('user'), $data['email']);
            }
        });

        if ($request->hasFile('photo') && $oldPhoto) {
            Storage::disk('local')->delete($oldPhoto);
        }

        AuditLogger::log('student.updated', $student, "Updated student {$student->student_number}", $old, collect($data)->except('photo_path')->all());

        return redirect()->route('students.show', $student)->with('success', 'Student record updated.');
    }

    /**
     * Cancel all of the student's open classes with one reason, and archive the record too when asked ("Cancel N
     * classes and archive"). Used when a student leaves the school or drops the whole term.
     */
    public function cancelOpenClasses(Request $request, Student $student)
    {
        $data = $request->validate([
            'cancel_reason' => ['required', 'string', 'min:5', 'max:255'],
            'archive' => ['nullable', 'boolean'],
        ], [
            'cancel_reason.required' => 'Give the reason the classes are cancelled.',
            'cancel_reason.min' => 'Give the reason in at least 5 characters.',
        ]);

        try {
            $cancelled = \App\Services\EnrollmentWorkflow::cancelAll($student, $request->user(), trim($data['cancel_reason']));
        } catch (\App\Exceptions\EnrollmentRuleException $e) {
            return back()->withErrors(['cancel_reason' => $e->messages])->withInput();
        }

        $done = trans_choice('{0} There were no open classes.|{1} 1 class cancelled.|[2,*] :count classes cancelled.', $cancelled->count());

        if ($request->boolean('archive')) {
            return $this->archive($student, $done . ' ');
        }

        return redirect()->route('students.show', $student)->with('success', $done . ' ' . $student->first_name . ' was emailed the list.');
    }

    public function archive(Student $student, string $before = '')
    {
        if (\App\Services\EnrollmentWorkflow::openFor($student)->isNotEmpty()) {
            return back()->with('error', 'This student still has open classes. Use "Cancel all and archive" in the Archive window.');
        }

        $student->forceFill(['archived_by' => auth()->id()])->save();
        $student->delete();

        AuditLogger::log('student.archived', $student, "Archived student {$student->student_number} ({$student->full_name})");

        return redirect()->route('students.index')->with('success', $before . (\App\Services\ArchivePurge::hasHistory($student)
            ? 'Student archived. Their grades and enrollments are kept, and you can restore them from the Archive.'
            : 'Student archived. It is deleted for good after ' . \App\Services\ArchivePurge::DAYS . ' days unless you restore it from the Archive.'));
    }

    public function restore(Student $student)
    {
        $student->restoreFromArchive();

        return redirect()->route('students.show', $student)->with('success', 'Student restored.');
    }

    /** Photos live on the private disk and are served only to staff. */
    public function photo(Student $student)
    {
        abort_unless($student->photo_path && Storage::disk('local')->exists($student->photo_path), 404);

        return Storage::disk('local')->response($student->photo_path, null, ['Cache-Control' => 'private, max-age=3600']);
    }

    /** The photo a student submitted, waiting for approval. */
    public function pendingPhoto(Student $student)
    {
        abort_unless($student->pending_photo_path && Storage::disk('local')->exists($student->pending_photo_path), 404);

        return Storage::disk('local')->response($student->pending_photo_path, null, ['Cache-Control' => 'private, no-store']);
    }

    /** Approve: the submitted photo becomes the official one (the old one is deleted). */
    public function approvePhoto(Student $student)
    {
        abort_unless($student->pending_photo_path, 404);
        $old = $student->photo_path;

        $student->update(['photo_path' => $student->pending_photo_path, 'pending_photo_path' => null, 'pending_photo_at' => null]);
        if ($old) {
            Storage::disk('local')->delete($old);
        }
        AuditLogger::log('student.photo_approved', $student, "Approved the new photo of {$student->full_name}");

        return back()->with('success', 'Photo approved. It is now the official photo.');
    }

    /** Reject: the submitted photo is deleted; the official one stays. */
    public function rejectPhoto(Request $request, Student $student)
    {
        abort_unless($student->pending_photo_path, 404);
        $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        $reason = trim((string) $request->input('reason')) ?: null;

        Storage::disk('local')->delete($student->pending_photo_path);
        $student->update([
            'pending_photo_path' => null, 'pending_photo_at' => null,
            'photo_rejected_reason' => $reason, 'photo_rejected_at' => now(),
        ]);
        AuditLogger::log('student.photo_rejected', $student, "Rejected the photo {$student->full_name} submitted" . ($reason ? ": {$reason}" : ''));

        Notify::student($student, new Notice(
            'Your photo was not approved',
            array_filter([
                'The registrar did not approve the profile photo you sent.',
                $reason ? "Reason: {$reason}" : null,
                'You can send another one from My Profile: a recent, formal photo with your face clearly visible.',
            ]),
            'Open My Profile', route('student.profile'),
        ));

        return back()->with('success', 'Photo rejected. The student is told why and can send another.');
    }

    private function filtered(Request $request): Builder
    {
        return Student::query()
            ->with('program')
            ->when($request->boolean('archived'), fn ($q) => $q->onlyTrashed())
            ->when($request->filled('search'), function ($query) use ($request) {
                // Every word must match the number, a name, or the email.
                foreach (preg_split('/\s+/', trim((string) $request->input('search'))) as $word) {
                    $like = Like::contains($word);
                    $query->where(fn ($w) => $w->where('student_number', 'like', $like)
                        ->orWhere('first_name', 'like', $like)
                        ->orWhere('middle_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhere('email', 'like', $like));
                }
            })
            ->when($request->filled('program'), fn ($q) => $q->where('program_id', (int) $request->input('program')))
            ->when($request->filled('year_level'), fn ($q) => $q->where('year_level', (int) $request->input('year_level')))
            ->when($request->filled('section'), fn ($q) => $q->where('section', mb_strtoupper((string) $request->input('section'))))
            ->when($request->filled('status'), fn ($q) => $q->where('status', (string) $request->input('status')))
            ->when($request->filled('type'), fn ($q) => $q->where('student_type', (string) $request->input('type')))
            ->orderBy('last_name')
            ->orderBy('first_name');
    }

    private function formData(Student $student, array $guardianRows): array
    {
        $rows = [];
        for ($i = 0; $i < self::GUARDIAN_ROWS; $i++) {
            $rows[$i] = $guardianRows[$i] ?? [
                'full_name' => null, 'relationship' => null, 'contact_number' => null, 'address' => null, 'email' => null,
                'is_emergency_contact' => $i === 0 && ! $student->exists,
            ];
        }

        return [
            'student' => $student,
            'guardianRows' => $rows,
            'programs' => Program::where(fn ($q) => $q->where('is_active', true)->orWhere('id', $student->program_id))->orderBy('code')->get(),
        ];
    }

    /** @return array{0: array, 1: array} student fields and cleaned guardian rows */
    private function validated(Request $request, ?Student $student = null): array
    {
        $name = ['string', 'max:100', self::NAME_RULE];

        $data = $request->validate([
            'first_name' => array_merge(['required'], $name),
            'middle_name' => array_merge(['nullable'], $name),
            'last_name' => array_merge(['required'], $name),
            'suffix' => ['nullable', 'string', 'max:10'],
            'gender' => ['required', Rule::in(['Male', 'Female', 'Other'])],
            'birth_date' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'address' => ['nullable', 'string', 'max:500'],
            'contact_number' => ['nullable', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            // With a portal account this is also the sign-in email, so no other account may use it.
            'email' => ['nullable', 'email', 'max:255', function ($attribute, $value, $fail) use ($student) {
                if ($student && $student->user_id && $value && ! \App\Support\StudentEmail::available($value, $student)) {
                    $fail('Another account already uses this email.');
                }
            }],
            'program_id' => ['required', Rule::exists('programs', 'id')->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $student?->program_id))],
            'year_level' => ['required', 'integer', 'between:1,6'],
            'section' => ['nullable', 'string', 'max:20', 'regex:/^[\pL0-9]+([ \-][\pL0-9]+)*$/u'],
            'student_type' => ['required', Rule::in([Student::TYPE_NEW, Student::TYPE_RETURNING, Student::TYPE_TRANSFEREE])],
            'previous_school' => ['nullable', 'string', 'max:255'],
            'status' => [$student ? 'required' : 'nullable', Rule::in([Student::STATUS_ACTIVE, Student::STATUS_INACTIVE, Student::STATUS_GRADUATED, Student::STATUS_WITHDRAWN])],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            // Required when registering; on edit it can be given later (older records have none).
            'privacy_consent' => [$student ? 'nullable' : 'accepted'],
        ], [
            'privacy_consent.accepted' => 'Confirm that the student or a guardian agreed to the privacy notice.',
            'contact_number.regex' => 'Enter a valid phone number.',
            'section.regex' => 'Use letters and numbers only, e.g. A or B2.',
            'photo.max' => 'The photo may not be larger than 2 MB.',
        ]);

        unset($data['photo'], $data['privacy_consent']);
        if ($request->boolean('privacy_consent') && ! $student?->privacy_consent_at) {
            $data['privacy_consent_at'] = now();
        }

        // "a" and "A" are the same section.
        $data['section'] = isset($data['section']) ? mb_strtoupper(trim($data['section'])) : null;

        return [$data, $this->guardians($request)];
    }

    private function guardians(Request $request): array
    {
        $rows = collect($request->input('guardians', []))
            ->map(fn ($row) => [
                'full_name' => trim((string) ($row['full_name'] ?? '')),
                'relationship' => trim((string) ($row['relationship'] ?? '')),
                'contact_number' => trim((string) ($row['contact_number'] ?? '')),
                'address' => trim((string) ($row['address'] ?? '')),
                'email' => trim((string) ($row['email'] ?? '')),
                'is_emergency_contact' => ! empty($row['is_emergency_contact']),
            ])
            ->filter(fn ($row) => $row['full_name'] !== '' || $row['relationship'] !== '' || $row['contact_number'] !== '' || $row['address'] !== '')
            ->values();

        Validator::make(['guardians' => $rows->all()], [
            'guardians' => ['required', 'array', 'min:1'],
            'guardians.*.full_name' => ['required', 'string', 'max:150'],
            'guardians.*.relationship' => ['required', 'string', 'max:50'],
            'guardians.*.contact_number' => ['required', 'regex:/^[0-9+\-\s()]{7,20}$/'],
            'guardians.*.address' => ['nullable', 'string', 'max:500'],
            'guardians.*.email' => ['nullable', 'email', 'max:255'],
        ], [
            'guardians.*.email.email' => 'Enter a valid guardian email address.',
            'guardians.required' => 'Add at least one parent or guardian.',
            'guardians.min' => 'Add at least one parent or guardian.',
            'guardians.*.full_name.required' => 'Each guardian needs a name.',
            'guardians.*.relationship.required' => 'Each guardian needs a relationship.',
            'guardians.*.contact_number.required' => 'Each guardian needs a contact number.',
            'guardians.*.contact_number.regex' => 'Enter a valid guardian phone number.',
        ])->validate();

        if (! $rows->contains('is_emergency_contact', true)) {
            throw ValidationException::withMessages(['guardians' => 'Mark at least one guardian as the emergency contact.']);
        }

        return $rows->map(fn ($row) => [
            'full_name' => $row['full_name'],
            'relationship' => $row['relationship'],
            'contact_number' => $row['contact_number'],
            'address' => $row['address'] === '' ? null : $row['address'],
            'email' => $row['email'] === '' ? null : $row['email'],
            'is_emergency_contact' => $row['is_emergency_contact'],
        ])->all();
    }

    /** Stop spreadsheet programs from running text as a formula. */
    public function csvSafe(mixed $value): string
    {
        $value = (string) ($value ?? '');

        return preg_match('/^[=+\-@\t\r]/', $value) ? "'" . $value : $value;
    }
}
