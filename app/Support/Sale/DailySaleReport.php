<?php

namespace App\Support\Sale;

use App\Models\Account;
use App\Models\Branch;
use App\Models\Configuration;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\SaleReturnPayment;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The Daily Sale report: one row per user (who billed) or branch, read three
 * ways — value, item quantity and mode of payment.
 *
 * Every figure is completed sales less completed returns. The payment table
 * follows the bills of the period, so each row satisfies
 *
 *     net sales + tips = payments + credit
 *
 * Money received in the period for older bills is therefore not in it, and a
 * bill settled after the period still shows as credit.
 *
 * @phpstan-type ReportRow array{id: ?int, name: string, bills: int, returns_count: int, sales: float, returns: float, net: float, tips: float, items: array<int|string, float>, quantity: float, payments: array<int|string, float>, received: float, credit: float, payment_total: float}
 */
class DailySaleReport
{
    public const GROUPS = ['user' => 'User', 'branch' => 'Branch'];

    public const ITEM_MODES = ['product' => 'Products', 'category' => 'Categories', 'custom' => 'My columns'];

    /** Configuration key holding the tenant's own item columns, a JSON list of words. */
    public const ITEMS_KEY = 'daily_sale_report_items';

    /** Best sellers that get their own column; the rest are summed under "Other". */
    public const TOP_ITEMS = 8;

    public const MAX_CUSTOM_ITEMS = 15;

    private const OTHER = 'other';

    private string $groupColumn;

    public function __construct(
        private string $fromDate,
        private string $toDate,
        private ?int $branchId = null,
        private ?int $userId = null,
        private string $groupBy = 'user',
        private string $itemMode = 'product',
    ) {
        $this->groupColumn = $groupBy === 'branch' ? 'branch_id' : 'created_by';
    }

    /** @return list<string> */
    public static function customItems(): array
    {
        $items = json_decode((string) Configuration::where('key', self::ITEMS_KEY)->value('value'), true);

        return is_array($items) ? array_values(array_filter($items, 'is_string')) : [];
    }

    /** Stores a comma separated list of words as the tenant's item columns. */
    public static function saveCustomItems(string $input): void
    {
        $items = collect(explode(',', $input))
            ->map(fn (string $item) => mb_substr(trim($item), 0, 40))
            ->filter()
            ->unique(fn (string $item) => mb_strtolower($item))
            ->take(self::MAX_CUSTOM_ITEMS)
            ->values();

        Configuration::updateOrCreate(['key' => self::ITEMS_KEY], ['value' => $items->toJson(JSON_UNESCAPED_UNICODE)]);
    }

