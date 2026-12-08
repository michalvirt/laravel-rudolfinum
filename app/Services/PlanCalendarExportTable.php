<?php

namespace App\Services;

use Carbon\CarbonImmutable;

/**
 * The plan calendar of one month as a table for the XLSX and PDF exports: one row per event.
 *
 * It always lists all events (the "My events" filter does not apply) and follows the visibility of the staff of the
 * month unless the staff is revealed, so the staff columns are empty while the staff is hidden. Neither the
 * "Ready to work" days nor the acknowledgement state of the changes is part of it.
 */
class PlanCalendarExportTable
{
    public function __construct(private readonly PlanCalendarBuilder $builder) {}

    /**
     * The headings of the columns, in the locale of the current request.
     *
     * @return list<string>
     */
    public static function headings(): array
    {
        return [
            __('exports.plan.date'),
            __('exports.plan.category'),
            __('exports.plan.event'),
            __('exports.plan.objects'),
            __('exports.plan.operators'),
            __('exports.plan.technics'),
        ];
    }

    /**
     * Build the table of a month.
     *
     * @param  string|null  $requestedMonth  a month formatted as Y-m, the current month when empty
     * @param  bool  $revealStaff  whether to list the operators and engineers of a month whose staff is not shown
     * @return array{month: string, monthLabel: string, staffVisible: bool, headings: list<string>, rows: list<array{date: CarbonImmutable, weekday: string, category: string, event: string, objects: string, operators: string, technics: string}>}
     */
    public function month(?string $requestedMonth, bool $revealStaff = false): array
    {
        $calendar = $this->builder->month($requestedMonth, revealStaff: $revealStaff);
        $staffNames = [];

        foreach ($this->builder->staff() as $member) {
            $staffNames[$member['id']] = $member['name'].' '.$member['surname'];
        }

        $rows = [];

        foreach ($calendar['days'] as $day) {
            foreach ($day['events'] as $event) {
                $rows[] = [
                    'date' => CarbonImmutable::createFromFormat('!Y-m-d', $day['date']),
                    'weekday' => $day['weekday'],
                    'category' => implode(', ', array_unique(array_column(array_column($event['objects'], 'category'), 'label'))),
                    'event' => $event['showOriginalText'] ? (string) $event['name'] : '',
                    'objects' => implode(', ', array_column($event['objects'], 'text')),
                    'operators' => $this->names($event['assignments'], ['operator_1', 'operator_2', 'operator_3'], $staffNames),
                    'technics' => $this->names($event['assignments'], ['engineer_1', 'engineer_2', 'engineer_3'], $staffNames),
                ];
            }
        }

        return [
            'month' => $calendar['month'],
            'monthLabel' => $calendar['monthLabel'],
            'staffVisible' => $calendar['staffVisible'],
            'headings' => self::headings(),
            'rows' => $rows,
        ];
    }

    /**
     * The file name of the export of a month, without the extension.
     *
     * @param  string  $month  a month formatted as Y-m
     */
    public function fileName(string $month): string
    {
        return 'plan-calendar-'.$month;
    }

    /**
     * The names of the users in the given positions, in the order of the positions.
     *
     * @param  array<string, string|null>  $assignments
     * @param  list<string>  $positions
     * @param  array<string, string>  $staffNames
     */
    private function names(array $assignments, array $positions, array $staffNames): string
    {
        return collect($positions)
            ->map(fn (string $position): ?string => $assignments[$position] === null ? null : ($staffNames[$assignments[$position]] ?? null))
            ->filter()
            ->implode(', ');
    }
}
