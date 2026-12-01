<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A teacher's report that an enrolled student is dropping a class (stopped attending, asked to drop...).
 * The registrar confirms it (the enrollment is dropped) or declines it (the student stays enrolled).
 */
class DropReport extends Model
{
    public const PENDING = 'pending';
    public const CONFIRMED = 'confirmed';
    public const DECLINED = 'declined';

    public const REASONS = ['Stopped attending', 'Student asked to drop', 'Other'];

    protected $fillable = ['enrollment_id', 'reported_by', 'reason', 'note', 'status', 'decided_by', 'decided_at', 'decision_note'];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** "Stopped attending: absent since Nov 3". */
    public function summary(): string
    {
        return $this->reason . ($this->note ? ": {$this->note}" : '');
    }

    /** Reports still waiting for the registrar, for students still enrolled (a drop done another way closes them). */
    public function scopeWaiting(Builder $query): Builder
    {
        return $query->where('status', self::PENDING)
            ->whereHas('enrollment', fn ($e) => $e->where('status', Enrollment::STATUS_ENROLLED)
                ->whereHas('classOffering.term', fn ($t) => $t->whereNull('closed_at')));
    }
}
