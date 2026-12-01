<?php

namespace App\Http\Controllers;

use App\Models\ClassOffering;
use App\Models\Program;
use App\Models\Subject;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Support\Like;

class SubjectController extends Controller
{
    public function index(Request $request)
    {
        $subjects = Subject::with(['programs', 'prerequisites'])->withCount('classOfferings')
            ->when($request->filled('search'), function ($query) use ($request) {
                $like = Like::contains($request->input('search'));
                $query->where(fn ($w) => $w->where('code', 'like', $like)->orWhere('title', 'like', $like));
            })
            ->when(in_array($request->input('category'), array_keys(Subject::CATEGORIES), true), fn ($q) => $q->where('category', $request->input('category')))
            // Program and year level: the subjects students of that program (and year) can take — the program's
            // majors and every minor, each set for that year or for any year.
            ->when($request->filled('program') || $request->filled('year'), fn ($q) => $q->forProgram(
                $request->filled('program') ? (int) $request->input('program') : null,
                in_array((int) $request->input('year'), Subject::YEAR_LEVELS, true) ? (int) $request->input('year') : null,
            ))
            ->orderBy('code')
            ->paginate(15)
            ->withQueryString();

        return view('subjects.index', [
            'subjects' => $subjects,
            'programs' => Program::orderBy('code')->get(),
            'allSubjects' => Subject::orderBy('code')->get(['id', 'code', 'title']),
        ]);
    }

    public function store(Request $request)
    {
        [$data, $programIds, $prerequisiteIds] = $this->validated($request);
        $subject = Subject::create($data);
        $subject->programs()->sync($programIds);
        $subject->prerequisites()->sync($prerequisiteIds);

        AuditLogger::log('subject.created', $subject, "Created subject {$subject->code}", null, $data + [
            'programs' => $subject->load('programs')->programsLabel(),
            'prerequisites' => $subject->load('prerequisites')->prerequisites->pluck('code')->implode(', ') ?: 'None',
        ]);

        return redirect()->route('subjects.index')->with('success', 'Subject added.');
    }

    public function update(Request $request, Subject $subject)
    {
        [$data, $programIds, $prerequisiteIds] = $this->validated($request, $subject);
        $old = $subject->only(['code', 'title', 'units', 'category', 'description', 'is_active']) + [
            'programs' => $subject->programsLabel(),
            'prerequisites' => $subject->prerequisites->pluck('code')->implode(', ') ?: 'None',
        ];
        $subject->update($data);
        // A minor subject's place in each curriculum is kept as it is (it is set on the program's Curriculum page).
        if ($subject->isMajor()) {
            $subject->programs()->sync($programIds);
        }
        $subject->prerequisites()->sync($prerequisiteIds);

        AuditLogger::log('subject.updated', $subject, "Updated subject {$subject->code}", $old, $data + [
            'programs' => $subject->load('programs')->programsLabel(),
            'prerequisites' => $subject->load('prerequisites')->prerequisites->pluck('code')->implode(', ') ?: 'None',
        ]);

        return redirect()->route('subjects.index')->with('success', 'Subject updated.');
    }

