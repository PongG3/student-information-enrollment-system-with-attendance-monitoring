<?php

namespace App\Http\Controllers;

use App\Models\AttendanceSession;
use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\SchoolActivity;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Support\AuditLogger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Calendar of Activities: one month at a time, for every role. It shows the school's planned activities (holidays,
 * events, exam weeks), when terms start and end, and, for teachers and students, their own classes on each day.
 * The administrator and the registrar add, change and remove activities; everyone else only looks.
 */
class CalendarController extends Controller
{
    public const MANAGERS = ['admin', 'registrar'];

    public function index(Request $request)
    {
        $month = $this->month((string) $request->input('month'));
        $first = $month->copy()->startOfMonth()->startOfWeek(Carbon::MONDAY);
        $last = $month->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY)->startOfDay();
        $user = $request->user();

        $activities = SchoolActivity::overlapping($first, $last)->orderBy('start_date')->orderBy('title')->get();
        $terms = Term::with('academicYear')
            ->where(fn ($q) => $q->whereBetween('start_date', [$first->toDateString(), $last->toDateString()])
                ->orWhereBetween('end_date', [$first->toDateString(), $last->toDateString()]))
            ->get();

        $classes = $this->myClasses($user, $first, $last);
        $noClassSheets = $classes->isEmpty() ? collect() : AttendanceSession::whereIn('class_offering_id', $classes->pluck('id'))
            ->whereNotNull('no_class_reason')
            ->whereDate('session_date', '>=', $first->toDateString())
            ->whereDate('session_date', '<=', $last->toDateString())
            ->get()->keyBy(fn ($s) => $s->class_offering_id . '|' . $s->session_date->toDateString());
        $offDays = SchoolActivity::noClassDays($first, $last);

        $days = [];
        for ($day = $first->copy(); $day->lte($last); $day->addDay()) {
            $date = $day->toDateString();
            $meeting = $classes->isEmpty() || isset($offDays[$date]) ? collect() : $classes
                ->filter(fn (ClassOffering $c) => $day->between($c->term->start_date, $c->term->end_date))
                ->flatMap(fn (ClassOffering $c) => $c->meetings->where('day_of_week', $day->dayOfWeekIso)->map(fn ($m) => [
                    'class' => $c,
                    'start' => $m->start_time,
                    'no_class' => $noClassSheets->get($c->id . '|' . $date)?->no_class_reason,
                ]))
                ->sortBy('start')->values();

            $days[] = [
                'date' => $day->copy(),
                'inMonth' => $day->month === $month->month,
                'activities' => $activities->filter(fn ($a) => $day->between($a->start_date, $a->end_date))->values(),
                'terms' => $terms->flatMap(fn ($t) => array_filter([
                    $t->start_date->isSameDay($day) ? "{$t->name} starts" : null,
                    $t->end_date->isSameDay($day) ? "{$t->name} ends" : null,
                ]))->values(),
                'classes' => $meeting,
            ];
        }

        return view('calendar.index', [
            'month' => $month,
            'weeks' => array_chunk($days, 7),
            'activities' => $activities->filter(fn ($a) => $a->end_date->gte($month->copy()->startOfMonth())
                && $a->start_date->lte($month->copy()->endOfMonth()))->values(),
            'canManage' => in_array($user->role, self::MANAGERS, true),
            'showsClasses' => in_array($user->role, ['teacher', 'student'], true),
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $activity = SchoolActivity::create($data);

        AuditLogger::log('activity.created', $activity, "Added {$activity->typeLabel()} \"{$activity->title}\" ({$activity->dateRange()})"
            . ($activity->no_classes ? ', no classes' : ''), null, $data);

        return $this->backToMonth($activity, 'Activity added to the calendar.');
    }

    public function update(Request $request, SchoolActivity $activity)
    {
        $old = $activity->only(['title', 'type', 'no_classes']) + ['start_date' => $activity->start_date->toDateString(), 'end_date' => $activity->end_date->toDateString()];
        $data = $this->validated($request);
        $activity->update($data);

        AuditLogger::log('activity.updated', $activity, "Updated \"{$activity->title}\" ({$activity->dateRange()})", $old, $data);

        return $this->backToMonth($activity, 'Activity updated.');
    }

    public function destroy(SchoolActivity $activity)
    {
        $old = $activity->only(['title', 'type', 'no_classes']) + ['start_date' => $activity->start_date->toDateString(), 'end_date' => $activity->end_date->toDateString()];
        $activity->delete();

        AuditLogger::log('activity.deleted', null, "Removed \"{$old['title']}\" ({$activity->dateRange()}) from the calendar", $old);

        return $this->backToMonth($activity, 'Activity removed.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(array_keys(SchoolActivity::TYPES))],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ], [
            'end_date.after_or_equal' => 'The last day must be on or after the first day.',
        ]);
        $data['end_date'] = $data['end_date'] ?? $data['start_date'];
        $data['no_classes'] = $request->boolean('no_classes');

        return $data;
    }

    private function backToMonth(SchoolActivity $activity, string $message)
    {
        return redirect()->route('calendar.index', ['month' => $activity->start_date->format('Y-m')])->with('success', $message);
    }

    private function month(string $value): Carbon
    {
        try {
            return preg_match('/^\d{4}-\d{2}$/', $value) ? Carbon::createFromFormat('!Y-m', $value) : today()->startOfMonth();
        } catch (\Throwable) {
            return today()->startOfMonth();
        }
    }

    /**
     * A teacher's or student's classes (not cancelled) in the terms that touch these days, with meetings.
     *
     * @return Collection<int, ClassOffering>
     */
    private function myClasses(User $user, Carbon $from, Carbon $to): Collection
    {
        $query = ClassOffering::with(['subject', 'term', 'meetings'])
            ->where('status', '!=', ClassOffering::STATUS_CANCELLED)
            ->whereHas('term', fn ($t) => $t->whereDate('start_date', '<=', $to->toDateString())->whereDate('end_date', '>=', $from->toDateString()));

        if ($user->role === 'teacher') {
            return $query->where('teacher_id', $user->id)->get();
        }
        if ($user->role === 'student') {
            $student = Student::where('user_id', $user->id)->first();

            return $student ? $query->whereHas('enrollments', fn ($e) => $e->where('student_id', $student->id)
                ->where('status', Enrollment::STATUS_ENROLLED))->get() : collect();
        }

        return collect();
    }
}
