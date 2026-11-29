<?php

namespace App\Actions\Parent;

use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Scopes\AssignedBranchScope;
use App\Models\StudentPreOrderCollection;

/**
 * A child's pre-orders over a period, for the parent portal: every paid pre-order
 * day with its meals and bill, the meals added up, and the totals.
 *
 * A pre-order counts once its day is paid (a collection with a completed sale). A
 * refunded day has no collection, so a cancelled order never shows. Takes an
 * account the caller has already resolved through FindStudentAction. The branch
 * scope is removed for the same reason as in ListBillsAction.
 */
class GetPreOrderReportAction
{
    /**
     * @return array{
     *     days: list<array{date: string, source: string, sale_id: int, invoice_no: string, items: list<array{name: string, quantity: float}>, total: float}>,
     *     items: list<array{name: string, quantity: float, amount: float}>,
     *     days_count: int,
     *     items_count: float,
     *     total: float
     * }
     */
    public function execute(int $accountId, string $from, string $to): array
    {
        $collections = StudentPreOrderCollection::query()
            ->with([
                'preOrder:id,type',
                'sale' => fn ($query) => $query->withoutGlobalScope(AssignedBranchScope::class)
                    ->select(['id', 'invoice_no', 'status', 'grand_total'])
                    ->with('items.product:id,name'),
            ])
            ->where('account_id', $accountId)
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->orderBy('date')
            ->get()
            ->filter(fn (StudentPreOrderCollection $collection): bool => $collection->sale instanceof Sale && $collection->sale->status === 'completed')
            ->values();

        $days = $collections->map(fn (StudentPreOrderCollection $collection): array => [
            'date' => $collection->date->toDateString(),
            'source' => $collection->preOrder?->type ?? 'day',
            'sale_id' => $collection->sale->id,
            'invoice_no' => (string) $collection->sale->invoice_no,
            'items' => $collection->sale->items->map(fn (SaleItem $item): array => [
                'name' => (string) $item->product?->name,
                'quantity' => (float) $item->quantity,
            ])->values()->all(),
            'total' => round((float) $collection->sale->grand_total, 2),
        ])->all();

        $items = $collections
            ->flatMap(fn (StudentPreOrderCollection $collection) => $collection->sale->items)
            ->groupBy(fn (SaleItem $item): string => (string) $item->product?->name)
            ->map(fn ($lines, string $name): array => [
                'name' => $name,
                'quantity' => (float) $lines->sum('quantity'),
                'amount' => round((float) $lines->sum('total'), 2),
            ])
            ->sortByDesc('quantity')
            ->values()
            ->all();

        return [
            'days' => $days,
            'items' => $items,
            'days_count' => count($days),
            'items_count' => (float) array_sum(array_column($items, 'quantity')),
            'total' => round(array_sum(array_column($days, 'total')), 2),
        ];
    }
}
