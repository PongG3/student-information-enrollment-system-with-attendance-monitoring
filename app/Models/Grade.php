<?php

namespace App\Models;

use App\Support\GradeScale;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One student's grades in one class (midterm, final and the final rating), or INC / DRP. */
class Grade extends Model
{
    protected $fillable = ['enrollment_id', 'midterm', 'final', 'special', 'rating'];

    protected function casts(): array
    {
        return ['midterm' => 'float', 'final' => 'float', 'rating' => 'float'];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    /** Grades of sheets the registrar approved: the only ones students see and prerequisites count. */
    public function scopeOfficial(Builder $query): Builder
    {
        return $query->whereHas('enrollment.classOffering.gradeSheet', fn ($q) => $q->where('status', GradeSheet::APPROVED));
    }

    /** "1.75", "INC", "DRP" or "—". */
    public function mark(): string
    {
        return $this->special ?? GradeScale::format($this->rating);
    }

    public function remark(): string
    {
        return GradeScale::remark($this->rating, $this->special);
    }

    public function passed(): bool
    {
        return GradeScale::passed($this->rating, $this->special);
    }

    /** Has a midterm and a final grade, or INC / DRP. */
    public function isComplete(): bool
    {
        return $this->special !== null || ($this->midterm !== null && $this->final !== null);
    }
}
