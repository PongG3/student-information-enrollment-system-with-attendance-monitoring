<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceSession extends Model
{
    protected $fillable = ['class_offering_id', 'session_date', 'taken_by', 'locked_at', 'notes', 'no_class_reason'];

    /** Reasons a teacher can give for "No class" on a meeting day. */
    public const NO_CLASS_REASONS = ['Class suspension', 'Holiday', 'Teacher absent', 'School activity', 'Other'];

    /** The class did not meet that day (marked by the teacher); the sheet has no student records. */
    public function isNoClass(): bool
    {
        return filled($this->no_class_reason);
    }

    /** Sheets where the class actually met (not marked "No class"). */
    public function scopeHeld($query)
    {
        return $query->whereNull('no_class_reason');
    }

    protected function casts(): array
    {
        return [
            'session_date' => 'date',
            'locked_at' => 'datetime',
        ];
    }

    public function classOffering(): BelongsTo
    {
        return $this->belongsTo(ClassOffering::class);
    }

    public function takenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_by');
    }

    public function records(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }
}
