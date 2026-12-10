<?php

namespace App\Http\Controllers;

use App\Models\ClassOffering;
use App\Models\Program;
use App\Models\Subject;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * A program's curriculum, laid out like the school's curriculum sheet: year by year, semester by semester, each
 * subject with its credit units and contact hours (lecture and laboratory) and its prerequisites.
 * The administrator and the registrar place subjects in it, move them and take them out.
 */
class CurriculumController extends Controller
{
    public function show(Program $program)
    {
        ['subjects' => $subjects, 'years' => $years] = $this->laidOut($program);

        return view('curriculum.show', [
            'program' => $program,
            'years' => $years,
            'total' => self::totals($subjects),
            // Only subjects placed in a year and semester count toward the summary.
            'summary' => self::summary($subjects->filter(fn ($s) => $s->pivot->year_level && $s->pivot->semester)),
            'count' => $subjects->count(),
            'inCurriculum' => $subjects->sortBy('code')->values(),
            'available' => Subject::where('is_active', true)->whereNotIn('id', $subjects->pluck('id'))->orderBy('code')->get(['id', 'code', 'title', 'category']),
            'programs' => Program::orderBy('code')->get(['id', 'code', 'name']),
            'canEdit' => in_array(auth()->user()->role, ['admin', 'registrar'], true),
        ]);
    }

    /** The curriculum as a PDF in the portal's look. */
    public function pdf(Request $request, Program $program)
    {
        $data = $this->document($request, $program);
        if (! $data) {
            return back()->with('error', "The {$program->code} curriculum has no subjects yet, so there is nothing to download.");
        }

        return \Barryvdh\DomPDF\Facade\Pdf::loadView('curriculum.pdf', $data)->setPaper('a4')->download('curriculum-' . strtolower($program->code) . '.pdf');
    }

    /** The same document printed from the browser, so the paper matches the downloaded PDF. */
    public function print(Request $request, Program $program)
    {
        $data = $this->document($request, $program);
        if (! $data) {
            return back()->with('error', "The {$program->code} curriculum has no subjects yet, so there is nothing to print.");
        }

        return view('curriculum.pdf', $data + ['forPrint' => true]);
    }

    private function document(Request $request, Program $program): ?array
    {
        ['subjects' => $subjects, 'years' => $years] = $this->laidOut($program);
        if ($subjects->isEmpty()) {
            return null;
        }

        return [
            'program' => $program,
            'years' => $years,
            'summary' => self::summary($subjects->filter(fn ($s) => $s->pivot->year_level && $s->pivot->semester)),
            'count' => $subjects->count(),
            'generatedAt' => now(),
            'generatedBy' => $request->user()->name,
        ];
    }

    /** The program's subjects as they stand in its curriculum, and grouped year → semester in the sheet's order. */
    private function laidOut(Program $program): array
    {
        $subjects = $program->subjects()->with('prerequisites:id,code')->get();

        // Each subject as it stands in this curriculum: its units, hours, standing, group and prerequisites
        // (the curriculum's own where it has them, otherwise the subject's).
        $prerequisites = $program->prerequisitesBySubject($subjects);
        $subjects->each(function (Subject $s) use ($prerequisites) {
            $s->entry = $s->curriculumValues();
            $s->entryPrerequisites = $prerequisites[$s->id]->pluck('code');
            $s->entryPrerequisiteIds = $prerequisites[$s->id]->pluck('id');
        });

        // Year → semester → subjects, in the sheet's order. Subjects without a year or semester come last.
        $years = $subjects
            ->sortBy(fn ($s) => sprintf('%02d-%d-%04d-%s', $s->pivot->year_level ?? 99, $s->pivot->semester ?? 9, $s->pivot->sort_order, $s->code))
            ->groupBy(fn ($s) => $s->pivot->year_level ?? 0)
            ->map(fn (Collection $inYear) => $inYear->groupBy(fn ($s) => $s->pivot->semester ?? 0));

        return ['subjects' => $subjects, 'years' => $years];
    }

