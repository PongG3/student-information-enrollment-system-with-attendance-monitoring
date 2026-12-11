<?php

namespace App\Http\Controllers;

use App\Models\AbsenceExcuse;
use App\Models\AttendanceRecord;
use App\Models\ClassMeeting;
use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\Requirement;
use App\Models\Student;
use App\Models\StudentRequirement;
use App\Models\Term;
use App\Services\AttendanceStats;
use App\Services\StudentPortalData;
use Illuminate\Http\Request;
use App\Support\Like;

/**
 * The student portal. Every page is read-only (GET only) and shows only the
 * signed-in student's own information, taken from the StudentPortal middleware.
 */
class StudentPortalController extends Controller
{
    private function student(Request $request): Student
    {
        return $request->attributes->get('student');
    }

    public function dashboard(Request $request)
    {
        $student = $this->student($request);
        $term = Term::with('academicYear')->where('is_current', true)->first();
        $classes = StudentPortalData::enrolledClasses($student, $term);
        $attendance = StudentPortalData::attendance($student, $classes);

        $today = now()->dayOfWeekIso;
        $todaysClasses = $classes
            ->flatMap(fn (ClassOffering $class) => $class->meetings
                ->where('day_of_week', $today)
                ->map(fn (ClassMeeting $meeting) => ['class' => $class, 'meeting' => $meeting]))
            ->sortBy(fn ($item) => $item['meeting']->start_time)
            ->values();

        $openRequests = $term
            ? Enrollment::where('student_id', $student->id)
                ->whereIn('status', [Enrollment::STATUS_PENDING, Enrollment::STATUS_APPROVED])
                ->whereHas('classOffering', fn ($q) => $q->where('term_id', $term->id))
                ->count()
            : 0;

        $hour = now()->hour;
        $greeting = ($hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening')) . ', ' . $student->first_name . '.';

        return view('student.dashboard', compact('student', 'term', 'classes', 'attendance', 'todaysClasses', 'openRequests', 'greeting'));
    }

    public function profile(Request $request)
    {
        $student = $this->student($request);
        $student->load('guardians');

        $rows = StudentRequirement::where('student_id', $student->id)->get()->keyBy('requirement_id');
        $requirements = Requirement::where('is_active', true)->orderBy('name')->get()->map(fn (Requirement $requirement) => [
            'requirement' => $requirement,
            'status' => $rows[$requirement->id]->status ?? StudentRequirement::STATUS_PENDING,
            'row' => $rows[$requirement->id] ?? null,   // has the uploaded scan, if any
        ]);

        return view('student.profile', compact('student', 'requirements'));
    }

    /** Classes on offer. Browsing only: the registrar adds classes to a student. */
    public function courses(Request $request)
    {
        $student = $this->student($request);
        $request->validate(['term' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:60']]);

        $terms = Term::with('academicYear')->whereNull('closed_at')->orderByDesc('start_date')->get();
        $term = StudentPortalData::pickTerm($terms, $request->input('term'));
        $search = trim((string) $request->input('q', ''));

        $classes = $term
            ? ClassOffering::with(['subject.prerequisites', 'teacher', 'meetings', 'program'])
                ->withCount(['enrollments as seats_taken' => fn ($q) => $q->holdingSeat()])
                ->where('term_id', $term->id)
                ->where('status', '!=', ClassOffering::STATUS_CANCELLED)
                // Only subjects of the student's own curriculum, plus general subjects.
                ->whereHas('subject', fn ($q) => $q->openToProgram($student->program_id))
                ->when($search !== '', function ($query) use ($search) {
                    $like = Like::contains($search);
                    $query->where(fn ($w) => $w->where('class_code', 'like', $like)
                        ->orWhereHas('subject', fn ($s) => $s->where('code', 'like', $like)->orWhere('title', 'like', $like)));
                })
                ->orderBy('class_code')->get()
            : collect();

        // What each subject needs in the student's own curriculum ("Needs DCIT 50"), which can differ by program.
        $classes->each(fn ($class) => $class->subject->setRelation('prerequisites',
            $class->subject->requirementsFor($student->program_id)['prerequisites']));

        $mine = Enrollment::where('student_id', $student->id)
            ->whereIn('class_offering_id', $classes->pluck('id')->all())
            ->pluck('status', 'class_offering_id');

        // Classes the student has not asked for: can they take it (prerequisites, seats, schedule, units)? Whether
        // enrollment is open right now is left out; the page already says so for the whole term.
        $blocked = [];
        if ($term && $classes->isNotEmpty()) {
            $context = \App\Services\EnrollmentRules::context($student, $term->id);
            $termWide = ['Enrollment is not open for this term.', 'This term is closed and its records are locked.'];
            foreach ($classes as $class) {
                if (isset($mine[$class->id])) {
                    continue;
                }
                $problems = array_values(array_diff(\App\Services\EnrollmentRules::problems($student, $class, $context), $termWide));
                $blocked[$class->id] = array_map(fn ($text) => str_replace(
                    ['The student is not active.', 'The student already has', '(the student is in year'],
                    ['Your record is not active.', 'You already have', '(you are in year'], $text), $problems);
            }
        }

        return view('student.courses', compact('terms', 'term', 'classes', 'mine', 'search', 'blocked'));
    }

    public function enrollments(Request $request)
    {
        $student = $this->student($request);
        $request->validate(['term' => ['nullable', 'string', 'max:10']]);

        $terms = StudentPortalData::historyTerms($student);
        $all = $request->input('term') === 'all';
        $term = $all ? null : StudentPortalData::pickTerm($terms, $request->input('term'));

        $enrollments = Enrollment::with(['classOffering.subject', 'classOffering.program', 'classOffering.teacher', 'classOffering.meetings', 'classOffering.term.academicYear'])
            ->where('student_id', $student->id)
            ->when($term, fn ($q) => $q->whereHas('classOffering', fn ($c) => $c->where('term_id', $term->id)))
            ->latest('requested_at')->latest('id')
            ->get();

        $enrolledUnits = (float) $enrollments->where('status', Enrollment::STATUS_ENROLLED)
            ->sum(fn ($e) => (float) $e->classOffering->subject->units);

        return view('student.enrollments', compact('terms', 'term', 'all', 'enrollments', 'enrolledUnits'));
    }

    public function schedule(Request $request)
    {
        $student = $this->student($request);
        $terms = StudentPortalData::historyTerms($student);
        $term = StudentPortalData::pickTerm($terms, $request->input('term'));
        $classes = StudentPortalData::enrolledClasses($student, $term);

        $byDay = [];
        foreach ($classes as $class) {
            foreach ($class->meetings as $meeting) {
                $byDay[$meeting->day_of_week][] = ['class' => $class, 'meeting' => $meeting];
            }
        }
        ksort($byDay);
        foreach ($byDay as $day => $items) {
            usort($items, fn ($a, $b) => strcmp($a['meeting']->start_time, $b['meeting']->start_time));
            $byDay[$day] = $items;
        }

        return view('student.schedule', [
            'terms' => $terms, 'term' => $term, 'classes' => $classes, 'byDay' => $byDay,
            'units' => StudentPortalData::units($classes),
        ]);
    }

    public function attendance(Request $request)
    {
        $student = $this->student($request);
        $terms = StudentPortalData::historyTerms($student);
        $term = StudentPortalData::pickTerm($terms, $request->input('term'));
        $classes = StudentPortalData::enrolledClasses($student, $term);
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        return view('student.attendance', [
            'terms' => $terms, 'term' => $term,
            'attendance' => StudentPortalData::attendance($student, $classes),
            'calendar' => $this->attendanceCalendar($student, $term, $classes, $request->input('month')),
        ]);
    }

    /**
     * One month of the student's attendance, as a calendar: each day lists the classes that met and how the
     * student was marked (present, late, absent, excused) or that the class did not meet. Months stay within the term.
     */
    private function attendanceCalendar(\App\Models\Student $student, ?Term $term, \Illuminate\Support\Collection $classes, ?string $requested): ?array
    {
        if (! $term || ! $term->start_date || ! $term->end_date) {
            return null;
        }

        $first = $term->start_date->copy()->startOfMonth();
        $last = $term->end_date->copy()->startOfMonth();
        $month = $requested ? \Carbon\Carbon::createFromFormat('Y-m-d', $requested . '-01')->startOfDay() : today()->startOfMonth();
        if ($month->lt($first) || $month->gt($last)) {
            $month = today()->between($term->start_date, $term->end_date) ? today()->startOfMonth() : ($month->lt($first) ? $first->copy() : $last->copy());
        }

        $gridStart = $month->copy()->startOfWeek(\Carbon\Carbon::MONDAY);
        $gridEnd = $month->copy()->endOfMonth()->endOfWeek(\Carbon\Carbon::SUNDAY);

        $byClass = $classes->keyBy('id');
        $entries = collect();
        if ($classes->isNotEmpty()) {
            $sessions = \App\Models\AttendanceSession::whereIn('class_offering_id', $byClass->keys())
                ->whereBetween('session_date', [$gridStart->toDateString(), $gridEnd->toDateString()])
                ->get(['id', 'class_offering_id', 'session_date', 'no_class_reason']);
            $marks = AttendanceRecord::where('student_id', $student->id)->whereIn('attendance_session_id', $sessions->pluck('id'))
                ->pluck('status', 'attendance_session_id');

            foreach ($sessions as $session) {
                $status = $session->no_class_reason ? 'noclass' : ($marks[$session->id] ?? null);
                if (! $status) {
                    continue;   // a sheet without the student on it (e.g. enrolled later)
                }
                $class = $byClass[$session->class_offering_id];
                $entries->push([
                    'date' => \Carbon\Carbon::parse($session->session_date)->toDateString(),
                    'status' => $status,
                    'code' => $class->subject->code,
                    'title' => $class->subject->title,
                    'reason' => $session->no_class_reason,
                    'url' => route('student.attendance.show', $class),
                ]);
            }
        }
        $entries = $entries->sortBy('code')->groupBy('date');

        $weeks = [];
        for ($i = 0, $day = $gridStart->copy(); $day->lte($gridEnd); $i++, $day->addDay()) {
            $weeks[intdiv($i, 7)][] = [
                'date' => $day->copy(),
                'inMonth' => $day->month === $month->month,
                'entries' => $entries->get($day->toDateString(), collect()),
            ];
        }

        return [
            'month' => $month,
            'weeks' => $weeks,
            'agenda' => collect($weeks)->flatten(1)->filter(fn ($day) => $day['inMonth'] && $day['entries']->isNotEmpty())->values(),
            'prev' => $month->gt($first) ? $month->copy()->subMonth()->format('Y-m') : null,
            'next' => $month->lt($last) ? $month->copy()->addMonth()->format('Y-m') : null,
            'thisMonth' => today()->between($term->start_date, $term->end_date) && ! $month->isSameMonth(today()) ? today()->format('Y-m') : null,
        ];
    }

    /** Dated attendance of one class. Only classes the student is enrolled in can be opened. */
    public function attendanceClass(Request $request, int $class)
    {
        $student = $this->student($request);

        $offering = ClassOffering::with(['subject', 'teacher', 'meetings', 'term.academicYear'])
            ->whereKey($class)
            ->whereHas('enrollments', fn ($q) => $q
                ->where('student_id', $student->id)
                ->where('status', Enrollment::STATUS_ENROLLED))
            ->firstOrFail();

        $records = AttendanceRecord::with('session')
            ->where('student_id', $student->id)
            ->whereHas('session', fn ($q) => $q->where('class_offering_id', $offering->id))
            ->get()
            ->sortByDesc(fn ($record) => $record->session->session_date)
            ->values();

        $counts = AttendanceStats::counts($records->countBy('status')->all());
        $rules = AttendanceStats::rules();

        return view('student.attendance-class', [
            'class' => $offering,
            'records' => $records,
            // Meetings the teacher marked "No class" (they count for nobody), shown so the student sees why.
            'noClass' => \App\Models\AttendanceSession::where('class_offering_id', $offering->id)->whereNotNull('no_class_reason')
                ->get(['session_date', 'no_class_reason']),
            'excuses' => AbsenceExcuse::where('student_id', $student->id)->where('class_offering_id', $offering->id)->get()
                ->keyBy(fn (AbsenceExcuse $e) => $e->date->toDateString()),
            // Other classes the student also missed (absent or late) on the same days: one letter can cover them all.
            'otherMissed' => AbsenceExcuse::otherMissed($student, $offering),
            'counts' => $counts,
            'percentage' => AttendanceStats::percentage($counts, $rules),
            'flagged' => AttendanceStats::isFlagged($counts, $rules),
            'rules' => $rules,
        ]);
    }
}
