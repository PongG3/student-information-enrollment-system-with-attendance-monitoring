<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection as BaseCollection;
use Illuminate\Support\Facades\DB;

class Program extends Model
{
    protected $fillable = ['code', 'name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function students(): HasMany
    {
        return $this->hasMany(Student::class);
    }

    /** Classes offered for this program's blocks. */
    public function classOfferings(): HasMany
    {
        return $this->hasMany(ClassOffering::class);
    }

    /**
     * A program can be deleted only while nothing uses it: no students (archived ones included) and no classes.
     * Its curriculum and fees go with it. A program in use is retired by setting it to Inactive instead.
     */
    public function isInUse(): bool
    {
        return $this->students()->withTrashed()->exists() || $this->classOfferings()->exists();
    }

    /** Subjects in this program's curriculum (general subjects are not listed here). */
    public function subjects(): BelongsToMany
    {
        return $this->belongsToMany(Subject::class)->withPivot(Subject::CURRICULUM_PIVOT)->withTimestamps();
    }

    /**
     * Each curriculum subject's prerequisites as this program has them: the curriculum's own where set, otherwise the
     * subject's. Takes $program->subjects()->with('prerequisites:id,code')->get(); gives subject id => [['id', 'code'], ...].
     */
    public function prerequisitesBySubject(Collection $subjects): BaseCollection
    {
        $own = DB::table('curriculum_prerequisites as cp')->join('subjects as s', 's.id', '=', 'cp.prerequisite_id')
            ->where('cp.program_id', $this->id)->orderBy('s.code')->get(['cp.subject_id', 's.id', 's.code'])->groupBy('subject_id');

        return $subjects->toBase()->mapWithKeys(fn (Subject $s) => [$s->id => ($s->pivot->own_prerequisites ? ($own->get($s->id) ?? collect()) : $s->prerequisites)
            ->map(fn ($p) => ['id' => (int) $p->id, 'code' => $p->code])->values()]);
    }
}
