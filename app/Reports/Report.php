<?php

namespace App\Reports;

/** A finished report: a title, the filters used, a table, and a few summary lines. */
class Report
{
    /**
     * @param  array<string, string>  $filters  label => text, shown under the title
     * @param  string[]  $headings
     * @param  array<int, array<int, string|int|float|null>>  $rows
     * @param  array<string, string|int|float>  $summary  label => value
     */
    public function __construct(
        public string $slug,
        public string $title,
        public array $filters,
        public array $headings,
        public array $rows,
        public array $summary = [],
        public string $orientation = 'portrait',
        public ?string $note = null,
    ) {
    }

    /** Columns of codes and IDs, never treated as numbers. */
    public const CODE_COLUMNS = ['Class', 'Schedule code', 'Class code', 'Student ID', 'Subject', 'Section', 'Contact number'];

    /** Columns whose values are all numbers or percentages (aligned to the right). */
    public function numericColumns(): array
    {
        $numeric = [];

        foreach ($this->headings as $index => $heading) {
            // Codes and IDs look like numbers (e.g. schedule code 202610001) but are labels: kept on the left.
            if (in_array($heading, self::CODE_COLUMNS, true)) {
                continue;
            }
            $values = array_filter(array_column($this->rows, $index), fn ($value) => $value !== null && $value !== '' && $value !== '—');

            if ($values !== [] && count(array_filter($values, fn ($v) => is_numeric($v) || preg_match('/^-?\d+(\.\d+)?%$/', (string) $v))) === count($values)) {
                $numeric[] = $index;
            }
        }

        return $numeric;
    }
}
