<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Student extends Model
{
    // Students are archived (soft-deleted), never removed, to keep academic history.
    use SoftDeletes;

    public const STATUS_ACTIVE = 'active';
    public const STATUS_INACTIVE = 'inactive';
    public const STATUS_GRADUATED = 'graduated';
    public const STATUS_WITHDRAWN = 'withdrawn';

    public const TYPE_NEW = 'new';
    public const TYPE_RETURNING = 'returning';
    public const TYPE_TRANSFEREE = 'transferee';

    protected $fillable = [
        'user_id', 'student_number', 'first_name', 'middle_name', 'last_name', 'suffix',
        'gender', 'birth_date', 'address', 'contact_number', 'email',
        'program_id', 'year_level', 'section', 'student_type', 'previous_school', 'photo_path', 'status', 'privacy_consent_at',
        'pending_photo_path', 'pending_photo_at', 'photo_rejected_reason', 'photo_rejected_at',
    ];

    protected function casts(): array
    {
        return ['birth_date' => 'date', 'privacy_consent_at' => 'datetime', 'pending_photo_at' => 'datetime', 'photo_rejected_at' => 'datetime', 'pending_email_at' => 'datetime', 'grades_seen_at' => 'datetime'];
    }

    /**
     * The student's login account shows "First Last" (top bar, emails, audit log). It is the record's name, so when
     * the registrar corrects the name on the record, or links an account, the account follows.
     */
    protected static function booted(): void
    {
        static::saved(function (Student $student) {
            if ($student->user_id && $student->wasChanged(['first_name', 'last_name', 'user_id'])) {
                $student->syncAccountName();
            }
        });
    }

    /** "First Last", the name a student's account shows. */
    public function accountName(): string
    {
        return trim($this->first_name . ' ' . $this->last_name);
    }

    public function syncAccountName(): void
    {
        $user = $this->user()->first();
        if ($user && $user->role === 'student' && $user->name !== $this->accountName()) {
            $user->forceFill(['name' => $this->accountName()])->save();
        }
    }

    /** "Last, First Middle Suffix" */
    protected function fullName(): Attribute
    {
        return Attribute::get(function () {
            $first = trim($this->first_name . ' ' . ($this->middle_name ?? ''));
            $name = $this->last_name . ', ' . $first;

            return $this->suffix ? $name . ' ' . $this->suffix : $name;
        });
    }

    /** Block section as people say it, e.g. "BSIT 1-A"; null when no section is set. */
    protected function blockSection(): Attribute
    {
        return Attribute::get(fn () => $this->section
            ? trim(($this->program?->code ?? '') . ' ' . $this->year_level . '-' . $this->section)
            : null);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    /** The staff member who archived this student (shown on the Archive page). */
    public function archiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'archived_by');
    }

    /** Take the student out of the Archive (from Student Records or the Archive page): back in the lists, not deleted. */
    public function restoreFromArchive(): void
    {
        $this->restore();
        $this->forceFill(['archived_by' => null])->save();

        \App\Support\AuditLogger::log('student.restored', $this, "Restored student {$this->student_number} ({$this->full_name}) from the archive");
    }

    public function guardians(): HasMany
    {
        return $this->hasMany(Guardian::class);
    }

    public function studentRequirements(): HasMany
    {
        return $this->hasMany(StudentRequirement::class);
    }

    /**
     * The year level and block the student was in during a term (kept with that term's enrollments), so past
     * documents do not change after a promotion. Without a term, or without classes in it: the current ones.
     *
     * @return array{year: int, section: ?string, block: ?string}  block e.g. "BSIT 1-A"
     */
    public function standingIn(?Term $term): array
    {
        $enrollment = $term ? $this->enrollments()->whereNotNull('year_level')
            ->whereHas('classOffering', fn ($q) => $q->where('term_id', $term->id))
            ->orderByRaw('case when status = ? then 0 else 1 end', [Enrollment::STATUS_ENROLLED])->orderBy('id')->first() : null;
        $year = (int) ($enrollment?->year_level ?? $this->year_level);
        $section = $enrollment ? $enrollment->section : $this->section;

        return ['year' => $year, 'section' => $section, 'block' => $section ? trim(($this->program?->code ?? '') . ' ' . $year . '-' . $section) : null];
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** Subjects completed at another school and accepted by the registrar. */
    public function creditedSubjects(): HasMany
    {
        return $this->hasMany(CreditedSubject::class);
    }

    public function attendanceRecords(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }
}