    /**
     * Credit units and contact hours of a group of curriculum subjects. Non-credit subjects (an institutional
     * orientation) are left out of the totals and counted apart, as the sheet shows them in brackets.
     */
    public static function totals(Collection $subjects): array
    {
        $credit = $subjects->filter(fn ($s) => $s->is_credit);
        $values = fn (string $key, Collection $rows) => $rows->sum(fn ($s) => ($s->entry ?? $s->curriculumValues())[$key]);

        return [
            'lec_units' => (float) $values('lec_units', $credit),
            'lab_units' => (float) $values('lab_units', $credit),
            'lec_hours' => (int) $values('lec_hours', $credit),
            'lab_hours' => (int) $values('lab_hours', $credit),
            'units' => (float) $values('units', $credit),
            'non_credit' => (float) $values('units', $subjects->reject(fn ($s) => $s->is_credit)),
        ];
    }

    /**
     * Units per course group, in the sheet's order (A. General Education ... H. Institutional Orientation).
     * Non-credit groups are shown in brackets and left out of the total.
     *
     * @return array{groups: array<int, array{key: string, label: string, units: float, non_credit: bool}>, total: float}
     */
    public static function summary(Collection $subjects): array
    {
        $byGroup = $subjects->groupBy(fn ($s) => ($s->entry ?? $s->curriculumValues())['group']);
        $groups = [];
        foreach (Subject::COURSE_GROUPS as $key => $label) {
            $rows = $byGroup->get($key, collect());
            if ($rows->isEmpty()) {
                continue;
            }
            $groups[] = [
                'key' => $key, 'label' => $label,
                'units' => (float) $rows->sum(fn ($s) => ($s->entry ?? $s->curriculumValues())['units']),
                'non_credit' => $rows->every(fn ($s) => ! $s->is_credit),
            ];
        }

        return ['groups' => $groups, 'total' => (float) collect($groups)->reject(fn ($g) => $g['non_credit'])->sum('units')];
    }

    /** Place a subject in the curriculum (or move it, if it is already there). */
    public function store(Request $request, Program $program)
    {
        $data = $this->validated($request);
        $subject = Subject::findOrFail($data['subject_id']);
        $existing = $program->subjects()->where('subjects.id', $subject->id)->exists();

        $pivot = ['year_level' => $data['year_level'], 'semester' => $data['semester'],
            'course_group' => $data['course_group'] ?? $subject->guessCourseGroup(),
            'sort_order' => $existing ? $program->subjects()->where('subjects.id', $subject->id)->first()->pivot->sort_order : $this->nextOrder($program, $data)];
        $existing ? $program->subjects()->updateExistingPivot($subject->id, $pivot) : $program->subjects()->attach($subject->id, $pivot);

        $where = Subject::ordinal($data['year_level']) . ' year, ' . Subject::semesterLabel($data['semester']);
        AuditLogger::log('curriculum.placed', $subject, "Placed {$subject->code} in the {$program->code} curriculum: {$where}", null, $pivot);

        return redirect()->route('curriculum.show', $program)->with('success', "{$subject->code} is in the {$program->code} curriculum: {$where}.");
    }

