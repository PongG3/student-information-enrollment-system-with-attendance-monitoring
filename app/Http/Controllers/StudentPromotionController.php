<?php

namespace App\Http\Controllers;

use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\GradeSheet;
use App\Models\Program;
use App\Models\Setting;
use App\Models\Student;
use App\Models\Term;
use App\Models\User;
use App\Support\AuditLogger;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Move students up one year level at the end of an academic year (1st year -> 2nd year ...). The registrar sees
 * the list first and can untick anyone who stays (irregular, on leave, repeating). Students already in the last
 * year level are never moved.
 *
 * Students who may not be ready (a class this academic year without an approved grade, an INC or DRP, a failed
 * subject, or no class at all) are flagged with the reason and start unticked. The registrar can still tick them.
 *
 * Students still in classes of a term that has not ended (this academic year's, or one going on now) cannot be
 * moved up yet: they would be in year 2 while taking year 1 classes. They can be moved once the term ends.
 */
class StudentPromotionController extends Controller
{
    public const LAST_RUN = 'students_promoted_at';

    public function create(Request $request)
    {
        $data = $request->validate([
            'program' => ['nullable', 'integer', 'exists:programs,id'],
            'last_year' => ['nullable', 'integer', 'between:1,6'],
        ]);
        $lastYear = (int) ($data['last_year'] ?? 4);

        $students = Student::with('program')->where('status', Student::STATUS_ACTIVE)
            ->when($data['program'] ?? null, fn ($q, $id) => $q->where('program_id', $id))
            ->orderBy('program_id')->orderBy('year_level')->orderBy('last_name')->orderBy('first_name')
            ->get();

        $year = Term::current()?->academicYear;
        $checks = $year ? self::checks($students, $year->id) : [];
        $busy = self::stillInClasses($students->pluck('id'));

        $lastRun = Setting::get(self::LAST_RUN);
        [$when, $who] = $lastRun ? array_pad(explode('|', $lastRun, 2), 2, null) : [null, null];

        return view('students.promote', [
            'students' => $students,
            'checks' => $checks,
            'busy' => $busy,
            'yearName' => $year?->name,
            'groups' => $students->groupBy(fn ($s) => $s->program?->code . ' · Year ' . $s->year_level),
            'programs' => Program::orderBy('code')->get(),
            'program' => $data['program'] ?? null,
            'lastYear' => $lastYear,
            'lastRunAt' => $when ? Carbon::parse($when) : null,
            'lastRunBy' => $who,
        ]);
    }

    /**
     * Why each student may not be ready to move up, from the classes of this academic year's terms so far:
     * [student id => ['2 classes without an approved grade', 'INC in DCIT 21', ...]]. Students not listed look ready.
     */
    public static function checks($students, int $academicYearId): array
    {
        $termIds = Term::where('academic_year_id', $academicYearId)->whereDate('start_date', '<=', today())->pluck('id');
        $enrollments = Enrollment::with(['grade', 'classOffering.subject', 'classOffering.gradeSheet'])
            ->whereIn('student_id', $students->pluck('id'))
            ->where('status', Enrollment::STATUS_ENROLLED)
            ->whereHas('classOffering', fn ($q) => $q->whereIn('term_id', $termIds)->where('status', '!=', ClassOffering::STATUS_CANCELLED))
            ->get()->groupBy('student_id');

        $checks = [];
        foreach ($students as $student) {
            $mine = $enrollments->get($student->id, collect());
            if ($mine->isEmpty()) {
                $checks[$student->id] = ['No class this academic year'];

                continue;
            }
            $reasons = [];
            $official = fn ($e) => $e->grade && $e->classOffering->gradeSheet?->status === GradeSheet::APPROVED;
            $pending = $mine->reject($official)->count();
            if ($pending) {
                $reasons[] = $pending . ' ' . ($pending === 1 ? 'class' : 'classes') . ' without an approved grade';
            }
            foreach ($mine->filter($official) as $e) {
                $code = $e->classOffering->subject->code;
                if ($e->grade->special) {
                    $reasons[] = $e->grade->special . ' in ' . $code;
                } elseif (! $e->grade->passed() && $e->grade->rating !== null) {
                    $reasons[] = 'Failed ' . $code;
                }
            }
            if ($reasons) {
                $checks[$student->id] = $reasons;
            }
        }

        return $checks;
    }

    /**
     * Students with classes (requested, approved or enrolled) in a term that has not ended and is not closed, and
     * that is this academic year's or already going on: [student id => the latest end date of those terms].
     */
    public static function stillInClasses($studentIds): array
    {
        $currentYear = Term::current()?->academic_year_id;

        return Enrollment::query()
            ->join('class_offerings as c', 'c.id', '=', 'enrollments.class_offering_id')
            ->join('terms as t', 't.id', '=', 'c.term_id')
            ->whereIn('enrollments.student_id', $studentIds)
            ->whereIn('enrollments.status', [Enrollment::STATUS_PENDING, Enrollment::STATUS_APPROVED, Enrollment::STATUS_ENROLLED])
            ->where('c.status', '!=', ClassOffering::STATUS_CANCELLED)
            ->whereNull('t.closed_at')
            ->whereDate('t.end_date', '>=', today()->toDateString())
            ->where(fn ($q) => $q->whereDate('t.start_date', '<=', today()->toDateString())->when($currentYear, fn ($q) => $q->orWhere('t.academic_year_id', $currentYear)))
            ->groupBy('enrollments.student_id')
            ->selectRaw('enrollments.student_id as student_id, max(t.end_date) as until')
            ->pluck('until', 'student_id')
            ->map(fn ($date) => Carbon::parse($date))
            ->all();
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'students' => ['required', 'array', 'min:1', 'max:5000'],
            'students.*' => ['integer'],
            'last_year' => ['required', 'integer', 'between:1,6'],
            'confirm' => ['accepted'],
        ], [
            'students.required' => 'Tick at least one student to move up.',
            'confirm.accepted' => 'Tick the box to confirm.',
        ]);
        $lastYear = (int) $data['last_year'];

        $moved = DB::transaction(function () use ($data, $lastYear) {
            $students = Student::whereIn('id', $data['students'])->where('status', Student::STATUS_ACTIVE)
                ->where('year_level', '<', $lastYear)
                ->whereNotIn('id', array_keys(self::stillInClasses($data['students'])))   // still in classes: not yet
                ->lockForUpdate()->get();
            foreach ($students as $student) {
                $student->forceFill(['year_level' => $student->year_level + 1])->save();
            }

            return $students;
        });

        $by = $request->user()->name;
        Setting::put(self::LAST_RUN, now()->toDateTimeString() . '|' . $by);
        AuditLogger::log('student.promoted', null, "Moved {$moved->count()} student(s) up one year level (last year level {$lastYear})", null,
            ['students' => $moved->pluck('student_number')->all()]);

        $waiting = count(self::stillInClasses($data['students']));
        $message = $moved->count() . ' ' . ($moved->count() === 1 ? 'student' : 'students') . ' moved up one year level.'
            . ($waiting ? ' ' . $waiting . ' still in classes ' . ($waiting === 1 ? 'was' : 'were') . ' not moved.' : '');

        return redirect()->route('students.index')->with($moved->isEmpty() ? 'warning' : 'success', $message);
    }
}
