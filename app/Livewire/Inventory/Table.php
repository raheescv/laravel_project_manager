<?php

namespace App\Livewire\Inventory;

use App\Actions\Product\Inventory\GetAction;
use App\Actions\Product\Inventory\ResetStockAction;
use App\Actions\Product\InventoryProductWiseAction;
use App\Exports\InventoryExport;
use App\Exports\InventoryProductWiseExport;
use App\Http\Controllers\InventoryBarcodeUpdateController;
use App\Http\Controllers\InventoryStockAdjustmentController;
use App\Jobs\Export\ExportInventoryJob;
use App\Jobs\Export\ExportInventoryProductWiseJob;
use App\Models\Configuration;
use App\Models\Inventory;
use App\Support\TenantCache;
use Exception;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

class Table extends Component
{
    use WithPagination;

    public $search = '';

    public $department_id = '';

    public $main_category_id = '';

    public $sub_category_id = '';

    public $product_id = '';

    public $stock_quantity_filter = 'non_zero';

    public $branch_id = '';

    public $brand_id = '';

    public $size = '';

    public $barcode = '';

    public $unit_id = '';

    public $limit = 100;

    public $code = '';

    public $selected = [];

    public $selectAll = false;

    public $sortField = 'inventories.id';

    public $sortDirection = 'desc';

    public $inventory_visible_column = [];

    protected $paginationTheme = 'bootstrap';

    public $product_name = '';   // <— Missing property FIXED

    public $resetReason = '';

    public $image_status = '';

    protected $listeners = [
        'Inventory-Refresh-Component' => '$refresh',
    ];

    public function mount()
    {
        // Cache configuration to avoid repeated database queries
        $this->branch_id = [session('branch_id')];

        $config = Configuration::where('key', 'inventory_visible_column')->value('value');
        $this->inventory_visible_column = array_merge($this->getDefaultColumns(), $config ? (array) json_decode($config, true) : []);
    }

    protected function getDefaultColumns()
    {
        return [
            'branch' => true,
            'image' => false,
            'department' => true,
            'main_category' => true,
            'sub_category' => true,
            'unit' => true,
            'brand_id' => true,
            'size' => true,
            'color' => true,
            'code' => true,
            'product_name' => true,
            'quantity' => true,
            'cost' => true,
            'total' => true,
            'mrp' => true,
            'barcode' => true,
            'batch' => true,
        ];
    }

    public function export()
    {
        abort_unless(auth()->user()?->can('inventory.export'), 403);
        try {
            $filters = $this->getFilters();
            // Get filtered count for better decision making
            $filteredCount = $this->getFilteredCount($filters);
            if ($filteredCount > 2000) {
                ExportInventoryJob::dispatch(Auth::user(), $filters);
                $this->dispatch('success', ['message' => 'Export started! You will receive the file in your mailbox shortly.']);
            } else {
                $exportFileName = 'inventory_'.now()->format('Y-m-d_H-i-s').'.xlsx';

                return Excel::download(new InventoryExport($filters), $exportFileName);
            }
        } catch (Exception $e) {
            $this->dispatch('error', ['message' => 'Export failed: '.$e->getMessage()]);
        }
    }

    public function exportProductWise()
    {
        abort_unless(auth()->user()?->can('inventory.export'), 403);
        try {
            $filters = $this->getFilters();

            // Get filtered count for better decision making
            $filteredCount = $this->getProductWiseFilteredCount($filters);

            if ($filteredCount > 2000) {
                ExportInventoryProductWiseJob::dispatch(Auth::user(), $filters);
                $this->dispatch('success', ['message' => 'Product Wise Export started! You will receive the file in your mailbox shortly.']);
            } else {
                $exportFileName = 'inventory_product_wise_'.now()->format('Y-m-d_H-i-s').'.xlsx';

                return Excel::download(new InventoryProductWiseExport($filters), $exportFileName);
            }
        } catch (Exception $e) {
            $this->dispatch('error', ['message' => 'Product Wise Export failed: '.$e->getMessage()]);
        }
    }

