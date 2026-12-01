<x-app-layout title="Subject Management" subtitle="Subjects that can be offered as classes.">
    <x-slot:actions>
        {{-- Each program's curriculum, year by year and semester by semester. --}}
        <div class="dropdown">
            <button type="button" class="btn btn-outline-secondary dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"><x-icon name="layers" :size="16" /> Curriculum</button>
            <ul class="dropdown-menu dropdown-menu-end">
                @foreach ($programs as $program)
                    <li><a class="dropdown-item" href="{{ route('curriculum.show', $program) }}">{{ $program->code }} · {{ $program->name }}</a></li>
                @endforeach
            </ul>
        </div>
        <button type="button" class="btn btn-navy" data-bs-toggle="modal" data-bs-target="#subjectModal"><x-icon name="plus" :size="16" /> Add subject</button>
    </x-slot:actions>

    <div class="card-sies">
        <div class="card-header-sies">
            {{-- Live: results update as you type (after a short pause) and when any filter changes. --}}
            <form method="GET" action="{{ route('subjects.index') }}" class="filter-bar" role="search" aria-label="Filter subjects" data-live-filter>
                <input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="Search code or title" aria-label="Search code or title">
                <select name="category" class="form-select" aria-label="Category">
                    <option value="">Major and minor</option>
                    @foreach (\App\Models\Subject::CATEGORIES as $value => $label)
                        <option value="{{ $value }}" @selected(request('category') === $value)>{{ $label }} subjects</option>
                    @endforeach
                </select>
                {{-- Which subjects students of a program (and year) can take: its majors plus every minor. --}}
                <select name="program" class="form-select" aria-label="Program">
                    <option value="">All programs</option>
                    @foreach ($programs as $program)
                        <option value="{{ $program->id }}" @selected((string) request('program') === (string) $program->id)>{{ $program->code }} · {{ $program->name }}</option>
                    @endforeach
                </select>
                <select name="year" class="form-select" aria-label="Year level">
                    <option value="">All year levels</option>
                    @foreach (\App\Models\Subject::YEAR_LEVELS as $year)
                        <option value="{{ $year }}" @selected((string) request('year') === (string) $year)>Year {{ $year }}</option>
                    @endforeach
                </select>
                <noscript><button class="btn btn-outline-secondary btn-sm-sies">Filter</button></noscript>
                <span data-live-region="clear">@if (request()->hasAny(['search', 'category', 'program', 'year'])) <a href="{{ route('subjects.index') }}" class="btn btn-link btn-sm p-0 small" data-live-clear>Clear</a> @endif</span>
            </form>
        </div>

        <span class="visually-hidden" data-live-region="status" aria-live="polite">{{ number_format($subjects->total()) }} {{ \Illuminate\Support\Str::plural('subject', $subjects->total()) }} found</span>
        <div class="live-results" data-live-region="results">
        @if ($subjects->isEmpty())
            @if (request()->hasAny(['search', 'category', 'program', 'year']))
                <x-empty-state message="Nothing matches your filters." />
            @else
                <x-empty-state icon="book" message="No subjects yet.">
                    <button type="button" class="btn btn-navy btn-sm-sies" data-bs-toggle="modal" data-bs-target="#subjectModal"><x-icon name="plus" :size="14" /> Add subject</button>
                </x-empty-state>
            @endif
        @else
            <div class="table-responsive" data-fit-viewport>
                <table class="table table-sies table-hover">
                    <thead><tr><th scope="col">Code</th><th scope="col">Title</th><th scope="col">Units</th><th scope="col">Category</th><th scope="col">Programs &amp; year</th><th scope="col">Classes</th><th scope="col">Status</th><th scope="col" class="text-end">Actions</th></tr></thead>
                    <tbody>
                        @foreach ($subjects as $subject)
                            <tr>
                                <td class="fw-semibold">{{ $subject->code }}</td>
                                <td>
                                    {{ $subject->title }}
                                    @if ($subject->prerequisites->isNotEmpty())
                                        <div class="small text-secondary">Needs {{ $subject->prerequisites->pluck('code')->implode(', ') }}</div>
                                    @endif
                                </td>
                                <td class="text-nowrap">
                                    {{ $subject->unitsLabel() }}
                                    @if ((float) $subject->lab_units > 0)<div class="small text-secondary">{{ $subject->unitsLabel($subject->lec_units) }} lec + {{ $subject->unitsLabel($subject->lab_units) }} lab</div>@endif
                                </td>
                                <td><span class="category-badge is-{{ $subject->category }}">{{ $subject->categoryLabel() }}</span></td>
                                <td>
                                    {{-- Each program with the year level its students take the subject in. --}}
                                    @if ($subject->isGeneral())
                                        <span class="text-secondary small">All programs · {{ \App\Models\Subject::yearLabel($subject->year_level) }}</span>
                                    @else
                                        @foreach ($subject->programs as $program)<span class="program-chip">{{ $program->code }}<span class="program-chip-year">{{ $program->pivot->year_level ? 'Y' . $program->pivot->year_level : 'Any' }}</span></span>@endforeach
                                    @endif
                                </td>
                                <td>{{ $subject->class_offerings_count }}</td>
                                <td><x-status-badge :value="$subject->is_active ? 'active' : 'inactive'" /></td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-outline-secondary btn-sm-sies"
                                        data-bs-toggle="modal" data-bs-target="#subjectModal"
                                        data-id="{{ $subject->id }}"
                                        data-action="{{ route('subjects.update', $subject) }}"
                                        data-values="{{ json_encode(['code' => $subject->code, 'title' => $subject->title, 'lec_units' => (float) $subject->lec_units, 'lab_units' => (float) $subject->lab_units, 'lec_hours' => $subject->lec_hours, 'lab_hours' => $subject->lab_hours, 'non_credit' => ! $subject->is_credit, 'standing_year' => $subject->standing_year, 'description' => $subject->description, 'category' => $subject->category, 'year_level' => $subject->year_level, 'is_active' => $subject->is_active, 'program_ids' => $subject->programs->pluck('id')->all(), 'prerequisite_ids' => $subject->prerequisites->pluck('id')->all()]
                                            + $programs->mapWithKeys(fn ($p) => ['program_years[' . $p->id . ']' => $subject->programs->firstWhere('id', $p->id)?->pivot->year_level])->all()
                                            + $programs->mapWithKeys(fn ($p) => ['program_semesters[' . $p->id . ']' => $subject->programs->firstWhere('id', $p->id)?->pivot->semester])->all()) }}">Edit</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <x-table-footer :items="$subjects" noun="subject" />
        @endif
        </div>
    </div>

    <x-form-modal id="subjectModal" add-title="Add subject" edit-title="Edit subject"
        :store-url="route('subjects.store')" :update-url="route('subjects.update', '__ID__')" size="modal-lg">
        {{-- Two columns: what the subject is (left), who may take it (right). --}}
        <div class="row g-4">
        <div class="col-md-6">
        <x-field name="code" label="Subject code" required maxlength="20" placeholder="e.g. DCIT 22" />
        <x-field name="title" label="Subject title" required maxlength="150" />
        {{-- As on the curriculum sheet: credit units and contact hours, lecture and laboratory. --}}
        <div class="row g-2 units-grid">
            <div class="col-6 col-sm-3"><x-field name="lec_units" type="number" label="Lec units" required step="0.5" min="0" max="12" /></div>
            <div class="col-6 col-sm-3"><x-field name="lab_units" type="number" label="Lab units" step="0.5" min="0" max="12" /></div>
            <div class="col-6 col-sm-3"><x-field name="lec_hours" type="number" label="Lec hours" step="1" min="0" max="40" /></div>
            <div class="col-6 col-sm-3"><x-field name="lab_hours" type="number" label="Lab hours" step="1" min="0" max="40" /></div>
        </div>
        <div class="form-text mt-n2 mb-3">Units = lecture + laboratory units. Hours are contact hours a week.</div>
        <x-check name="non_credit" label="Non-credit subject" :checked="false" help="Shown as [1] on the curriculum, e.g. an institutional orientation." />
        <div class="mb-3">
            <label for="standing_year" class="form-label fw-semibold small">Year standing needed</label>
            <select id="standing_year" name="standing_year" class="form-select">
                <option value="">None</option>
                @foreach (\App\Models\Subject::YEAR_LEVELS as $year)
                    <option value="{{ $year }}" @selected((string) old('standing_year') === (string) $year)>{{ \App\Models\Subject::ordinal($year) }} year standing</option>
                @endforeach
            </select>
            <div class="form-text">Students below this year cannot enroll in it (e.g. Methods of Research: 3rd year standing).</div>
        </div>
        <x-field name="description" type="textarea" label="Description (optional)" maxlength="1000" />
        <x-check name="is_active" label="Active" :checked="true" help="Inactive subjects cannot be used for new classes." />
        </div>
        <div class="col-md-6">
        <fieldset class="mb-3" data-category-choice>
            <legend class="form-label mb-1">Category <span class="text-danger">*</span></legend>
            <div class="category-choice">
                <label class="category-option">
                    <input class="form-check-input" type="radio" name="category" value="major" @checked(old('category') === 'major')>
                    <span><strong>Major</strong><span class="d-block small text-secondary">A program's specialized subject, only for the programs you choose.</span></span>
                </label>
                <label class="category-option">
                    <input class="form-check-input" type="radio" name="category" value="minor" @checked(old('category', 'minor') === 'minor')>
                    <span><strong>Minor</strong><span class="d-block small text-secondary">General education or PE (Ethics, Purposive Communication...), open to every program.</span></span>
                </label>
            </div>
        </fieldset>
        <fieldset class="mb-3" data-major-only>
            <legend class="form-label mb-1">Programs <span class="text-danger">*</span></legend>
            <div class="form-text mt-0 mb-2">Tick every program whose curriculum has this major subject, with the year and semester its students take it in.</div>
            <div class="program-checks">
                @foreach ($programs as $program)
                    <div class="d-flex align-items-center gap-2 program-year-row">
                        <div class="form-check flex-grow-1 mb-0 min-w-0">
                            <input class="form-check-input" type="checkbox" name="program_ids[]" value="{{ $program->id }}" id="subjectProgram{{ $program->id }}"
                                @checked(in_array((string) $program->id, array_map('strval', (array) old('program_ids', [])), true))>
                            <label class="form-check-label" for="subjectProgram{{ $program->id }}"><strong>{{ $program->code }}</strong> <span class="text-secondary small">{{ $program->name }}</span></label>
                        </div>
                        <select name="program_years[{{ $program->id }}]" class="form-select form-select-sm program-year-select" data-program-year="{{ $program->id }}" aria-label="Year level in {{ $program->code }}">
                            <option value="">Any year</option>
                            @foreach (\App\Models\Subject::YEAR_LEVELS as $year)
                                <option value="{{ $year }}" @selected((string) old("program_years.{$program->id}") === (string) $year)>Year {{ $year }}</option>
                            @endforeach
                        </select>
                        <select name="program_semesters[{{ $program->id }}]" class="form-select form-select-sm program-year-select" data-program-year="{{ $program->id }}" aria-label="Semester in {{ $program->code }}">
                            <option value="">Any sem</option>
                            <option value="1" @selected((string) old("program_semesters.{$program->id}") === '1')>1st sem</option>
                            <option value="2" @selected((string) old("program_semesters.{$program->id}") === '2')>2nd sem</option>
                            <option value="3" @selected((string) old("program_semesters.{$program->id}") === '3')>Mid-year</option>
                        </select>
                    </div>
                @endforeach
            </div>
            @error('program_ids')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </fieldset>
        <div class="mb-3" data-minor-only>
            <label for="year_level" class="form-label fw-semibold small">Year level</label>
            <select id="year_level" name="year_level" class="form-select">
                <option value="">Any year</option>
                @foreach (\App\Models\Subject::YEAR_LEVELS as $year)
                    <option value="{{ $year }}" @selected((string) old('year_level') === (string) $year)>Year {{ $year }}</option>
                @endforeach
            </select>
            <div class="form-text">The year students of every program usually take it.</div>
        </div>
        <fieldset class="mb-3">
            <legend class="form-label mb-1">Prerequisites <span class="text-secondary fw-normal small">(optional)</span></legend>
            <div class="form-text mt-0 mb-2">Subjects a student must have completed in an earlier term, e.g. Programming 1 before Programming 2.</div>
            <div class="program-checks prerequisite-checks">
                @foreach ($allSubjects as $option)
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="prerequisite_ids[]" value="{{ $option->id }}" id="subjectPrereq{{ $option->id }}"
                            @checked(in_array((string) $option->id, array_map('strval', (array) old('prerequisite_ids', [])), true))>
                        <label class="form-check-label" for="subjectPrereq{{ $option->id }}"><strong>{{ $option->code }}</strong> <span class="text-secondary small">{{ $option->title }}</span></label>
                    </div>
                @endforeach
            </div>
            @error('prerequisite_ids')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </fieldset>
        </div>
        </div>
    </x-form-modal>
</x-app-layout>
