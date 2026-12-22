<?php

namespace App\Exports;

/**
 * What the kitchen prepared for the period: each item served on a paid pre-order day with
 * its total quantity, by category then item, like the "To prepare" list on the day sheet.
 *
 * @see PreOrderClientSummarySheet
 */
class PreOrderToPrepareSheet extends PreOrderReportSheet
{
    public function title(): string
    {
        return 'To Prepare';
    }

    protected function bandTitle(): string
    {
        return 'To Prepare';
    }

    protected function columns(): array
    {
        return [
            'Category' => ['width' => 24],
            'Item' => ['width' => 40],
            'Quantity' => ['width' => 14, 'format' => '#,##0.##', 'number' => true],
        ];
    }

    /**
     * @return list<array{0: string, 1: string, 2: float}>
     */
    public function array(): array
    {
        return self::itemsFrom($this->report['rows']);
    }

    /**
     * Report rows totalled per item: [category, item, quantity], by category then item.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{0: string, 1: string, 2: float}>
     */
    public static function itemsFrom(array $rows): array
    {
        return collect($rows)
            ->groupBy(fn (array $row): string => $row['category']."\0".$row['product'])
            ->map(fn ($rows): array => [$rows->first()['category'], $rows->first()['product'], (float) $rows->sum('quantity')])
            ->sortBy([[0, 'asc'], [1, 'asc']])
            ->values()
            ->all();
    }

    protected function totals(): array
    {
        return ['Quantity' => $this->report['quantity']];
    }
}