    private function validated(Request $request, ?Subject $subject = null): array
    {
        // Codes are written as on the curriculum sheet ("GNED 02", "COSC 200A"): capitals, one space at most in a row.
        $request->merge(['code' => preg_replace('/\s+/', ' ', strtoupper(trim((string) $request->input('code'))))]);
        // Only total units given (older forms, imports): they are all lecture units.
        if (! $request->filled('lec_units') && $request->filled('units')) {
            $request->merge(['lec_units' => $request->input('units'), 'lec_hours' => $request->input('lec_hours', (int) round((float) $request->input('units')))]);
        }

        $data = $request->validate([
            'code' => ['required', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9 \-]*$/', Rule::unique('subjects', 'code')->ignore($subject)],
            'title' => ['required', 'string', 'max:150'],
            // Credit units and contact hours, lecture and laboratory. Total units = lecture + laboratory.
            'lec_units' => ['required', 'numeric', 'min:0', 'max:12'],
            'lab_units' => ['nullable', 'numeric', 'min:0', 'max:12'],
            'lec_hours' => ['nullable', 'integer', 'min:0', 'max:40'],
            'lab_hours' => ['nullable', 'integer', 'min:0', 'max:40'],
            'standing_year' => ['nullable', 'integer', Rule::in(Subject::YEAR_LEVELS)],
            'program_semesters' => ['nullable', 'array'],
            'program_semesters.*' => ['nullable', 'integer', Rule::in(array_keys(Subject::SEMESTERS))],
            'description' => ['nullable', 'string', 'max:1000'],
            'category' => ['nullable', Rule::in(array_keys(Subject::CATEGORIES))],
            'program_ids' => ['nullable', 'array'],
            'program_ids.*' => ['integer', 'exists:programs,id'],
            // Year level: one for a minor subject, one per ticked program for a major (empty = any year).
            'year_level' => ['nullable', 'integer', Rule::in(Subject::YEAR_LEVELS)],
            'program_years' => ['nullable', 'array'],
            'program_years.*' => ['nullable', 'integer', Rule::in(Subject::YEAR_LEVELS)],
            'prerequisite_ids' => ['nullable', 'array', 'max:10'],
            'prerequisite_ids.*' => ['integer', 'exists:subjects,id'],
        ], [
            'code.regex' => 'Use letters, numbers, spaces and dashes only (e.g. GNED 02).',
            'lec_units.required' => 'Enter the lecture units (0 if there are none).',
            'prerequisite_ids.max' => 'Choose at most 10 prerequisites.',
        ]);

        $programIds = array_values(array_unique(array_map('intval', $data['program_ids'] ?? [])));
        $prerequisiteIds = array_values(array_unique(array_map('intval', $data['prerequisite_ids'] ?? [])));
        $programYears = $data['program_years'] ?? [];
        $programSemesters = $data['program_semesters'] ?? [];
        unset($data['program_ids'], $data['prerequisite_ids'], $data['program_years'], $data['program_semesters']);
        $data['year_level'] = isset($data['year_level']) && $data['year_level'] !== '' ? (int) $data['year_level'] : null;
        $data['standing_year'] = isset($data['standing_year']) && $data['standing_year'] !== '' ? (int) $data['standing_year'] : null;

        // Units = lecture + laboratory units; hours default to 0. A non-credit subject is shown as [units].
        $data['lab_units'] = (float) ($data['lab_units'] ?? 0);
        $data['lec_units'] = (float) $data['lec_units'];
        $data['lec_hours'] = (int) ($data['lec_hours'] ?? 0);
        $data['lab_hours'] = (int) ($data['lab_hours'] ?? 0);
        $data['units'] = $data['lec_units'] + $data['lab_units'];
        if ($data['units'] < 0.5) {
            throw ValidationException::withMessages(['lec_units' => 'A subject needs at least 0.5 units (lecture and laboratory together).']);
        }
        $data['is_credit'] = ! $request->boolean('non_credit');

        // A subject cannot need itself, and prerequisites cannot go in a circle (A needs B, B needs A).
        if ($subject) {
            foreach ($prerequisiteIds as $id) {
                if ($subject->wouldLoop($id)) {
                    $code = Subject::find($id)?->code;
                    throw ValidationException::withMessages(['prerequisite_ids' => $id === $subject->id
                        ? 'A subject cannot be its own prerequisite.'
                        : "{$code} already needs {$subject->code} (directly or through other subjects), so it cannot also be its prerequisite."]);
                }
            }
        }

        // Major = a program's own subject (needs its programs); minor = general education, open to all.
        $data['category'] ??= $programIds === [] ? Subject::MINOR : Subject::MAJOR;
        if ($data['category'] === Subject::MAJOR && $programIds === []) {
            throw ValidationException::withMessages(['program_ids' => 'A major subject needs at least one program. Tick the programs it belongs to.']);
        }
        if ($data['category'] === Subject::MINOR) {
            $programIds = [];
        } else {
            $data['year_level'] = null;   // a major subject's year is set per program
        }
        $data['is_active'] = $request->boolean('is_active');

        // A program cannot be taken off while this subject still has classes for that program's blocks.
        if ($subject && $programIds !== []) {
            $stranded = ClassOffering::with('program')->where('subject_id', $subject->id)
                ->whereNotNull('program_id')->whereNotIn('program_id', $programIds)->get();
            if ($stranded->isNotEmpty()) {
                throw ValidationException::withMessages(['program_ids' => sprintf(
                    '%s still has classes for %s (%s). Change those classes first, or keep the program.',
                    $subject->code, $stranded->pluck('program.code')->unique()->implode(', '), $stranded->pluck('class_code')->implode(', '),
                )]);
            }
        }

        // Each program with its year level and semester, ready for sync(): [program id => ['year_level' => 2, 'semester' => 1]].
        $programs = collect($programIds)->mapWithKeys(fn ($id) => [$id => [
            'year_level' => isset($programYears[$id]) && $programYears[$id] !== '' ? (int) $programYears[$id] : null,
            'semester' => isset($programSemesters[$id]) && $programSemesters[$id] !== '' ? (int) $programSemesters[$id] : null,
        ]])->all();

        return [$data, $programs, $prerequisiteIds];
    }
}
