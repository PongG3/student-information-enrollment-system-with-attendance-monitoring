<?php

namespace App\Support;

/** Numbers as the portal shows them: 3.0 → "3", 1.5 → "1.5", 0 → "0"; percentages as "87.5%" (or "—"). */
final class Num
{
    public static function number(float|int|string|null $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 1), '0'), '.') ?: '0';
    }

    /** "₱12,345.50" (negative: "-₱500.00"). */
    public static function peso(float|int|string|null $value): string
    {
        $value = round((float) $value, 2);

        return ($value < 0 ? '-' : '') . '₱' . number_format(abs($value), 2);
    }

    public static function percent(float|int|string|null $value): string
    {
        return $value === null ? '—' : self::number($value) . '%';
    }
}
