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
        $subjects = $program->subjects()->with('prerequisites:id,code')->get();

        // Year → semester → subjects, in the sheet's order. Subjects without a year or semester come last.
        $years = $subjects
            ->sortBy(fn ($s) => sprintf('%02d-%d-%04d-%s', $s->pivot->year_level ?? 99, $s->pivot->semester ?? 9, $s->pivot->sort_order, $s->code))
            ->groupBy(fn ($s) => $s->pivot->year_level ?? 0)
            ->map(fn (Collection $inYear) => $inYear->groupBy(fn ($s) => $s->pivot->semester ?? 0));

        return view('curriculum.show', [
            'program' => $program,
            'years' => $years,
            'total' => $this->totals($subjects),
            'count' => $subjects->count(),
            'available' => Subject::where('is_active', true)->whereNotIn('id', $subjects->pluck('id'))->orderBy('code')->get(['id', 'code', 'title', 'category']),
            'programs' => Program::orderBy('code')->get(['id', 'code', 'name']),
            'canEdit' => in_array(auth()->user()->role, ['admin', 'registrar'], true),
        ]);
    }

    /** Units and contact hours of a group of subjects (non-credit subjects are shown in [brackets] and counted). */
    public static function totals(Collection $subjects): array
    {
        return [
            'lec_units' => (float) $subjects->sum('lec_units'),
            'lab_units' => (float) $subjects->sum('lab_units'),
            'lec_hours' => (int) $subjects->sum('lec_hours'),
            'lab_hours' => (int) $subjects->sum('lab_hours'),
            'units' => (float) $subjects->sum('units'),
        ];
    }

    /** Place a subject in the curriculum (or move it, if it is already there). */
    public function store(Request $request, Program $program)
    {
        $data = $this->validated($request);
        $subject = Subject::findOrFail($data['subject_id']);
        $existing = $program->subjects()->where('subjects.id', $subject->id)->exists();

        $pivot = ['year_level' => $data['year_level'], 'semester' => $data['semester'],
            'sort_order' => $existing ? $program->subjects()->where('subjects.id', $subject->id)->first()->pivot->sort_order : $this->nextOrder($program, $data)];
        $existing ? $program->subjects()->updateExistingPivot($subject->id, $pivot) : $program->subjects()->attach($subject->id, $pivot);

        $where = Subject::ordinal($data['year_level']) . ' year, ' . Subject::semesterLabel($data['semester']);
        AuditLogger::log('curriculum.placed', $subject, "Placed {$subject->code} in the {$program->code} curriculum: {$where}", null, $pivot);

        return redirect()->route('curriculum.show', $program)->with('success', "{$subject->code} is in the {$program->code} curriculum: {$where}.");
    }

    /** Move a subject to another year or semester. */
    public function update(Request $request, Program $program, Subject $subject)
    {
        $request->merge(['subject_id' => $subject->id]);

        return $this->store($request, $program);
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
