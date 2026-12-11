<?php

namespace App\Http\Controllers;

use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\Program;
use App\Models\Subject;
use App\Models\Term;
use App\Models\User;
use App\Services\ScheduleChecker;
use App\Support\AuditLogger;
use App\Support\ScheduleCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Support\Like;

class ClassOfferingController extends Controller
{
    public const MEETING_ROWS = 4;

    public function index(Request $request)
    {
        $currentTerm = Term::current();
        $termId = $request->input('term', $currentTerm?->id);

        $classes = ClassOffering::with(['subject', 'teacher', 'term', 'meetings', 'program'])
            ->withCount(['enrollments as seats_taken' => fn ($q) => $q->whereIn('status', [Enrollment::STATUS_APPROVED, Enrollment::STATUS_ENROLLED])])
            ->when($termId, fn ($q) => $q->where('term_id', $termId))
            ->when($request->filled('status'), fn ($q) => $q->where('status', (string) $request->input('status')))
            ->when($request->filled('search'), function ($query) use ($request) {
                $like = Like::contains($request->input('search'));
                $query->where(function ($w) use ($like) {
                    $w->where('class_code', 'like', $like)
                        ->orWhereHas('subject', fn ($s) => $s->where('code', 'like', $like)->orWhere('title', 'like', $like))
                        ->orWhereHas('teacher', fn ($t) => $t->where('name', 'like', $like));
                });
            })
            ->orderBy('class_code')
            ->paginate(15)
            ->withQueryString();

        // Staff can add a class from a dialog on this page (teachers never reach this list).
        $newClass = new ClassOffering(['term_id' => $termId, 'section' => 'A', 'capacity' => 40, 'status' => ClassOffering::STATUS_OPEN]);

        return view('classes.index', [
            'classes' => $classes,
            'terms' => Term::with('academicYear')->orderByDesc('start_date')->get(),
            'termId' => $termId,
            'form' => $this->formData($newClass, []),
        ]);
    }

    public function create(Request $request)
    {
        $termId = $request->input('term', Term::current()?->id);
        $class = new ClassOffering([
            'term_id' => $termId,
            'section' => 'A',
            'capacity' => 40,
            'status' => ClassOffering::STATUS_OPEN,
        ]);

        return view('classes.form', $this->formData($class, []));
    }

    public function store(Request $request)
    {
        [$data, $meetings] = $this->validated($request);

        $class = DB::transaction(function () use ($data, $meetings) {
            // Locking the term keeps two people from getting the same schedule code, or booking the same room
            // or teacher at the same moment.
            $term = Term::whereKey($data['term_id'])->lockForUpdate()->firstOrFail();
            $this->checkConflicts($data, $meetings);
            $data['class_code'] = ScheduleCode::next($term);

            $class = ClassOffering::create($data);
            $class->meetings()->createMany($meetings);

            return $class;
        });

        AuditLogger::log('class.created', $class, "Created class {$class->class_code}", null, $data + ['meetings' => $meetings]);

        // Added from the dialog on the class list: stay on the list.
        if ($request->boolean('_from_dialog')) {
            $class->load(['subject', 'program']);

            return redirect()->route('classes.index', ['term' => $class->term_id])
                ->with('success', "Class {$class->class_code} created: {$class->subject->code} · {$class->block_label}.");
        }

        return redirect()->route('classes.show', $class)->with('success', 'Class created.');
    }

