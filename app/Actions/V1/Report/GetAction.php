<?php

namespace App\Actions\V1\Report;

use App\Http\Requests\V1\Report\GetRequest;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturnItem;
use Illuminate\Support\Facades\DB;

class GetAction
{
    /**
     * Fetch a system-wide analytical report by the requested breakdown type.
     *
     * Every breakdown is server-paginated (page / per_page) for infinite scroll,
     * and ships a `summary` of full-set grand totals so the mobile client can
     * draw accurate share-of-total bars and footers without loading every page.
     */
    public function execute(GetRequest $request): array
    {
        $type = $request->validated('type');
        $startDate = $request->validated('startDate');
        $endDate = $request->validated('endDate');

        // A rank-and-file employee's reports are their own reports. Every
        // breakdown below is hard-scoped to them, so the dashboard that reads
        // this endpoint — Top performers, the trend sparkline — and the Reports
        // screen can never surface a colleague's takings. Admins and
        // back-office ('user'-type) accounts see the whole branch as before.
        $user = $request->user();
        $selfId = $user?->seesOnlyOwnRecords() ? $user->id : null;

        // The overview report is a single rich snapshot (sales performance +
        // payment overview + breakdowns), not a paginated table — return it as-is.
        if ($type === 'overview') {
            return array_merge(
                ['type' => $type],
                (new OverviewAction())->execute($startDate, $endDate, $request->validated('branch_id'), $selfId),
            );
        }

        // Item-level breakdowns rank people by the employee attributed on each
        // line, so a self-scoped employee only ever ranks themselves — whatever
        // employee_id the client asked for.
        $employeeId = $selfId ?: $request->validated('employee_id');
        $productId = $request->validated('product_id');
        $branchId = $request->validated('branch_id');
        $sort = $request->validated('sort');
        $direction = $request->validated('direction') === 'asc' ? 'asc' : 'desc';
        $page = max(1, (int) ($request->validated('page') ?? 1));
        $perPage = min(100, max(1, (int) ($request->validated('per_page') ?? 20)));

        $productType = $request->validated('product_type');

        // The ranked breakdowns follow the branch the app is operating as (the
        // client attaches `branch_id` to every request), like the overview does.
        // They query line items joined to their headers, which the header
        // models' AssignedBranchScope never reaches, so the filter is explicit.
        [$rows, $summary, $total] = match ($type) {
            'employeewise' => $this->employeeWise($startDate, $endDate, $employeeId, $branchId, $page, $perPage, $sort, $direction),
            'itemwise' => $this->itemWise($startDate, $endDate, $employeeId, $branchId, $page, $perPage, $sort, $direction, $productType),
            'categorywise' => $this->categoryWise($startDate, $endDate, $employeeId, $branchId, $page, $perPage, $sort, $direction, $productType),
            'commission' => (new CommissionAction())->execute($startDate, $endDate, $employeeId, $productId, $branchId, $page, $perPage, $sort, $direction),
            // Card recharges: the whole history with the recharge report
            // permission, otherwise only the entries this user recorded.
            'recharges' => (new RechargeAction())->execute(
                $startDate,
                $endDate,
                $branchId,
                $user?->can(RechargeAction::FULL_HISTORY_PERMISSION) ? null : $user?->id,
                $page,
                $perPage,
                $sort,
                $direction
            ),
            // Every active student's card balance — school-wide, like the web
            // Student Wallet report, so the branch filter does not apply.
            'wallet' => (new WalletAction())->execute($startDate, $endDate, $page, $perPage, $sort, $direction),
            // Bills are sale-level, so self-scope means "bills I rang up" —
            // created_by, the same set the Sales list and the dashboard cards
            // count. Filtering by line attribution as well would drop a bill
            // whose stylist was reassigned and make the two disagree.
            default => $this->billWise($startDate, $endDate, $selfId ? null : $employeeId, $selfId, $page, $perPage),
        };

        return [
            'type' => $type,
            'period' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
            ],
            'filters' => [
                'employee_id' => $employeeId ? (string) $employeeId : null,
                'product_id' => $productId ? (string) $productId : null,
                'product_type' => $productType ?? null,
                'sort' => $sort ?? 'amount',
                'direction' => $direction,
            ],
            'summary' => $summary,
            'rows' => $rows,
            'pagination' => [
                'current_page' => $page,
                'last_page' => (int) max(1, ceil($total / $perPage)),
                'per_page' => $perPage,
                'total' => $total,
            ],
        ];
    }

    /**
     * The column a ranked breakdown is ordered by, for the `sort` the client
     * asked for. Every breakdown carries the same four sorts; only the name of
     * the amount column ([$amount]) and of the label column ([$label]) differ,
     * so each one passes its own pair.
     */
    private function orderColumn(?string $sort, string $amount, string $label): string
    {
        return match ($sort) {
            'quantity' => 'quantity',
            'bills' => 'bills_count',
            'name' => $label,
            default => $amount,
        };
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: array<string, mixed>, 2: int}
     */
    private function billWise(?string $startDate, ?string $endDate, ?int $employeeId, ?int $createdBy, int $page, int $perPage): array
    {
        $base = Sale::query()
            ->completed()
            ->when($startDate, fn ($q, $value) => $q->where('date', '>=', $value))
            ->when($endDate, fn ($q, $value) => $q->where('date', '<=', $value))
            ->when($createdBy, fn ($q, $value) => $q->where('created_by', $value))
            ->when($employeeId, fn ($q, $value) => $q->whereHas('items', fn ($i) => $i->where('employee_id', $value)));

        $totals = (clone $base)->selectRaw('COUNT(*) as invoices, COALESCE(SUM(paid), 0) as paid')->first();
        $total = (int) $totals->getAttribute('invoices');

        $rows = (clone $base)
            ->with('account:id,name')
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->forPage($page, $perPage)
            ->get()
            ->map(fn (Sale $sale) => [
                'id' => (string) $sale->id,
                'invoice_no' => $sale->invoice_no,
                'date' => $sale->date,
                'customer' => $sale->customer_name ?: $sale->account?->name,
                'gross_amount' => (float) $sale->gross_amount,
                'discount' => round((float) $sale->item_discount + (float) $sale->other_discount, 2),
                'paid' => (float) $sale->paid,
            ])
            ->values()
            ->all();

        $summary = [
            'invoices' => $total,
            'total_paid' => round((float) $totals->paid, 2),
        ];

        return [$rows, $summary, $total];
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: array<string, mixed>, 2: int}
     */
    private function employeeWise(?string $startDate, ?string $endDate, ?int $employeeId, ?int $branchId, int $page, int $perPage, ?string $sort, string $direction): array
    {
        // Net of returns (sale items − return items) using base-unit quantities —
        // mirrors the web Employee Performance table & the overview, so the figures
        // reconcile. Counts (bills/items) come from the sales side only.
        $saleItems = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('users', 'users.id', '=', 'sale_items.employee_id')
            ->where('sales.status', 'completed')
            ->whereNull('sales.deleted_at')
            ->when($startDate, fn ($q, $value) => $q->where('sales.date', '>=', $value))
            ->when($endDate, fn ($q, $value) => $q->where('sales.date', '<=', $value))
            ->when($employeeId, fn ($q, $value) => $q->where('sale_items.employee_id', $value))
            ->when($branchId, fn ($q, $value) => $q->where('sales.branch_id', $value))
            ->groupBy('users.id', 'users.name')
            ->selectRaw('users.id, users.name as employee')
            ->selectRaw('SUM(sale_items.total) as sale_total')
            ->selectRaw('0 as return_total')
            ->selectRaw('SUM(sale_items.base_unit_quantity) as sale_qty')
            ->selectRaw('0 as return_qty')
            ->selectRaw('COUNT(DISTINCT sale_items.sale_id) as bills_count')
            ->selectRaw('COUNT(sale_items.id) as items_count');

        $returnItems = SaleReturnItem::query()
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
            ->join('users', 'users.id', '=', 'sale_return_items.employee_id')
            ->where('sale_returns.status', 'completed')
            ->whereNull('sale_returns.deleted_at')
            ->when($startDate, fn ($q, $value) => $q->where('sale_returns.date', '>=', $value))
            ->when($endDate, fn ($q, $value) => $q->where('sale_returns.date', '<=', $value))
            ->when($employeeId, fn ($q, $value) => $q->where('sale_return_items.employee_id', $value))
            ->when($branchId, fn ($q, $value) => $q->where('sale_returns.branch_id', $value))
            ->groupBy('users.id', 'users.name')
            ->selectRaw('users.id, users.name as employee')
            ->selectRaw('0 as sale_total')
            ->selectRaw('SUM(sale_return_items.total) as return_total')
            ->selectRaw('0 as sale_qty')
            ->selectRaw('SUM(sale_return_items.base_unit_quantity) as return_qty')
            ->selectRaw('0 as bills_count')
            ->selectRaw('0 as items_count');

        $net = DB::query()
            ->fromSub($saleItems->unionAll($returnItems), 'u')
            ->groupBy('id', 'employee')
            ->havingRaw('SUM(sale_qty) - SUM(return_qty) > 0')
            ->selectRaw('id, employee')
            ->selectRaw('SUM(sale_total) - SUM(return_total) as revenue')
            ->selectRaw('SUM(sale_qty) - SUM(return_qty) as quantity')
            ->selectRaw('SUM(bills_count) as bills_count')
            ->selectRaw('SUM(items_count) as items_count');

        $wrapped = DB::query()->fromSub($net, 'n');
        $total = (clone $wrapped)->count();
        $totalRevenue = (float) (clone $wrapped)->sum('revenue');

        $rows = (clone $wrapped)
            ->orderBy($this->orderColumn($sort, 'revenue', 'employee'), $direction)
            ->orderBy('employee')
            ->forPage($page, $perPage)
            ->get()
            ->map(fn ($row) => [
                'employee_id' => (string) $row->id,
                'employee_name' => $row->employee,
                'bills_count' => (int) $row->bills_count,
                'items_count' => (int) $row->items_count,
                'revenue' => round((float) $row->revenue, 2),
            ])
            ->all();

        $summary = [
            'employees' => $total,
            'total_revenue' => round($totalRevenue, 2),
        ];

        return [$rows, $summary, $total];
    }

    /**
     * Item-wise net totals: every product with its net quantity sold and net
     * amount across the period (sale items − return items, base-unit quantities).
     * Ranked by amount, or by quantity when `sort=quantity`, so the mobile
     * Amount/Qty toggle re-ranks server-side. Mirrors the web Product Performance.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array<string, mixed>, 2: int}
     */
    private function itemWise(?string $startDate, ?string $endDate, ?int $employeeId, ?int $branchId, int $page, int $perPage, ?string $sort, string $direction, ?string $productType): array
    {
        $saleItems = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->where('sales.status', 'completed')
            ->whereNull('sales.deleted_at')
            ->when($startDate, fn ($q, $value) => $q->where('sales.date', '>=', $value))
            ->when($endDate, fn ($q, $value) => $q->where('sales.date', '<=', $value))
            ->when($employeeId, fn ($q, $value) => $q->where('sale_items.employee_id', $value))
            ->when($branchId, fn ($q, $value) => $q->where('sales.branch_id', $value))
            ->when($productType, fn ($q, $value) => $q->where('products.type', $value))
            ->groupBy('products.id', 'products.name', 'products.code')
            ->selectRaw('products.id, products.name as item_name, products.code as item_code')
            ->selectRaw('SUM(sale_items.total) as sale_total')
            ->selectRaw('0 as return_total')
            ->selectRaw('SUM(sale_items.base_unit_quantity) as sale_qty')
            ->selectRaw('0 as return_qty')
            ->selectRaw('COUNT(DISTINCT sale_items.sale_id) as bills_count');

        $returnItems = SaleReturnItem::query()
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
            ->join('products', 'products.id', '=', 'sale_return_items.product_id')
            ->where('sale_returns.status', 'completed')
            ->whereNull('sale_returns.deleted_at')
            ->when($startDate, fn ($q, $value) => $q->where('sale_returns.date', '>=', $value))
            ->when($endDate, fn ($q, $value) => $q->where('sale_returns.date', '<=', $value))
            ->when($employeeId, fn ($q, $value) => $q->where('sale_return_items.employee_id', $value))
            ->when($branchId, fn ($q, $value) => $q->where('sale_returns.branch_id', $value))
            ->when($productType, fn ($q, $value) => $q->where('products.type', $value))
            ->groupBy('products.id', 'products.name', 'products.code')
            ->selectRaw('products.id, products.name as item_name, products.code as item_code')
            ->selectRaw('0 as sale_total')
            ->selectRaw('SUM(sale_return_items.total) as return_total')
            ->selectRaw('0 as sale_qty')
            ->selectRaw('SUM(sale_return_items.base_unit_quantity) as return_qty')
            ->selectRaw('0 as bills_count');

        $net = DB::query()
            ->fromSub($saleItems->unionAll($returnItems), 'u')
            ->groupBy('id', 'item_name', 'item_code')
            ->selectRaw('id, item_name, item_code')
            ->selectRaw('SUM(sale_total) - SUM(return_total) as total')
            ->selectRaw('SUM(sale_qty) - SUM(return_qty) as quantity')
            ->selectRaw('SUM(bills_count) as bills_count');

        $wrapped = DB::query()->fromSub($net, 'n');
        $total = (clone $wrapped)->count();
        $sums = (clone $wrapped)
            ->selectRaw('COALESCE(SUM(total), 0) as total_amount, COALESCE(SUM(quantity), 0) as total_quantity')
            ->first();

        $rows = (clone $wrapped)
            ->orderBy($this->orderColumn($sort, 'total', 'item_name'), $direction)
            ->orderBy('item_name')
            ->forPage($page, $perPage)
            ->get()
            ->map(fn ($row) => [
                'product_id' => (string) $row->id,
                'item_name' => $row->item_name,
                'item_code' => $row->item_code,
                'bills_count' => (int) $row->bills_count,
                'quantity' => round((float) $row->quantity, 3),
                'total' => round((float) $row->total, 2),
            ])
            ->all();

        $summary = [
            'items' => $total,
            'total_quantity' => round((float) $sums->total_quantity, 3),
            'total_amount' => round((float) $sums->total_amount, 2),
        ];

        return [$rows, $summary, $total];
    }

    /**
     * Category-wise net totals: the item-wise figures rolled up to each
     * product's main category (sale items − return items, base-unit
     * quantities), with how many distinct products sold under it. Takes the
     * same Rank By and Type filters as the item report. A product whose
     * category has since been deleted still counts, under "Uncategorised".
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array<string, mixed>, 2: int}
     */
    private function categoryWise(?string $startDate, ?string $endDate, ?int $employeeId, ?int $branchId, int $page, int $perPage, ?string $sort, string $direction, ?string $productType): array
    {
        $saleItems = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.main_category_id')
            ->where('sales.status', 'completed')
            ->whereNull('sales.deleted_at')
            ->when($startDate, fn ($q, $value) => $q->where('sales.date', '>=', $value))
            ->when($endDate, fn ($q, $value) => $q->where('sales.date', '<=', $value))
            ->when($employeeId, fn ($q, $value) => $q->where('sale_items.employee_id', $value))
            ->when($branchId, fn ($q, $value) => $q->where('sales.branch_id', $value))
            ->when($productType, fn ($q, $value) => $q->where('products.type', $value))
            ->groupBy('categories.id', 'categories.name')
            ->selectRaw('categories.id, categories.name as category_name')
            ->selectRaw('SUM(sale_items.total) as sale_total')
            ->selectRaw('0 as return_total')
            ->selectRaw('SUM(sale_items.base_unit_quantity) as sale_qty')
            ->selectRaw('0 as return_qty')
            ->selectRaw('COUNT(DISTINCT sale_items.sale_id) as bills_count')
            ->selectRaw('COUNT(DISTINCT sale_items.product_id) as products_count');

        $returnItems = SaleReturnItem::query()
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
            ->join('products', 'products.id', '=', 'sale_return_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.main_category_id')
            ->where('sale_returns.status', 'completed')
            ->whereNull('sale_returns.deleted_at')
            ->when($startDate, fn ($q, $value) => $q->where('sale_returns.date', '>=', $value))
            ->when($endDate, fn ($q, $value) => $q->where('sale_returns.date', '<=', $value))
            ->when($employeeId, fn ($q, $value) => $q->where('sale_return_items.employee_id', $value))
            ->when($branchId, fn ($q, $value) => $q->where('sale_returns.branch_id', $value))
            ->when($productType, fn ($q, $value) => $q->where('products.type', $value))
            ->groupBy('categories.id', 'categories.name')
            ->selectRaw('categories.id, categories.name as category_name')
            ->selectRaw('0 as sale_total')
            ->selectRaw('SUM(sale_return_items.total) as return_total')
            ->selectRaw('0 as sale_qty')
            ->selectRaw('SUM(sale_return_items.base_unit_quantity) as return_qty')
            ->selectRaw('0 as bills_count')
            ->selectRaw('0 as products_count');

        $net = DB::query()
            ->fromSub($saleItems->unionAll($returnItems), 'u')
            ->groupBy('id', 'category_name')
            ->selectRaw('id, category_name')
            ->selectRaw('SUM(sale_total) - SUM(return_total) as total')
            ->selectRaw('SUM(sale_qty) - SUM(return_qty) as quantity')
            ->selectRaw('SUM(bills_count) as bills_count')
            ->selectRaw('SUM(products_count) as products_count');

        $wrapped = DB::query()->fromSub($net, 'n');
        $total = (clone $wrapped)->count();
        $sums = (clone $wrapped)
            ->selectRaw('COALESCE(SUM(total), 0) as total_amount, COALESCE(SUM(quantity), 0) as total_quantity')
            ->first();

        $rows = (clone $wrapped)
            ->orderBy($this->orderColumn($sort, 'total', 'category_name'), $direction)
            ->orderBy('category_name')
            ->forPage($page, $perPage)
            ->get()
            ->map(fn ($row) => [
                'category_id' => $row->id === null ? null : (string) $row->id,
                'category_name' => $row->category_name ?? 'Uncategorised',
                'products_count' => (int) $row->products_count,
                'bills_count' => (int) $row->bills_count,
                'quantity' => round((float) $row->quantity, 3),
                'total' => round((float) $row->total, 2),
            ])
            ->all();

        $summary = [
            'categories' => $total,
            'total_quantity' => round((float) $sums->total_quantity, 3),
            'total_amount' => round((float) $sums->total_amount, 2),
        ];

        return [$rows, $summary, $total];
    }
}