    /**
     * @return array{rows: list<ReportRow>, totals: ReportRow, itemColumns: list<array{key: int|string, label: string, products: list<string>}>, paymentColumns: list<array{key: int|string, label: string}>}
     */
    public function build(): array
    {
        $sales = $this->bills(Sale::query(), 'sales', 'SUM(sales.tip)');
        $returns = $this->bills(SaleReturn::query(), 'sale_returns', '0');
        $soldItems = $this->itemLines(SaleItem::query(), 'sale_items', 'sales', 'sale_id');
        $returnedItems = $this->itemLines(SaleReturnItem::query(), 'sale_return_items', 'sale_returns', 'sale_return_id');
        $received = $this->payments(SalePayment::query()->withinCurrentTenant(), 'sale_payments', 'sales', 'sale_id');
        $refunded = $this->payments(SaleReturnPayment::query()->withinCurrentTenant(), 'sale_return_payments', 'sale_returns', 'sale_return_id');

        [$itemColumns, $columnOfProduct] = $this->itemColumns($soldItems, $returnedItems);
        $paymentColumns = $this->paymentColumns($received->concat($refunded)->pluck('payment_method_id')->unique());

        $rows = [];
        foreach ($this->groupNames($sales->keys()->concat($returns->keys())->unique()) as $id => $name) {
            $sale = $sales->get($id);
            $return = $returns->get($id);

            $row = $this->emptyRow($id, $name, $itemColumns, $paymentColumns);
            $row['bills'] = (int) ($sale->bills ?? 0);
            $row['returns_count'] = (int) ($return->bills ?? 0);
            $row['sales'] = (float) ($sale->amount ?? 0);
            $row['returns'] = (float) ($return->amount ?? 0);
            $row['net'] = round($row['sales'] - $row['returns'], 2);
            $row['tips'] = (float) ($sale->tips ?? 0);
            $rows[$id] = $row;
        }

        foreach ([[$soldItems, 1], [$returnedItems, -1]] as [$lines, $sign]) {
            foreach ($lines as $line) {
                if (isset($rows[$line->group_id])) {
                    $rows[$line->group_id]['items'][$columnOfProduct[$line->product_id]] += $sign * (float) $line->quantity;
                }
            }
        }

        foreach ([[$received, 1], [$refunded, -1]] as [$payments, $sign]) {
            foreach ($payments as $payment) {
                if (isset($rows[$payment->group_id])) {
                    $rows[$payment->group_id]['payments'][$payment->payment_method_id] += $sign * (float) $payment->amount;
                }
            }
        }

        $totals = $this->emptyRow(null, 'Total', $itemColumns, $paymentColumns);
        foreach ($rows as &$row) {
            $row['quantity'] = array_sum($row['items']);
            $row['received'] = round(array_sum($row['payments']), 2);
            $row['payment_total'] = round($row['net'] + $row['tips'], 2);
            $row['credit'] = round($row['payment_total'] - $row['received'], 2);

            foreach ($row as $field => $value) {
                if (is_array($value)) {
                    foreach ($value as $key => $amount) {
                        $totals[$field][$key] += $amount;
                    }
                } elseif (! in_array($field, ['id', 'name'], true)) {
                    $totals[$field] += $value;
                }
            }
        }
        unset($row);

        usort($rows, fn (array $a, array $b) => [$b['net'], $a['name']] <=> [$a['net'], $b['name']]);

        return [
            'rows' => $rows,
            'totals' => $totals,
            'itemColumns' => $itemColumns,
            'paymentColumns' => $paymentColumns,
        ];
    }

    /** Completed bills of one kind per group: count, value and tips. */
    private function bills($query, string $table, string $tips): Collection
    {
        return $this->withinReport($query, $table)
            ->toBase()
            ->select("{$table}.{$this->groupColumn} as group_id")
            ->selectRaw('COUNT(*) as bills')
            ->selectRaw("SUM({$table}.grand_total) as amount")
            ->selectRaw("{$tips} as tips")
            ->groupBy('group_id')
            ->get()
            ->keyBy('group_id');
    }

    private function itemLines($query, string $table, string $parent, string $foreignKey): Collection
    {
        $query
            ->join($parent, "{$parent}.id", '=', "{$table}.{$foreignKey}")
            ->join('products', 'products.id', '=', "{$table}.product_id")
            ->leftJoin('categories', 'categories.id', '=', 'products.main_category_id')
            ->whereNull("{$parent}.deleted_at")
            ->whereIn("{$parent}.id", $this->visibleBills($parent));

        return $this->withinReport($query, $parent)
            ->toBase()
            ->select("{$parent}.{$this->groupColumn} as group_id", 'products.id as product_id', 'products.name as product', 'categories.id as category_id', 'categories.name as category')
            ->selectRaw("SUM({$table}.base_unit_quantity) as quantity")
            ->groupBy('group_id', 'products.id', 'products.name', 'categories.id', 'categories.name')
            ->get();
    }

    /** Payments made up to the end of the period against the period's bills. */
    private function payments($query, string $table, string $parent, string $foreignKey): Collection
    {
        $query
            ->join($parent, "{$parent}.id", '=', "{$table}.{$foreignKey}")
            ->where("{$table}.date", '<=', $this->toDate);

        return $this->withinReport($query, $parent)
            ->toBase()
            ->select("{$parent}.{$this->groupColumn} as group_id", "{$table}.payment_method_id")
            ->selectRaw("SUM({$table}.amount) as amount")
            ->groupBy('group_id', "{$table}.payment_method_id")
            ->get();
    }

    private function withinReport($query, string $table)
    {
        return $query
            ->where("{$table}.status", 'completed')
            ->whereBetween("{$table}.date", [$this->fromDate, $this->toDate])
            ->when($this->branchId, fn ($q, $value) => $q->where("{$table}.branch_id", $value))
            ->when($this->userId, fn ($q, $value) => $q->where("{$table}.created_by", $value));
    }

    /** Lines only carry the tenant scope: the parent model adds the assigned branches. */
    private function visibleBills(string $table)
    {
        return $table === 'sales' ? Sale::query()->select('sales.id') : SaleReturn::query()->select('sale_returns.id');
    }