    public function show(ClassOffering $classOffering)
    {
        Gate::authorize('view', $classOffering);

        $classOffering->load(['subject', 'teacher', 'term.academicYear', 'meetings']);

        $isStaff = in_array(auth()->user()->role, ['admin', 'registrar'], true);

        // Teachers only see students who are officially enrolled.
        $roster = $classOffering->enrollments()
            ->with(['student.program'])
            ->when(! $isStaff, fn ($q) => $q->where('status', Enrollment::STATUS_ENROLLED))
            ->get()
            ->sortBy(fn ($enrollment) => $enrollment->student->last_name . $enrollment->student->first_name);

        // Drop reports: the teacher (or an administrator) can report an enrolled student; each row shows the latest report.
        $user = auth()->user();
        $canReport = ! $classOffering->term->isClosed()
            && ($user->role === 'admin' || (int) $classOffering->teacher_id === (int) $user->id);
        $dropReports = \App\Models\DropReport::with('decider')->whereIn('enrollment_id', $roster->pluck('id'))
            ->latest('id')->get()->unique('enrollment_id')->keyBy('enrollment_id');

        return view('classes.show', [
            'class' => $classOffering,
            'canReport' => $canReport,
            'dropReports' => $dropReports,
            'roster' => $roster,
            'isStaff' => $isStaff,
            'seatsTaken' => $classOffering->seatsTaken(),
            // Staff can enroll the class's whole section in one go: how many of its students are not in it yet.
            'sectionToEnroll' => $isStaff && ! $classOffering->term->isClosed() && $classOffering->status !== ClassOffering::STATUS_CANCELLED
                ? $classOffering->sectionStudentsToEnroll()->count() : 0,
        ]);
    }

    public function edit(ClassOffering $classOffering)
    {
        if ($classOffering->term->isClosed()) {
            return redirect()->route('classes.show', $classOffering)->with('error', 'This class belongs to a closed term and cannot be edited.');
        }

        $classOffering->load('meetings');

        $rows = $classOffering->meetings->sortBy(['day_of_week', 'start_time'])->map(fn ($m) => [
            'day' => $m->day_of_week,
            'start' => substr($m->start_time, 0, 5),
            'end' => substr($m->end_time, 0, 5),
            'room' => $m->room,
        ])->values()->all();

        return view('classes.form', $this->formData($classOffering, $rows));
    }

    public function update(Request $request, ClassOffering $classOffering)
    {
        if ($classOffering->term->isClosed()) {
            return redirect()->route('classes.show', $classOffering)->with('error', 'This class belongs to a closed term and cannot be edited.');
        }

        [$data, $meetings] = $this->validated($request, $classOffering);

        $old = $classOffering->only(['term_id', 'subject_id', 'program_id', 'year_level', 'section', 'class_code', 'teacher_id', 'capacity', 'status']);

        DB::transaction(function () use ($classOffering, &$data, $meetings) {
            // The term is locked while the schedule is checked and saved (see store).
            $term = Term::whereKey($data['term_id'])->lockForUpdate()->firstOrFail();
            $this->checkConflicts($data, $meetings, $classOffering->id);
            // Moved to another term: it gets a schedule code of that term.
            if ((int) $data['term_id'] !== (int) $classOffering->term_id) {
                $data['class_code'] = ScheduleCode::next($term);
            }
            $classOffering->update($data);
            $classOffering->meetings()->delete();
            $classOffering->meetings()->createMany($meetings);
        });

        AuditLogger::log('class.updated', $classOffering, "Updated class {$classOffering->class_code}", $old, $data + ['meetings' => $meetings]);

        return redirect()->route('classes.show', $classOffering)->with('success', 'Class updated.');
    }

    /** A teacher's own classes. */
    public function mine(Request $request)
    {
        $currentTerm = Term::current();
        $termId = $request->input('term', $currentTerm?->id);

        $classes = ClassOffering::with(['subject', 'term', 'meetings', 'program'])
            ->withCount(['enrollments as enrolled_count' => fn ($q) => $q->where('status', Enrollment::STATUS_ENROLLED)])
            ->where('teacher_id', $request->user()->id)
            ->when($termId, fn ($q) => $q->where('term_id', $termId))
            ->orderBy('class_code')
            ->get();

        // Classes that meet today, so the teacher spots them at a glance: only inside the term's dates, and not on a
        // day the calendar has no classes (a holiday or school event).
        $today = today();
        $noClassToday = \App\Models\SchoolActivity::noClassOn($today);
        $meetsToday = $noClassToday ? collect() : $classes
            ->filter(fn (ClassOffering $c) => $c->term && $today->between($c->term->start_date, $c->term->end_date))
            ->mapWithKeys(fn (ClassOffering $c) => [$c->id => $c->meetings->where('day_of_week', $today->dayOfWeekIso)->sortBy('start_time')->first()])
            ->filter();

        // Today's classes first, earliest start first; the rest keep the class-code order.
        $classes = $classes->sortBy(fn (ClassOffering $c) => isset($meetsToday[$c->id])
            ? '0 ' . $meetsToday[$c->id]->start_time
            : '1 ' . $c->class_code)->values();

        return view('classes.mine', [
            'classes' => $classes,
            'meetsToday' => $meetsToday,
            'noClassToday' => $noClassToday,
            'terms' => Term::with('academicYear')->orderByDesc('start_date')->get(),
            'termId' => $termId,
        ]);
    }

