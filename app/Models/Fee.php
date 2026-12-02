<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One fee of a term: tuition per unit, a fixed fee per term, or a fee per laboratory subject. */
class Fee extends Model
{
    public const PER_UNIT = 'per_unit';
    public const PER_TERM = 'per_term';
    public const PER_LAB_SUBJECT = 'per_lab_subject';

    /** basis => [label, how the amount is read] */
    public const BASES = [
        self::PER_UNIT => ['Per unit', 'per unit'],
        self::PER_TERM => ['Per semester', 'per semester'],
        self::PER_LAB_SUBJECT => ['Per laboratory subject', 'per lab subject'],
    ];

    protected $fillable = ['term_id', 'program_id', 'name', 'basis', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function basisLabel(): string
    {
        return self::BASES[$this->basis][0] ?? $this->basis;
    }
}
