<?php

namespace App\Actions\Student\PreOrder;

use App\Models\Branch;
use App\Models\Sale;
use App\Models\StudentPreOrderCollection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * The pre-order listing (Students → Pre-orders) and the client pre-order summary
 * it downloads: one row for every item served on a paid pre-order in the period,
 * with the student's name, registration number, grade, class, the item's category,
 * the quantity and its value as billed on the sale.
 *
 * Read from the paid days (a collection with a completed sale), like the parent's
 * report, so a refunded day never shows and values are what was charged then. The
 * sale is matched through Sale::query() so its tenant, branch-access and
 * soft-delete scopes apply. Read-only, so it returns values directly.
 * Page: Report\Student\PreOrderReport; Excel: PreOrderClientReportExport; PDF: print/student/pre-order-report.
 *
 * @phpstan-type Filters array{from: string, to: string, branch_id?: ?int, branch_ids?: list<int>, grade?: ?string, section?: ?string, search?: ?string, sort_field?: ?string, sort_direction?: ?string}
 */
class ClientReportAction
{
    /** Column the listing can be sorted by => the SQL it sorts on. */
    public const SORTABLE = [
        'date' => 'student_pre_order_collections.date',
        'student' => 'accounts.name',
        'grade' => 'student_details.grade',
        'product' => 'products.name',
        'quantity' => 'sale_items.quantity',
        'value' => 'sale_items.total',
    ];

    /**
     * @param  Filters  $filters
     * @return array{
     *     from: Carbon,
     *     to: Carbon,
     *     branchName: ?string,
     *     rows: list<array{date: Carbon, first_name: string, last_name: string, admission_no: string, grade: string, section: string, category: string, product: string, quantity: float, value: float}>,
     *     students: int,
     *     orders: int,
     *     quantity: float,
     *     total: float
     * }
     */
    public function execute(array $filters): array
    {
        $rows = self::query($filters)->get()->map(fn ($row): array => self::row($row))->all();

        return [
            'from' => Carbon::parse($filters['from'])->startOfDay(),
            'to' => Carbon::parse($filters['to'])->startOfDay(),
            'branchName' => self::branchName($filters),
            'rows' => $rows,
            ...self::totals($filters),
        ];
    }

