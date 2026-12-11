<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Enrollment extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_ENROLLED = 'enrolled';
    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PENDING, self::STATUS_APPROVED, self::STATUS_REJECTED,
        self::STATUS_ENROLLED, self::STATUS_CANCELLED,
    ];

    protected $fillable = [
        'student_id', 'class_offering_id', 'status', 'requested_by', 'requested_at',
        'reviewed_by', 'reviewed_at', 'enrolled_at', 'dropped_at', 'status_reason', 'year_level', 'section',
    ];

    /**
     * The student's year level and block are kept with the enrollment: taken when it is made, and again when it
     * becomes official (a request made before a promotion counts in the new year level). Later promotions do not
     * change it, so past documents keep showing the year level of that term.
     */
    protected static function booted(): void
    {
        static::saving(function (Enrollment $enrollment) {
            $fresh = $enrollment->year_level === null
                || ($enrollment->isDirty('status') && $enrollment->status === self::STATUS_ENROLLED);
            if ($fresh && ($student = Student::withTrashed()->find($enrollment->student_id))) {
                $enrollment->year_level = $student->year_level;
                $enrollment->section = $student->section;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'enrolled_at' => 'datetime',
            'dropped_at' => 'datetime',
        ];
    }

    /**
     * Enrollments with an official grade: the registrar approved the class's grade sheet. Only these count for students,
     * prerequisites and reports. Pass $approvedAfter to keep grades approved after that moment.
     */
    public function scopeWithOfficialGrade(Builder $query, ?\DateTimeInterface $approvedAfter = null): Builder
    {
        return $query->whereHas('grade')->whereHas('classOffering.gradeSheet', fn ($q) => $q->where('status', GradeSheet::APPROVED)
            ->when($approvedAfter, fn ($q) => $q->where('reviewed_at', '>', $approvedAfter)));
    }

    /** The same check on a loaded enrollment (load grade and classOffering.gradeSheet first). */
    public function hasOfficialGrade(): bool
    {
        return $this->grade !== null && $this->classOffering->gradesApproved();
    }

    /** Enrollments that hold a seat in the class. */
    public function scopeHoldingSeat(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_APPROVED, self::STATUS_ENROLLED]);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withTrashed();
    }

    public function classOffering(): BelongsTo
    {
        return $this->belongsTo(ClassOffering::class);
    }

    public function grade(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Grade::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