    protected function getFilters()
    {
        return [
            'branch_id' => $this->branch_id,
            'department_id' => $this->department_id,
            'main_category_id' => $this->main_category_id,
            'sub_category_id' => $this->sub_category_id,
            'product_id' => $this->product_id,
            'unit_id' => $this->unit_id,
            'brand_id' => $this->brand_id,
            'size' => $this->size,
            'barcode' => $this->barcode,
            'code' => $this->code,
            'stock_quantity_filter' => $this->stock_quantity_filter,
            'image_status' => $this->image_status,
            'search' => $this->search,
            'product_name' => $this->product_name,
            'sortField' => $this->sortField,
            'sortDirection' => $this->sortDirection,
        ];
    }

    protected function getFilteredCount($filters)
    {
        // Cache the filtered count for better performance
        $cacheKey = TenantCache::key('inventory_filtered_count_'.md5(serialize($filters)));

        return cache()->remember($cacheKey, now()->addMinutes(5), function () {
            return (new GetAction())->execute($this->getFilters())->count();
        });
    }

    protected function getProductWiseFilteredCount($filters)
    {
        // Cache the filtered count for better performance
        $cacheKey = 'inventory_product_wise_filtered_count_'.md5(serialize($filters));

        return cache()->remember($cacheKey, now()->addMinutes(5), function () use ($filters) {
            return (new InventoryProductWiseAction())->execute($filters)->get()->count();
        });
    }

    public function clearCache()
    {
        // Clear all inventory-related cache when needed
        cache()->forget('inventory_visible_column_'.(Auth::user()->id ?? 'guest'));
        $this->dispatch('success', ['message' => 'Cache cleared successfully']);
    }