    /**
     * Edit how a subject stands in this curriculum: year, semester, course group, and (for this program only)
     * units, contact hours, year standing and prerequisites. Empty units, hours or standing mean the subject's own.
     */
    public function update(Request $request, Program $program, Subject $subject)
    {
        abort_unless($program->subjects()->where('subjects.id', $subject->id)->exists(), 404);
        $data = $request->validate([
            'year_level' => ['required', 'integer', Rule::in(Subject::YEAR_LEVELS)],
            'semester' => ['required', 'integer', Rule::in(array_keys(Subject::SEMESTERS))],
            'course_group' => ['required', Rule::in(array_keys(Subject::COURSE_GROUPS))],
            'lec_units' => ['nullable', 'numeric', 'min:0', 'max:12'],
            'lab_units' => ['nullable', 'numeric', 'min:0', 'max:12'],
            'lec_hours' => ['nullable', 'integer', 'min:0', 'max:40'],
            'lab_hours' => ['nullable', 'integer', 'min:0', 'max:40'],
            'standing_year' => ['nullable', 'integer', Rule::in(Subject::YEAR_LEVELS)],
            'prerequisite_ids' => ['nullable', 'array', 'max:10'],
            'prerequisite_ids.*' => ['integer', 'exists:subjects,id', Rule::notIn([$subject->id])],
        ], ['prerequisite_ids.*.not_in' => 'A subject cannot be its own prerequisite.']);

        $blank = fn ($v) => $v === null || $v === '' ? null : $v;
        $pivot = [
            'year_level' => (int) $data['year_level'], 'semester' => (int) $data['semester'], 'course_group' => $data['course_group'],
            'lec_units' => $blank($data['lec_units'] ?? null), 'lab_units' => $blank($data['lab_units'] ?? null),
            'lec_hours' => $blank($data['lec_hours'] ?? null), 'lab_hours' => $blank($data['lab_hours'] ?? null),
            'standing_year' => $blank($data['standing_year'] ?? null), 'own_prerequisites' => true,
        ];

        \Illuminate\Support\Facades\DB::transaction(function () use ($program, $subject, $pivot, $data) {
            $program->subjects()->updateExistingPivot($subject->id, $pivot);
            self::setPrerequisites($program, $subject, $data['prerequisite_ids'] ?? []);
        });

        AuditLogger::log('curriculum.updated', $subject, "Updated {$subject->code} in the {$program->code} curriculum", null,
            $pivot + ['prerequisites' => Subject::whereIn('id', $data['prerequisite_ids'] ?? [])->pluck('code')->implode(', ') ?: 'None']);

        return redirect()->route('curriculum.show', $program)->with('success', "{$subject->code} updated in the {$program->code} curriculum.");
    }

    /** A curriculum entry's own prerequisites (for this program only). */
    public static function setPrerequisites(Program $program, Subject $subject, array $prerequisiteIds): void
    {
        $table = \Illuminate\Support\Facades\DB::table('curriculum_prerequisites');
        $table->where('program_id', $program->id)->where('subject_id', $subject->id)->delete();
        foreach (array_unique(array_map('intval', $prerequisiteIds)) as $id) {
            \Illuminate\Support\Facades\DB::table('curriculum_prerequisites')->insert([
                'program_id' => $program->id, 'subject_id' => $subject->id, 'prerequisite_id' => $id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    /** Take a subject out of the curriculum. A major subject needs at least one program, and classes keep theirs. */
    public function destroy(Program $program, Subject $subject)
    {
        abort_unless($program->subjects()->where('subjects.id', $subject->id)->exists(), 404);

        if ($subject->isMajor() && $subject->programs()->count() === 1) {
            return back()->with('error', "{$subject->code} is a major subject of {$program->code} only. Make it a minor subject, or add it to another program first.");
        }
        $classes = ClassOffering::where('subject_id', $subject->id)->where('program_id', $program->id)->pluck('class_code');
        if ($subject->isMajor() && $classes->isNotEmpty()) {
            return back()->with('error', "{$subject->code} still has {$program->code} classes ({$classes->implode(', ')}). Change those classes first.");
        }

        $program->subjects()->detach($subject->id);
        AuditLogger::log('curriculum.removed', $subject, "Took {$subject->code} out of the {$program->code} curriculum");

        return back()->with('success', "{$subject->code} was taken out of the {$program->code} curriculum.");
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'year_level' => ['required', 'integer', Rule::in(Subject::YEAR_LEVELS)],
            'semester' => ['required', 'integer', Rule::in(array_keys(Subject::SEMESTERS))],
            'course_group' => ['nullable', Rule::in(array_keys(Subject::COURSE_GROUPS))],
        ], [
            'subject_id.required' => 'Choose a subject.',
            'year_level.required' => 'Choose the year level.',
            'semester.required' => 'Choose the semester.',
        ]);
    }

    /** New subjects go at the end of their semester. */
    private function nextOrder(Program $program, array $data): int
    {
        return (int) $program->subjects()->wherePivot('year_level', $data['year_level'])->wherePivot('semester', $data['semester'])
            ->max('program_subject.sort_order') + 1;
    }
}