    /**
     * Every served item line matching [$filters], in listing order.
     *
     * @param  Filters  $filters
     * @return Builder<StudentPreOrderCollection>
     */
    public static function query(array $filters): Builder
    {
        $sortField = self::SORTABLE[$filters['sort_field'] ?? ''] ?? null;
        $direction = ($filters['sort_direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

        return self::base($filters)
            ->leftJoin('categories', 'categories.id', '=', 'products.main_category_id')
            ->leftJoin('branches', 'branches.id', '=', 'sales.branch_id')
            ->select([
                'student_pre_order_collections.date',
                'student_pre_order_collections.account_id',
                'accounts.name as student_name',
                'student_details.admission_no',
                'student_details.grade',
                'student_details.section',
                'categories.name as category_name',
                'products.name as product_name',
                'sale_items.id as sale_item_id',
                'sale_items.quantity',
                'sale_items.total',
                'sales.id as sale_id',
                'sales.invoice_no',
                'branches.name as branch_name',
            ])
            ->when($sortField, fn (Builder $query) => $query->orderBy($sortField, $direction))
            ->orderBy('student_pre_order_collections.date')
            ->orderBy('student_details.grade')
            ->orderBy('student_details.section')
            ->orderBy('accounts.name')
            ->orderBy('products.name')
            ->orderBy('sale_items.id');
    }

    /**
     * The summary cards: paid days (orders), students, items and value.
     *
     * @param  Filters  $filters
     * @return array{students: int, orders: int, quantity: float, total: float}
     */
    public static function totals(array $filters): array
    {
        $totals = self::base($filters)
            ->selectRaw('COUNT(DISTINCT student_pre_order_collections.account_id) as students')
            ->selectRaw('COUNT(DISTINCT student_pre_order_collections.id) as orders')
            ->selectRaw('COALESCE(SUM(sale_items.quantity), 0) as quantity')
            ->selectRaw('COALESCE(SUM(sale_items.total), 0) as total')
            ->toBase()
            ->first();

        return [
            'students' => (int) ($totals->students ?? 0),
            'orders' => (int) ($totals->orders ?? 0),
            'quantity' => (float) ($totals->quantity ?? 0),
            'total' => round((float) ($totals->total ?? 0), 2),
        ];
    }

    /**
     * One query row as the sheet and the PDF lay it out.
     *
     * @return array{date: Carbon, first_name: string, last_name: string, admission_no: string, grade: string, section: string, category: string, product: string, quantity: float, value: float}
     */
    public static function row(object $row): array
    {
        [$firstName, $lastName] = self::splitName((string) $row->student_name);

        return [
            'date' => Carbon::parse($row->date)->startOfDay(),
            'first_name' => $firstName,
            'last_name' => $lastName,
            'admission_no' => (string) $row->admission_no,
            'grade' => (string) $row->grade,
            'section' => (string) $row->section,
            'category' => (string) $row->category_name,
            'product' => (string) ($row->product_name ?? 'Item no longer sold'),
            'quantity' => (float) $row->quantity,
            'value' => round((float) $row->total, 2),
        ];
    }

    /**
     * The branch (or branches, by name) the filters narrow the report to; null for all.
     *
     * @param  Filters  $filters
     */
    private static function branchName(array $filters): ?string
    {
        $branchIds = array_filter([...($filters['branch_ids'] ?? []), $filters['branch_id'] ?? null]);
        if ($branchIds === []) {
            return null;
        }

        return Branch::query()->whereKey($branchIds)->orderBy('name')->pluck('name')->implode(', ') ?: null;
    }

    /**
     * Students are saved with one name, so the first word is the first name and the
     * rest the last name ("Sara Ahmed Saleh" → "Sara", "Ahmed Saleh").
     *
     * @return array{0: string, 1: string}
     */
    public static function splitName(string $name): array
    {
        $parts = preg_split('/\s+/u', trim($name), 2) ?: [];

        return [$parts[0] ?? '', $parts[1] ?? ''];
    }

    /**
     * Paid days in the period joined to their sale lines, with the filters applied.
     *
     * @param  Filters  $filters
     * @return Builder<StudentPreOrderCollection>
     */
    private static function base(array $filters): Builder
    {
        $search = trim((string) ($filters['search'] ?? ''));

        return StudentPreOrderCollection::query()
            ->join('sales', 'sales.id', '=', 'student_pre_order_collections.sale_id')
            ->join('sale_items', 'sale_items.sale_id', '=', 'sales.id')
            ->join('accounts', 'accounts.id', '=', 'student_pre_order_collections.account_id')
            ->leftJoin('student_details', 'student_details.account_id', '=', 'accounts.id')
            ->leftJoin('products', 'products.id', '=', 'sale_items.product_id')
            ->whereIn('student_pre_order_collections.sale_id', Sale::query()->select('sales.id')->where('sales.status', 'completed'))
            ->whereNull('sale_items.deleted_at')
            ->whereDate('student_pre_order_collections.date', '>=', $filters['from'])
            ->whereDate('student_pre_order_collections.date', '<=', $filters['to'])
            ->when($filters['branch_id'] ?? null, fn (Builder $query, $branchId) => $query->where('sales.branch_id', (int) $branchId))
            ->when($filters['branch_ids'] ?? null, fn (Builder $query, array $branchIds) => $query->whereIn('sales.branch_id', array_map('intval', $branchIds)))
            ->when(($filters['grade'] ?? '') !== '', fn (Builder $query) => $query->where('student_details.grade', $filters['grade']))
            ->when(($filters['section'] ?? '') !== '', fn (Builder $query) => $query->where('student_details.section', $filters['section']))
            ->when($search !== '', fn (Builder $query) => $query->where(function (Builder $inner) use ($search): void {
                $inner->where('accounts.name', 'like', "%{$search}%")
                    ->orWhere('student_details.admission_no', 'like', "%{$search}%")
                    ->orWhere('products.name', 'like', "%{$search}%")
                    ->orWhere('sales.invoice_no', 'like', "%{$search}%");
            }));
    }
}
