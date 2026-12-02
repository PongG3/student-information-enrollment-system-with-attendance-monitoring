<?php

namespace App\Support;

/**
 * The 1.00–5.00 grading scale: 1.00 is the highest, 3.00 the lowest passing grade, 5.00 failed. INC (incomplete)
 * and DRP (dropped) stand in for a grade. Teachers may also type a percentage; it is converted with the table below.
 */
final class GradeScale
{
    public const INC = 'INC';
    public const DRP = 'DRP';
    public const SPECIALS = [self::INC => 'Incomplete', self::DRP => 'Dropped'];

    /** Every grade a teacher can give. */
    public const GRADES = [1.00, 1.25, 1.50, 1.75, 2.00, 2.25, 2.50, 2.75, 3.00, 5.00];

    public const PASSING = 3.00;

    /** Lowest percentage for each grade (anything under 75 fails). */
    public const PERCENT = [97 => 1.00, 94 => 1.25, 91 => 1.50, 88 => 1.75, 85 => 2.00, 82 => 2.25, 79 => 2.50, 76 => 2.75, 75 => 3.00];

    /** What each grade means, as printed on the report of grades. */
    public const DESCRIPTIONS = [
        '1.00' => 'Excellent', '1.25' => 'Very good', '1.50' => 'Very good', '1.75' => 'Good', '2.00' => 'Good',
        '2.25' => 'Satisfactory', '2.50' => 'Satisfactory', '2.75' => 'Fair', '3.00' => 'Passed', '5.00' => 'Failed',
    ];

    /**
     * What a teacher typed, as a grade on the scale: "1.75" stays 1.75, "92" (a percentage) becomes 1.50.
     * Null when empty; false when it is not a grade or a percentage.
     */
    public static function parse(mixed $input): float|false|null
    {
        $text = trim((string) $input);
        if ($text === '') {
            return null;
        }
        if (! is_numeric($text)) {
            return false;
        }

        $value = (float) $text;
        if ($value <= 5) {
            foreach (self::GRADES as $grade) {
                if (abs($grade - $value) < 0.001) {
                    return $grade;
                }
            }

            return false;
        }

        return $value <= 100 ? self::fromPercent($value) : false;
    }

    public static function fromPercent(float $percent): float
    {
        foreach (self::PERCENT as $min => $grade) {
            if ($percent >= $min) {
                return $grade;
            }
        }

        return 5.00;
    }

    /**
     * The final rating from the midterm and final grades: their average, rounded to the nearest grade on the scale
     * (a tie goes to the better grade). Above 3.00 is failed (5.00).
     */
    public static function rating(?float $midterm, ?float $final): ?float
    {
        if ($midterm === null || $final === null) {
            return null;
        }

        $average = ($midterm + $final) / 2;
        if ($average > self::PASSING + 0.001) {
            return 5.00;
        }

        $best = null;
        foreach (self::GRADES as $grade) {
            if ($best === null || abs($grade - $average) < abs($best - $average) - 0.0001) {
                $best = $grade;
            }
        }

        return $best;
    }

    public static function format(?float $grade): string
    {
        return $grade === null ? '—' : number_format($grade, 2);
    }

    public static function passed(?float $rating, ?string $special = null): bool
    {
        return $special === null && $rating !== null && $rating <= self::PASSING + 0.001;
    }

    /** "Passed", "Failed", "Incomplete", "Dropped", or "" when there is no rating yet. */
    public static function remark(?float $rating, ?string $special = null): string
    {
        if ($special !== null) {
            return self::SPECIALS[$special] ?? $special;
        }

        return $rating === null ? '' : (self::passed($rating) ? 'Passed' : 'Failed');
    }
}