    private function formData(ClassOffering $class, array $meetingRows): array
    {
        $rows = [];
        for ($i = 0; $i < self::MEETING_ROWS; $i++) {
            $rows[$i] = $meetingRows[$i] ?? ['day' => null, 'start' => null, 'end' => null, 'room' => null];
        }

        return [
            'class' => $class,
            'meetingRows' => $rows,
            'terms' => Term::with('academicYear')->whereNull('closed_at')->orderByDesc('start_date')->get(),
            'programs' => Program::where(fn ($q) => $q->where('is_active', true)->orWhere('id', $class->program_id))->orderBy('code')->get(),
            'subjects' => Subject::with('programs')->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $class->subject_id))->orderBy('code')->get(),
            'teachers' => User::where('role', 'teacher')
                ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $class->teacher_id))
                ->orderBy('name')->get(),
            'days' => ClassMeeting::DAYS,
            'hasEnrollments' => $class->exists && $class->enrollments()->exists(),
        ];
    }

    /** @return array{0: array, 1: array} the class fields and the cleaned meeting rows */
    private function validated(Request $request, ?ClassOffering $class = null): array
    {
        $request->merge(['section' => strtoupper(trim((string) $request->input('section')))]);

        $data = $request->validate([
            'term_id' => ['required', 'exists:terms,id'],
            'subject_id' => ['required', 'exists:subjects,id'],
            'program_id' => ['nullable', 'integer', 'exists:programs,id'],
            'year_level' => ['nullable', 'required_with:program_id', 'integer', 'between:1,6'],
            'section' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9]+(-[A-Z0-9]+)?$/'],
            'teacher_id' => ['required', 'exists:users,id'],
            'capacity' => ['required', 'integer', 'min:1', 'max:200'],
            'status' => ['required', Rule::in([ClassOffering::STATUS_OPEN, ClassOffering::STATUS_CLOSED, ClassOffering::STATUS_CANCELLED])],
            'meetings' => ['nullable', 'array', 'max:' . self::MEETING_ROWS],
            'meetings.*.day' => ['nullable', 'integer', 'between:1,7'],
            'meetings.*.start' => ['nullable', 'date_format:H:i'],
            'meetings.*.end' => ['nullable', 'date_format:H:i'],
            'meetings.*.room' => ['nullable', 'string', 'max:50'],
        ], [
            'section.regex' => 'Use letters and numbers only, e.g. C.',
            'year_level.required_with' => 'Choose the year level of the block.',
        ]);
        // A year level without a program is not a block: treat it as open to any block.
        if (empty($data['program_id'])) {
            $data['program_id'] = null;
            $data['year_level'] = null;
        }

        $term = Term::findOrFail($data['term_id']);
        if ($term->isClosed()) {
            $this->fail('term_id', 'This term is closed.');
        }

        // Teacher must be an active teacher (or the one already assigned).
        $teacherOk = User::where('id', $data['teacher_id'])->where('role', 'teacher')
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $class?->teacher_id))->exists();
        if (! $teacherOk) {
            $this->fail('teacher_id', 'Choose an active teacher.');
        }

        $subjectOk = Subject::where('id', $data['subject_id'])
            ->where(fn ($q) => $q->where('is_active', true)->orWhere('id', $class?->subject_id))->exists();
        if (! $subjectOk) {
            $this->fail('subject_id', 'Choose an active subject.');
        }

        // A block's class must be a subject of that program's curriculum (or a general subject).
        if ($data['program_id']) {
            $subject = Subject::with('programs')->find($data['subject_id']);
            if (! $subject->isOpenTo((int) $data['program_id'])) {
                $this->fail('program_id', "{$subject->code} is a major subject of {$subject->programsLabel()}, not of this program.");
            }
        }

        // One class per subject per block in a term. BSCS 1-C and BSIT 1-C are different blocks.
        $duplicate = ClassOffering::where('term_id', $term->id)
            ->when($class, fn ($q) => $q->where('id', '!=', $class->id))
            ->where('subject_id', $data['subject_id'])
            ->where('section', $data['section'])
            ->where(fn ($q) => $data['program_id'] ? $q->where('program_id', $data['program_id']) : $q->whereNull('program_id'))
            ->where(fn ($q) => $data['year_level'] ? $q->where('year_level', $data['year_level']) : $q->whereNull('year_level'))
            ->first();
        if ($duplicate) {
            $this->fail('section', "This subject already has a class for this block in the term (schedule code {$duplicate->class_code}).");
        }

        // Meeting rows: a row counts when a day is chosen.
        $meetings = [];
        foreach ($data['meetings'] ?? [] as $row) {
            if (($row['day'] ?? '') === '' || $row['day'] === null) {
                continue;
            }
            if (empty($row['start']) || empty($row['end'])) {
                $this->fail('meetings', 'Every meeting needs a start and an end time.');
            }
            if ($row['end'] <= $row['start']) {
                $this->fail('meetings', 'A meeting must end after it starts.');
            }
            $room = trim((string) ($row['room'] ?? ''));
            $meetings[] = [
                'day_of_week' => (int) $row['day'],
                'start_time' => $row['start'],
                'end_time' => $row['end'],
                'room' => $room === '' ? null : $room,
            ];
        }
        if ($meetings === []) {
            $this->fail('meetings', 'Add at least one meeting time.');
        }

        if ($class) {
            $this->checkEditRules($class, $data, $meetings);
        }

        unset($data['meetings']);

        return [$data, $meetings];
    }

    /**
     * Teacher and room clashes with the other classes of the term. Called inside the transaction after the term
     * row is locked, so two people saving at the same moment cannot both book the same room or teacher.
     */
    private function checkConflicts(array $data, array $meetings, ?int $ignoreClassId = null): void
    {
        if ($data['status'] === ClassOffering::STATUS_CANCELLED) {
            return;
        }

        $conflicts = ScheduleChecker::classConflicts(
            (int) $data['term_id'],
            (int) $data['teacher_id'],
            array_map(fn ($m) => ['day' => $m['day_of_week'], 'start' => $m['start_time'], 'end' => $m['end_time'], 'room' => $m['room']], $meetings),
            $ignoreClassId,
        );
        if ($conflicts !== []) {
            throw ValidationException::withMessages(['meetings' => $conflicts]);
        }
    }

    /** Protect students who are already placed in the class. */
    private function checkEditRules(ClassOffering $class, array $data, array $meetings): void
    {
        if ($class->enrollments()->exists()) {
            if ((int) $data['term_id'] !== (int) $class->term_id) {
                $this->fail('term_id', 'The term cannot change once students have requested this class.');
            }
            if ((int) $data['subject_id'] !== (int) $class->subject_id) {
                $this->fail('subject_id', 'The subject cannot change once students have requested this class.');
            }
        }

        $seats = $class->seatsTaken();
        if ((int) $data['capacity'] < $seats) {
            $this->fail('capacity', "Capacity cannot be lower than the {$seats} seats already taken.");
        }

        if ($data['status'] === ClassOffering::STATUS_CANCELLED
            && $class->enrollments()->whereIn('status', [Enrollment::STATUS_PENDING, Enrollment::STATUS_APPROVED, Enrollment::STATUS_ENROLLED])->exists()) {
            $this->fail('status', 'Cancel or reject the pending, approved and enrolled requests before cancelling the class.');
        }

        if ($seats > 0) {
            $signature = fn (array $rows) => collect($rows)
                ->map(fn ($r) => $r['day_of_week'] . '|' . substr($r['start_time'], 0, 5) . '|' . substr($r['end_time'], 0, 5))
                ->sort()->values()->all();

            $current = $class->meetings->map(fn ($m) => [
                'day_of_week' => $m->day_of_week, 'start_time' => $m->start_time, 'end_time' => $m->end_time,
            ])->all();

            if ($signature($current) !== $signature($meetings)) {
                $this->fail('meetings', 'Days and times are locked while students hold seats in this class. Room and teacher can still change.');
            }
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