    public function sortBy($field)
    {
        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'desc';
        }
    }

    public function updated($key, $value)
    {
        if ($key === 'selectAll' || preg_match('/^selected\..*/', $key)) {
            return;
        }

        $this->resetPage();
    }

    public function updatedSelectAll($value)
    {
        if ($value) {
            $this->selected = $this->buildQuery()
                ->limit(2000)
                ->pluck('inventories.id')
                ->map(fn ($id) => (string) $id)
                ->all();

            return;
        }

        $this->selected = [];
    }

    public function clearSelection(): void
    {
        $this->selected = [];
        $this->selectAll = false;
    }

    public function openResetStockModal()
    {
        $this->resetReason = '';
        $this->dispatch('openResetStockModal');
    }

    public function closeResetStockModal()
    {
        $this->resetReason = '';
        $this->dispatch('closeResetStockModal');
    }

    public function resetStock()
    {
        abort_unless(auth()->user()?->can('inventory.reset stock'), 403);
        try {
            $this->validate([
                'resetReason' => 'required|string|min:3|max:100',
            ], [
                'resetReason.required' => 'Please provide a reason for resetting the stock.',
                'resetReason.min' => 'The reason must be at least 3 characters.',
                'resetReason.max' => 'The reason must not exceed 100 characters.',
            ]);

            $filters = $this->getFilters();
            $userId = Auth::id();

            $response = (new ResetStockAction())->execute($filters, $this->resetReason, $userId);
            if (! $response['success']) {
                throw new Exception($response['message']);
            }
            $this->dispatch('success', ['message' => $response['message']]);
            $this->dispatch('Inventory-Refresh-Component');
            $this->dispatch('closeResetStockModal');
        } catch (Exception $e) {
            $this->dispatch('error', ['message' => $e->getMessage()]);
        }
    }

    public function addSelectedToBarcodeCart()
    {
        if (empty($this->selected)) {
            $this->dispatch('error', ['message' => 'Please select at least one inventory item.']);

            return;
        }

        $inventories = Inventory::query()
            ->with('product')
            ->whereNull('employee_id')
            ->whereIn('id', $this->selected)
            ->get();

        $addedCount = $this->storeBarcodeCartItems($inventories);

        if ($addedCount === 0) {
            $this->dispatch('error', ['message' => 'No selected inventory items were added to the barcode cart.']);

            return;
        }

        $this->clearSelection();
        $this->dispatch('success', [
            'message' => "{$addedCount} item(s) added to the barcode cart.",
            'link' => route('inventory::barcode::cart::index'),
            'linkText' => 'Open barcode cart',
        ]);
    }

    /**
     * Collects the selected rows into the session-held stock adjustment list,
     * so items can be gathered across searches and pages before adjusting.
     */
    public function addSelectedToStockAdjustment()
    {
        $this->addSelectedToSessionList(
            InventoryStockAdjustmentController::SESSION_KEY,
            'stock adjustment',
            route('inventory::stock-adjustment'),
            'Open stock adjustment',
        );
    }

    /**
     * Collects the selected rows into the session-held barcode update list.
     */
    public function addSelectedToBarcodeUpdate()
    {
        abort_unless(Auth::user()->can('inventory.barcode update'), 403);

        $this->addSelectedToSessionList(
            InventoryBarcodeUpdateController::SESSION_KEY,
            'barcode update',
            route('inventory::barcode-update::index'),
            'Open barcode update',
        );
    }

    protected function addSelectedToSessionList(string $sessionKey, string $listName, string $link, string $linkText): void
    {
        $selectedIds = collect($this->selected)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();

        if ($selectedIds->isEmpty()) {
            $this->dispatch('error', ['message' => 'Please select at least one inventory item.']);

            return;
        }

        $eligibleIds = Inventory::query()
            ->whereNull('employee_id')
            ->whereIn('id', $selectedIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id);

        if ($eligibleIds->isEmpty()) {
            $this->dispatch('error', ['message' => "No selected inventory items can be added to {$listName}."]);

            return;
        }

        $existingIds = collect(session($sessionKey, []))->map(fn ($id) => (int) $id);
        $newIds = $eligibleIds->diff($existingIds);
        $listIds = $existingIds->merge($newIds)->unique()->values()->all();

        session([$sessionKey => $listIds]);

        $this->clearSelection();
        $this->dispatch('success', [
            'message' => "{$newIds->count()} item(s) added to {$listName} (".count($listIds).' in list).',
            'link' => $link,
            'linkText' => $linkText,
        ]);
    }

    /**
     * @param  Collection<int, Inventory>  $inventories
     */
    protected function storeBarcodeCartItems(Collection $inventories): int
    {
        $cartItems = session('cart_items', []);
        $addedCount = 0;

        foreach ($inventories as $inventory) {
            if (! $inventory->product) {
                continue;
            }

            $cartKey = 'inventory_'.$inventory->id;

            if (isset($cartItems[$cartKey])) {
                $cartItems[$cartKey]['quantity']++;
            } else {
                $cartItems[$cartKey] = [
                    'item_type' => 'inventory',
                    'inventory_id' => $inventory->id,
                    'product_id' => $inventory->product_id,
                    'name' => $inventory->product->name,
                    'barcode' => $inventory->barcode,
                    'size' => $inventory->product->size,
                    'mrp' => $inventory->product->mrp,
                    'quantity' => 1,
                    'image' => $inventory->product->thumbnail,
                    'type' => $inventory->product->type,
                    'available_quantity' => $inventory->quantity,
                ];
            }

            $addedCount++;
        }

        uasort($cartItems, fn (array $first, array $second) => ($first['product_id'] ?? 0) <=> ($second['product_id'] ?? 0));

        session(['cart_items' => $cartItems]);

        return $addedCount;
    }

    public function render()
    {
        $query = $this->buildQuery();

        // Clone for totals calculation
        $totalData = clone $query;
        $total = $totalData->sum('inventories.total');
        $quantity = $totalData->sum('inventories.quantity');

        // Apply pagination
        $data = $query->paginate($this->limit);

        return view('livewire.inventory.table', [
            'data' => $data,
            'total' => $total,
            'quantity' => $quantity,
            'colourPalette' => \App\Support\ProductColours::palette(),
        ]);
    }

    protected function buildQuery()
    {
        return (new GetAction())->execute($this->getFilters())
            ->select([
                'inventories.id',
                'inventories.cost',
                'inventories.quantity',
                'inventories.total',
                'inventories.barcode',
                'inventories.batch',
                'inventories.created_at',
                'product_id',
                'products.name',
                'products.code',
                'products.mrp',
                'brands.name as brand_name',
                'products.size',
                'products.color',
                'products.name_arabic',
                'products.department_id',
                'departments.name as department_name',
                'products.main_category_id',
                'main_categories.name as main_category_name',
                'products.sub_category_id',
                'sub_categories.name as sub_category_name',
                'products.unit_id',
                'units.name as unit_name',
                'branch_id',
                'branches.name as branch_name',
                'products.thumbnail',
            ]);
    }
}
