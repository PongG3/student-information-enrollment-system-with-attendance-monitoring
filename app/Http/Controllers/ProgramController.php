<?php

namespace App\Http\Controllers;

use App\Models\Program;
use App\Support\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Support\Like;

class ProgramController extends Controller
{
    public function index(Request $request)
    {
        // Archived students and classes count too: a program with any of them cannot be deleted.
        $programs = Program::withCount(['students', 'students as all_students_count' => fn ($q) => $q->withTrashed(), 'classOfferings'])
            ->when($request->filled('search'), function ($query) use ($request) {
                $like = Like::contains($request->input('search'));
                $query->where(fn ($w) => $w->where('code', 'like', $like)->orWhere('name', 'like', $like));
            })
            ->orderBy('code')
            ->paginate(15)
            ->withQueryString();

        return view('programs.index', compact('programs'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $program = Program::create($data);

        AuditLogger::log('program.created', $program, "Created program {$program->code}", null, $data);

        return redirect()->route('programs.index')->with('success', 'Program added.');
    }

    public function update(Request $request, Program $program)
    {
        $data = $this->validated($request, $program);
        $old = $program->only(['code', 'name', 'is_active']);
        $program->update($data);

        AuditLogger::log('program.updated', $program, "Updated program {$program->code}", $old, $data);

        return redirect()->route('programs.index')->with('success', 'Program updated.');
    }

    /** Delete a program nothing uses (see Program::isInUse); its curriculum and fees go with it. */
    public function destroy(Program $program)
    {
        if ($program->isInUse()) {
            return redirect()->route('programs.index')->with('error',
                "{$program->code} has students or classes, so it cannot be deleted. Set it to Inactive instead: it stays on their records but cannot be chosen for new students.");
        }

        $old = $program->only(['code', 'name', 'is_active']);
        $program->delete();

        AuditLogger::log('program.deleted', null, "Deleted program {$old['code']} ({$old['name']})", $old, null);

        return redirect()->route('programs.index')->with('success', "Program {$old['code']} deleted.");
    }

    private function validated(Request $request, ?Program $program = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $data = $request->validate([
            'code' => ['required', 'max:20', 'regex:/^[A-Z0-9\-]+$/', Rule::unique('programs', 'code')->ignore($program)],
            'name' => ['required', 'string', 'max:150'],
        ], ['code.regex' => 'Use letters, numbers and dashes only.']);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