    /** @return Collection<int, string> */
    private function groupNames(Collection $ids): Collection
    {
        $names = $this->groupBy === 'branch'
            ? Branch::whereIn('id', $ids)->pluck('name', 'id')
            : User::whereIn('id', $ids)->pluck('name', 'id');

        return $ids->mapWithKeys(fn ($id) => [$id => $names[$id] ?? "#{$id}"]);
    }

    /**
     * The item columns and, for each product sold, the column it counts in.
     *
     * @return array{0: list<array{key: int|string, label: string, products: list<string>}>, 1: array<int, int|string>}
     */
    private function itemColumns(Collection $sold, Collection $returned): array
    {
        $custom = $this->itemMode === 'custom' ? self::customItems() : [];

        $columns = [];
        foreach ($custom as $index => $word) {
            $columns["custom-{$index}"] = ['label' => $word, 'quantity' => 0];
        }

        $columnOfProduct = [];
        $productNames = [];
        foreach ($sold->concat($returned) as $line) {
            [$key, $label] = match ($this->itemMode) {
                'category' => $line->category_id ? ["category-{$line->category_id}", $line->category] : [self::OTHER, ''],
                'custom' => [$this->customColumn($custom, $line->product), ''],
                default => ["product-{$line->product_id}", $line->product],
            };
            $columnOfProduct[$line->product_id] = $key;
            $productNames[$line->product_id] = $line->product;
            if ($key !== self::OTHER) {
                $columns[$key] ??= ['label' => $label, 'quantity' => 0];
            }
        }

        if ($this->itemMode !== 'custom') {
            foreach ($sold as $line) {
                $key = $columnOfProduct[$line->product_id];
                if ($key !== self::OTHER) {
                    $columns[$key]['quantity'] += (float) $line->quantity;
                }
            }
            uasort($columns, fn (array $a, array $b) => [$b['quantity'], $a['label']] <=> [$a['quantity'], $b['label']]);
            $columns = array_slice($columns, 0, self::TOP_ITEMS, true);
        }

        $columnOfProduct = array_map(fn ($key) => isset($columns[$key]) ? $key : self::OTHER, $columnOfProduct);
        if (in_array(self::OTHER, $columnOfProduct, true) || $custom) {
            $columns[self::OTHER] = ['label' => 'Other'];
        }

        $result = [];
        foreach ($columns as $key => $column) {
            $result[] = [
                'key' => $key,
                'label' => $column['label'],
                'products' => collect(array_keys($columnOfProduct, $key, true))->map(fn ($id) => $productNames[$id])->sort()->values()->all(),
            ];
        }

        return [$result, $columnOfProduct];
    }

    /** The first of the tenant's words found in the product name. */
    private function customColumn(array $words, string $product): string
    {
        foreach ($words as $index => $word) {
            if (mb_stripos($product, $word) !== false) {
                return "custom-{$index}";
            }
        }

        return self::OTHER;
    }

    /**
     * Every configured payment method, in the configured order, then any other
     * account the period's bills were paid through.
     *
     * @return list<array{key: int, label: string}>
     */
    private function paymentColumns(Collection $usedIds): array
    {
        $ids = collect(tenant_cache('payment_methods', []) ?: [])->concat($usedIds)->map(fn ($id) => (int) $id)->unique();
        $names = Account::withTrashed()->whereIn('id', $ids)->pluck('name', 'id');

        return $ids
            ->filter(fn (int $id) => $names->has($id) || $usedIds->contains($id))
            ->map(fn (int $id) => ['key' => $id, 'label' => $names[$id] ?? "#{$id}"])
            ->values()
            ->all();
    }

    /** @return ReportRow */
    private function emptyRow(?int $id, string $name, array $itemColumns, array $paymentColumns): array
    {
        return [
            'id' => $id,
            'name' => $name,
            'bills' => 0,
            'returns_count' => 0,
            'sales' => 0.0,
            'returns' => 0.0,
            'net' => 0.0,
            'tips' => 0.0,
            'items' => array_fill_keys(array_column($itemColumns, 'key'), 0.0),
            'quantity' => 0.0,
            'payments' => array_fill_keys(array_column($paymentColumns, 'key'), 0.0),
            'received' => 0.0,
            'credit' => 0.0,
            'payment_total' => 0.0,
        ];
    }
}
