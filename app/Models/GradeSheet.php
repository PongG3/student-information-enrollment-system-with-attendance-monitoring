<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The grades of one class: entered by its teacher (draft), submitted, then approved by the registrar (official,
 * shown to students) or returned to the teacher with a note. An approved sheet is changed only by returning it
 * with a reason.
 */
class GradeSheet extends Model
{
    public const DRAFT = 'draft';
    public const SUBMITTED = 'submitted';
    public const APPROVED = 'approved';
    public const RETURNED = 'returned';

    public const LABELS = [
        self::DRAFT => 'Draft', self::SUBMITTED => 'Submitted', self::APPROVED => 'Approved', self::RETURNED => 'Returned',
    ];

    protected $fillable = ['class_offering_id', 'status', 'submitted_by', 'submitted_at', 'reviewed_by', 'reviewed_at', 'return_note'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function classOffering(): BelongsTo
    {
        return $this->belongsTo(ClassOffering::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** The teacher can still change the grades. */
    public function isEditable(): bool
    {
        return in_array($this->status, [self::DRAFT, self::RETURNED], true);
    }

    public function label(): string
    {
        return self::LABELS[$this->status] ?? ucfirst($this->status);
    }
}
