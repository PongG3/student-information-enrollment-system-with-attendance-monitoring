<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * An entry in the Calendar of Activities: a holiday, school event or exam week, over one or more days.
 * When "no_classes" is set, no class meets on those days: no attendance sheet is expected and nobody is absent.
 */
class SchoolActivity extends Model
{
    /** type => [label, colour of its badge] */
    public const TYPES = [
        'holiday' => ['Holiday', 'danger'],
        'event' => ['School event', 'info'],
        'exam' => ['Exam week', 'warning'],
        'other' => ['Other', 'secondary'],
    ];

    protected $fillable = ['title', 'type', 'start_date', 'end_date', 'no_classes'];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'no_classes' => 'boolean'];
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type][0] ?? ucfirst((string) $this->type);
    }

    public function isOneDay(): bool
    {
        return $this->start_date->isSameDay($this->end_date);
    }

    /** "Dec 8, 2026" or "Dec 21, 2026 to Jan 3, 2027". */
    public function dateRange(): string
    {
        return $this->isOneDay()
            ? $this->start_date->format('M j, Y')
            : $this->start_date->format('M j, Y') . ' to ' . $this->end_date->format('M j, Y');
    }

    /** Activities on any day between the two dates. */
    public function scopeOverlapping(Builder $query, CarbonInterface|string $from, CarbonInterface|string $to): Builder
    {
        return $query->whereDate('start_date', '<=', Carbon::parse($to)->toDateString())
            ->whereDate('end_date', '>=', Carbon::parse($from)->toDateString());
    }

    /**
     * Days without classes between two dates, as 'Y-m-d' => the activity's title.
     *
     * @return array<string, string>
     */
    public static function noClassDays(CarbonInterface|string $from, CarbonInterface|string $to): array
    {
        $from = Carbon::parse($from)->startOfDay();
        $to = Carbon::parse($to)->startOfDay();
        $days = [];

        foreach (self::where('no_classes', true)->overlapping($from, $to)->orderBy('start_date')->get() as $activity) {
            $day = $activity->start_date->copy()->max($from);
            $last = $activity->end_date->copy()->min($to);
            for (; $day->lte($last); $day->addDay()) {
                $days[$day->toDateString()] ??= $activity->title;
            }
        }

        return $days;
    }

    /** The activity that stops classes on this day, if any. */
    public static function noClassOn(CarbonInterface|string $date): ?self
    {
        return self::where('no_classes', true)->overlapping($date, $date)->orderBy('start_date')->first();
    }
}
