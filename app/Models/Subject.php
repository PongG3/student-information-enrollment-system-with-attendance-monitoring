<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subject extends Model
{
    /** A program's specialized subject: only for the programs it is linked to. */
    public const MAJOR = 'major';

    /** General education and PE (Ethics, Purposive Communication, PE...): open to every program. */
    public const MINOR = 'minor';

    public const CATEGORIES = [self::MAJOR => 'Major', self::MINOR => 'Minor'];

    protected $fillable = ['code', 'title', 'units', 'lec_units', 'lab_units', 'lec_hours', 'lab_hours', 'is_credit',
        'category', 'year_level', 'standing_year', 'description', 'is_active'];

    /** Year levels a subject can be set for (empty = any year). */
    public const YEAR_LEVELS = [1, 2, 3, 4, 5, 6];

    /** Columns of a curriculum entry (program_subject). Empty units/hours/standing mean "the subject's own". */
    public const CURRICULUM_PIVOT = ['year_level', 'semester', 'sort_order', 'lec_units', 'lab_units', 'lec_hours', 'lab_hours',
        'standing_year', 'own_prerequisites', 'course_group'];

    /** Course groups of the curriculum summary, in the sheet's order. */
    public const COURSE_GROUPS = [
        'general' => 'General Education',
        'common' => 'Common Courses',
        'professional' => 'Professional Courses',
        'elective' => 'Professional Electives',
        'math' => 'Additional Math Requirement',
        'pe' => 'Physical Education',
        'nstp' => 'National Service Training Program',
        'orientation' => 'Institutional Orientation',
    ];

    /** The group a subject most likely belongs to, from its code and title (the curriculum can change it). */
    public function guessCourseGroup(): string
    {
        $prefix = strtok(strtoupper($this->code), ' ');

        return match (true) {
            $prefix === 'GNED' => 'general',
            $prefix === 'FITT' || str_starts_with($prefix, 'PE') => 'pe',
            $prefix === 'NSTP' => 'nstp',
            $prefix === 'CVSU' || ! $this->is_credit => 'orientation',
            in_array($prefix, ['MATH', 'STAT'], true) => 'math',
            str_contains(strtolower($this->title), 'elective') => 'elective',
            default => 'professional',
        };
    }

    /**
     * This subject as it stands in a program's curriculum (needs ->pivot from Program::subjects): the entry's own
     * units, hours and standing where it has them, otherwise the subject's.
     *
     * @return array{lec_units: float, lab_units: float, lec_hours: int, lab_hours: int, units: float, standing_year: ?int, group: string}
     */
    public function curriculumValues(): array
    {
        $p = $this->pivot;
        $lecU = (float) ($p?->lec_units ?? $this->lec_units);
        $labU = (float) ($p?->lab_units ?? $this->lab_units);

        return [
            'lec_units' => $lecU,
            'lab_units' => $labU,
            'lec_hours' => (int) ($p?->lec_hours ?? $this->lec_hours),
            'lab_hours' => (int) ($p?->lab_hours ?? $this->lab_hours),
            'units' => $lecU + $labU,
            'standing_year' => $p?->standing_year ?? $this->standing_year,
            'group' => $p?->course_group ?: $this->guessCourseGroup(),
        ];
    }

    /**
     * Prerequisites and year standing for a student of this program: the program's curriculum entry decides when it
     * has its own, otherwise the subject's own apply.
     *
     * @return array{prerequisites: \Illuminate\Support\Collection<int, Subject>, standing_year: ?int}
     */
    public function requirementsFor(?int $programId): array
    {
        $entry = $programId ? \Illuminate\Support\Facades\DB::table('program_subject')
            ->where('program_id', $programId)->where('subject_id', $this->id)->first() : null;

        $prerequisites = $entry && $entry->own_prerequisites
            ? Subject::whereIn('id', \Illuminate\Support\Facades\DB::table('curriculum_prerequisites')
                ->where('program_id', $programId)->where('subject_id', $this->id)->pluck('prerequisite_id'))->orderBy('code')->get()
            : $this->prerequisites;

        return ['prerequisites' => $prerequisites, 'standing_year' => $entry?->standing_year ?? $this->standing_year];
    }

    /** Semesters of a curriculum: 3 is the mid-year (summer) term. */
    public const SEMESTERS = [1 => 'First Semester', 2 => 'Second Semester', 3 => 'Mid-Year'];

    public static function semesterLabel(?int $semester): string
    {
        return self::SEMESTERS[$semester] ?? 'Any semester';
    }

    /** "FIRST YEAR", "SECOND YEAR"... as curriculum sheets head each year ("7TH YEAR" past the sixth). */
    public static function yearHeading(int $year): string
    {
        $names = [1 => 'First', 2 => 'Second', 3 => 'Third', 4 => 'Fourth', 5 => 'Fifth', 6 => 'Sixth'];

        return strtoupper(($names[$year] ?? self::ordinal($year)) . ' Year');
    }

    /** "1st", "2nd", "3rd", "4th"... */
    public static function ordinal(int $n): string
    {
        return $n . (in_array($n % 100, [11, 12, 13], true) ? 'th' : ([1 => 'st', 2 => 'nd', 3 => 'rd'][$n % 10] ?? 'th'));
    }

    /** "3rd year standing", or null when the subject needs none. */
    public function standingLabel(): ?string
    {
        return $this->standing_year ? self::ordinal($this->standing_year) . ' year standing' : null;
    }

    /** "3", or "[1]" for a non-credit subject, as on the curriculum sheet. */
    public function unitsLabel(float|string|null $value = null): string
    {
        $value = \App\Support\Num::number(($value ?? $this->units));

        return $this->is_credit ? $value : "[{$value}]";
    }

    protected $attributes = ['category' => self::MINOR];

    protected function casts(): array
    {
        return [
            'units' => 'decimal:1',
            'lec_units' => 'decimal:1',
            'lab_units' => 'decimal:1',
            'is_credit' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function classOfferings(): HasMany
    {
        return $this->hasMany(ClassOffering::class);
    }

    /** Programs a major subject belongs to (minor subjects have none). */
    public function programs(): BelongsToMany
    {
        return $this->belongsToMany(Program::class)->withPivot(self::CURRICULUM_PIVOT)->withTimestamps()->orderBy('code');
    }

    /** "Year 1", or "Any year" when it is not set. */
    public static function yearLabel(?int $year): string
    {
        return $year ? "Year {$year}" : 'Any year';
    }

    /**
     * Subjects students of this program can take (its curriculum, and every minor), and if a year is given, only
     * those set for that year or for any year. A subject in the program's curriculum uses the curriculum's year;
     * a minor outside it uses its own year.
     */
    public function scopeForProgram($query, ?int $programId, ?int $year = null)
    {
        return $query->where(function ($q) use ($programId, $year) {
            $q->where(fn ($minor) => $minor->where('category', self::MINOR)
                ->when($programId, fn ($m) => $m->whereDoesntHave('programs', fn ($p) => $p->where('programs.id', $programId)))
                ->when($year, fn ($y) => $y->where(fn ($w) => $w->whereNull('year_level')->orWhere('year_level', $year))))
              ->orWhereHas('programs', fn ($p) => $p->when($programId, fn ($w) => $w->where('programs.id', $programId))
                ->when($year, fn ($y) => $y->where(fn ($w) => $w->whereNull('program_subject.year_level')->orWhere('program_subject.year_level', $year))));
        });
    }

    /** Subjects that must be completed before this one (e.g. Programming 2 needs Programming 1). */
    public function prerequisites(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'subject_prerequisites', 'subject_id', 'prerequisite_id')
            ->withTimestamps()->orderBy('code');
    }

    /** Subjects that list this one as a prerequisite. */
    public function requiredFor(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class, 'subject_prerequisites', 'prerequisite_id', 'subject_id')->orderBy('code');
    }

    /** Would requiring $prerequisiteId for this subject create a loop (A needs B, B needs A)? */
    public function wouldLoop(int $prerequisiteId): bool
    {
        if ($prerequisiteId === $this->id) {
            return true;
        }

        // Walk down from the proposed prerequisite; finding this subject means a loop.
        $seen = [];
        $queue = [$prerequisiteId];
        while ($queue !== []) {
            $id = array_shift($queue);
            if (isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $next = \Illuminate\Support\Facades\DB::table('subject_prerequisites')->where('subject_id', $id)->pluck('prerequisite_id')->map(fn ($v) => (int) $v)->all();
            if (in_array($this->id, $next, true)) {
                return true;
            }
            array_push($queue, ...$next);
        }

        return false;
    }

    public function isMajor(): bool
    {
        return $this->category === self::MAJOR;
    }

    /** Minor subjects are open to every program. */
    public function isGeneral(): bool
    {
        return ! $this->isMajor();
    }

    /** May a student of this program take the subject? */
    public function isOpenTo(?int $programId): bool
    {
        return $this->isGeneral() || ($programId !== null && $this->programs->contains('id', $programId));
    }

    /** "BSCS, BSIT" for a major, "All programs" for a minor. */
    public function programsLabel(): string
    {
        return $this->isGeneral()
            ? 'All programs' . ($this->year_level ? " (Year {$this->year_level})" : '')
            : $this->programs->map(fn ($p) => $p->code . ($p->pivot?->year_level ? " (Year {$p->pivot->year_level})" : ''))->implode(', ');
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? 'Minor';
    }

    /** Subjects a program may take: its own majors plus every minor. */
    public function scopeOpenToProgram(Builder $query, ?int $programId): Builder
    {
        return $query->where(fn ($q) => $q->where('category', self::MINOR)
            ->when($programId, fn ($q2) => $q2->orWhereHas('programs', fn ($p) => $p->where('programs.id', $programId))));
    }
}
