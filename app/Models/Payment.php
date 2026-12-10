<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A payment, recorded by the registrar's office with the number of the official receipt it issued. A wrong payment
 * is voided with a reason, never deleted, so every receipt number stays accounted for.
 */
class Payment extends Model
{
    public const METHODS = ['cash' => 'Cash', 'bank' => 'Bank deposit', 'ewallet' => 'GCash / e-wallet', 'check' => 'Check'];

    /** What the payment is for. "Other" comes with a short description (purpose_note). */
    public const PURPOSES = [
        'tuition' => 'Tuition and fees',
        'downpayment' => 'Down payment',
        'midterm' => 'Midterm installment',
        'final' => 'Final installment',
        'other' => 'Other',
    ];

    protected $fillable = ['student_id', 'term_id', 'receipt_number', 'amount', 'purpose', 'purpose_note', 'paid_on', 'method', 'reference', 'recorded_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'paid_on' => 'date', 'voided_at' => 'datetime'];
    }

    /** Payments that count (not voided). */
    public function scopeValid(Builder $query): Builder
    {
        return $query->whereNull('voided_at');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    /** e.g. "Down payment", or for Other its description: "ID replacement". */
    public function purposeLabel(): string
    {
        if ($this->purpose === 'other' && filled($this->purpose_note)) {
            return $this->purpose_note;
        }

        return self::PURPOSES[$this->purpose] ?? self::PURPOSES['tuition'];
    }

    public function methodLabel(): string
    {
        return self::METHODS[$this->method] ?? ucfirst($this->method);
    }
}
