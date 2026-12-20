<?php

namespace App\Livewire\Product;

use App\Actions\Product\DeleteAction;
use App\Exports\ProductExport;
use App\Jobs\Export\ExportProductJob;
use App\Livewire\Concerns\HasColumnPreferences;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Configuration;
use App\Models\Department;
use App\Models\Product;
use App\Models\Unit;
use App\Services\TenantService;
use App\Support\ProductColours;
use App\Support\TenantCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Session;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

class Table extends Component
{
    use HasColumnPreferences;
    use WithPagination;

    /**
     * Covering index over `search_text` (+ tenant, soft delete, type, family, price, cost).
     * MySQL overprices scanning its wide keys and walks the full rows instead, so search pins it.
     */
    private const SEARCH_INDEX = 'idx_products_search';

    /** Dropdown filters that match their column exactly. */
    private const EXACT_FILTERS = ['department_id', 'main_category_id', 'sub_category_id', 'brand_id', 'unit_id', 'status'];

    /** Columns the headers may sort by. */
    private const SORTABLE = ['id', 'department_id', 'main_category_id', 'sub_category_id', 'unit_id', 'brand_id', 'variant_value', 'size', 'color', 'code', 'name', 'name_arabic', 'barcode', 'cost', 'mrp'];

    public $search = '';

    public $department_id = '';

    public $main_category_id = '';

    public $sub_category_id = '';

    public $brand_id = '';

    public $is_selling = '';

    public $unit_id = '';

    public $status = '';

    public $image_status = '';

    public $size = '';

    /** Exact colour (case-insensitive); a variant's colour leads to its family when grouped. */
    public string $color = '';

    /** Product code (SKU) filter; exact match, a variant's code leads to its family. */
    public string $sku = '';

    /** '' every product, 'main' only parent_id null (heads + standalone), 'variants' only parent_id set. */
    public string $variant = '';

    public $limit = 50;

    /** Tighter rows; remembered for the session. */
    #[Session(key: 'product.table.compact')]
    public bool $compact = false;

    public $selected = [];

    public $selectAll = false;

    public $sortField = 'id';

    public $sortDirection = 'desc';

    /** One row per family (head + its size / colour variants) instead of one per variant. */
    public bool $groupVariants = true;

    /** @var array<int, int> family heads whose variants are expanded */
    public array $openFamilies = [];

    protected $paginationTheme = 'bootstrap';

    protected $listeners = [
        'Product-Refresh-Component' => '$refresh',
    ];

    /** @var array<string, bool>|null tenant-wide starting columns, read once per request */
    private ?array $tenantDefaultColumns = null;

    public function mount(): void
    {
        $this->initializeColumnPreferences();
    }

    /**
     * Shipped columns, overlaid with the tenant's old shared choice so each user
     * starts from what the shop already had before picking their own.
     *
     * @return array<string, bool>
     */
    protected function defaultColumns(): array
    {
        if ($this->tenantDefaultColumns === null) {
            $shipped = [
                'id' => true,
                'image' => false,
                'department' => true,
                'main_category' => true,
                'sub_category' => true,
                'unit' => true,
                'brand' => true,
                'variant_value' => true,
                'size' => true,
                'color' => true,
                'code' => true,
                'name_arabic' => true,
                'barcode' => true,
                'cost' => true,
                'mrp' => true,
            ];
            $tenant = json_decode((string) Configuration::where('key', 'product_visible_column')->value('value'), true);
            $this->tenantDefaultColumns = array_merge($shipped, array_map(fn ($visible) => (bool) $visible, array_intersect_key(is_array($tenant) ? $tenant : [], $shipped)));
        }

        return $this->tenantDefaultColumns;
    }

    protected function columnPreferenceKey(): string
    {
        return 'product.table.columns';
    }

    /** @return array<string, string> */
    protected function columnLabels(): array
    {
        return [
            'id' => 'ID',
            'image' => 'Image',
            'name_arabic' => 'Arabic Name',
            'variant_value' => 'Design / Flavour',
            'size' => 'Size',
            'color' => 'Color',
            'code' => 'SKU Code',
            'barcode' => 'Barcode',
            'department' => 'Department',
            'main_category' => 'Main Category',
            'sub_category' => 'Sub Category',
            'brand' => 'Brand',
            'unit' => 'Unit',
            'cost' => 'Cost',
            'mrp' => 'MRP',
        ];
    }

    /**
     * Deletes the selected products one by one. Variants go before their family
     * head, so a whole selected family deletes cleanly; any product that cannot
     * be deleted is skipped (its own work rolled back) without blocking the rest.
     */
    public function delete(): void
    {
        abort_unless(auth()->user()?->can('product.delete'), 403);
        if (! count($this->selected)) {
            $this->dispatch('error', ['message' => 'Please select any item to delete.']);

            return;
        }

        $orderedIds = Product::query()
            ->whereIn('id', $this->selected)
            ->orderByRaw('parent_id IS NULL')
            ->orderBy('id')
            ->pluck('id');

        $deletedCount = 0;
        $skippedMessages = [];
        foreach ($orderedIds as $id) {
            DB::beginTransaction();
            try {
                $response = (new DeleteAction())->execute($id);
                if (! $response['success']) {
                    throw new \Exception($response['message'], 1);
                }
                DB::commit();
                $deletedCount++;
            } catch (\Throwable $e) {
                DB::rollBack();
                $skippedMessages[] = $e->getMessage();
            }
        }

        if ($deletedCount) {
            $this->dispatch('success', ['message' => "Successfully Deleted {$deletedCount} items"]);
        }
        if ($skippedMessages) {
            $preview = implode(' ', array_slice(array_unique($skippedMessages), 0, 3));
            $this->dispatch($deletedCount ? 'warning' : 'error', ['message' => 'Skipped '.count($skippedMessages).' items: '.$preview]);
        }

        if ($deletedCount > 10) {
            $this->resetPage();
        }
        $this->selected = [];
        $this->selectAll = false;
        $this->dispatch('RefreshProductTable');
    }

    public function updateSelling(bool $isSelling): void
    {
        $this->bulkUpdateFlag('is_selling', $isSelling, $isSelling ? 'selling' : 'not selling');
    }

    public function updateFavorite(bool $isFavorite): void
    {
        $this->bulkUpdateFlag('is_favorite', $isFavorite, $isFavorite ? 'favorite' : 'not favorite');
    }

    /** Sets one boolean column on every selected product inside a single transaction. */
    private function bulkUpdateFlag(string $column, bool $value, string $label): void
    {
        abort_unless(auth()->user()?->can('product.edit'), 403);
        if (! count($this->selected)) {
            $this->dispatch('error', ['message' => 'Please select any item to update.']);

            return;
        }
        try {
            DB::beginTransaction();
            $products = Product::product()->whereIn('id', $this->selected)->get();
            foreach ($products as $product) {
                $product->update([$column => $value]);
            }
            DB::commit();
            $this->dispatch('success', ['message' => 'Marked '.$products->count().' items as '.$label]);
            $this->clearSelection();
        } catch (\Exception $e) {
            DB::rollback();
            $this->dispatch('error', ['message' => $e->getMessage()]);
        }
    }

    public function clearSelection(): void
    {
        $this->selected = [];
        $this->selectAll = false;
    }

    public function updated($key, $value)
    {
        if (! in_array($key, ['selectAll', 'openFamilies', 'compact', 'columns']) && ! preg_match('/^(selected|columns)\..*/', $key)) {
            $this->resetPage();
            $this->syncSelectAll();
        }
    }

    /** Variants are hidden in grouped mode, so asking for them switches to one row per variant. */
    public function updatedVariant(string $value): void
    {
        if ($value === 'variants') {
            $this->groupVariants = false;
            $this->syncSelectAll();
        }
    }

    public function updatedGroupVariants(bool $value): void
    {
        if ($value && $this->variant === 'variants') {
            $this->variant = '';
            $this->syncSelectAll();
        }
    }

    public function updatedSelectAll($value)
    {
        $this->selected = $value ? $this->filteredSelection() : [];
    }

    /** With Select All on, keeps the selection equal to what the current filters list. */
    private function syncSelectAll(): void
    {
        if ($this->selectAll) {
            $this->selected = $this->filteredSelection();
        }
    }

    /** @return array<int, int> ids of the filtered products, in list order, capped at 2000 */
    private function filteredSelection(): array
    {
        return $this->productsQuery()->select('products.id')->limit(2000)->pluck('products.id')->all();
    }

    /** Resets one filter chip; the browser clears the matching TomSelect. */
    public function clearFilter(string $key): void
    {
        if (! array_key_exists($key, $this->filterLabels())) {
            return;
        }
        $this->{$key} = '';
        $this->resetPage();
        $this->syncSelectAll();
        $this->dispatch('product-filters-cleared', keys: [$key]);
    }

    /** Resets every filter and the search box. */
    public function clearFilters(): void
    {
        $keys = array_keys($this->activeFilters());
        foreach ($keys as $key) {
            $this->{$key} = '';
        }
        $this->search = '';
        $this->resetPage();
        $this->syncSelectAll();
        $this->dispatch('product-filters-cleared', keys: $keys);
    }

    /**
     * Applied filters as removable chips, keyed by property.
     *
     * @return array<string, array{label: string, value: string}>
     */
    public function activeFilters(): array
    {
        $names = [
            'department_id' => fn ($id) => Department::query()->whereKey($id)->value('name'),
            'main_category_id' => fn ($id) => Category::query()->whereKey($id)->value('name'),
            'sub_category_id' => fn ($id) => Category::query()->whereKey($id)->value('name'),
            'brand_id' => fn ($id) => Brand::query()->whereKey($id)->value('name'),
            'unit_id' => fn ($id) => Unit::query()->whereKey($id)->value('name'),
            'status' => fn ($value) => activeOrDisabled()[$value] ?? $value,
            'image_status' => fn ($value) => ['with_image' => 'With image', 'without_image' => 'Without image'][$value] ?? $value,
            'variant' => fn ($value) => ['main' => 'Main products only', 'variants' => 'Variants only'][$value] ?? $value,
            'is_selling' => fn () => 'Currently selling',
            'color' => fn ($value) => ProductColours::displayName($value),
        ];

        $chips = [];
        foreach ($this->filterLabels() as $key => $label) {
            $value = $this->{$key};
            if ($value === '' || $value === null || $value === false) {
                continue;
            }
            $chips[$key] = ['label' => $label, 'value' => (string) (isset($names[$key]) ? ($names[$key]($value) ?? $value) : trim((string) $value))];
        }

        return $chips;
    }

    /** @return array<string, string> filter property => chip label */
    private function filterLabels(): array
    {
        return [
            'sku' => 'SKU',
            'department_id' => 'Department',
            'main_category_id' => 'Category',
            'sub_category_id' => 'Sub category',
            'brand_id' => 'Brand',
            'unit_id' => 'Unit',
            'size' => 'Size',
            'color' => 'Colour',
            'status' => 'Status',
            'image_status' => 'Image',
            'variant' => 'Variant',
            'is_selling' => 'Sales',
        ];
    }

    public function export()
    {
        abort_unless(auth()->user()?->can('product.export'), 403);
        $filter = [
            'type' => 'product',
            'department_id' => $this->department_id,
            'main_category_id' => $this->main_category_id,
            'sub_category_id' => $this->sub_category_id,
            'brand_id' => $this->brand_id,
            'is_selling' => $this->is_selling,
            'unit_id' => $this->unit_id,
            'status' => $this->status,
            'image_status' => $this->image_status,
            'variant' => $this->variant,
            'size' => trim((string) $this->size),
            'color' => trim($this->color),
        ];
        $count = Product::service()->count();
        if ($count > 2000) {
            ExportProductJob::dispatch(Auth::user(), $filter);
            $this->dispatch('success', ['message' => 'You will get your file in your mailbox.']);
        } else {
            $exportFileName = 'Product_'.now()->timestamp.'.xlsx';

            return Excel::download(new ProductExport($filter), $exportFileName);
        }
    }

    /**
     * Every size used on a product, in natural order (S, M… stay as typed; 40 before 100).
     *
     * @return array<int, string>
     */
    #[Computed]
    public function sizeOptions(): array
    {
        $sizes = $this->filterOptionValues()['size'];
        natcasesort($sizes);

        return array_values($sizes);
    }

    /**
     * Every colour used on a product, as stored value => on-screen name.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function colourOptions(): array
    {
        $colours = [];
        foreach ($this->filterOptionValues()['color'] as $colour) {
            $colours[$colour] = ProductColours::displayName($colour);
        }
        asort($colours, SORT_NATURAL | SORT_FLAG_CASE);

        return $colours;
    }

    /**
     * The sizes and colours on file, cached per tenant: scanning every product for them
     * on each keystroke of the search box was a third of the request. Product saves that
     * touch size / colour clear it ({@see Product::forgetFilterOptions()}).
     *
     * @return array{size: array<int, string>, color: array<int, string>}
     */
    private function filterOptionValues(): array
    {
        $build = fn (): array => ['size' => $this->distinctValues('size'), 'color' => $this->distinctValues('color')];
        $tenantId = app(TenantService::class)->getCurrentTenantId();

        return $tenantId
            ? Cache::remember(TenantCache::key(Product::FILTER_OPTIONS_CACHE_KEY, $tenantId), now()->addHours(6), $build)
            : $build();
    }

    /**
     * Trimmed, non-empty values of a column across products; "black" and "Black" count once,
     * spelt the way the oldest product has it (not however an index happens to return them).
     *
     * @return array<int, string>
     */
    private function distinctValues(string $column): array
    {
        $values = [];
        $spellings = Product::query()
            ->product()
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->selectRaw("products.{$column} COLLATE utf8mb4_bin as spelling, MIN(products.id) as first_id")
            ->groupBy('spelling')
            ->orderBy('first_id')
            ->pluck('spelling');
        foreach ($spellings as $value) {
            $value = trim((string) $value);
            if ($value !== '') {
                $values[mb_strtolower($value)] ??= $value;
            }
        }

        return array_values($values);
    }

    public function toggleFamily(int $id): void
    {
        $this->openFamilies = in_array($id, $this->openFamilies, true)
            ? array_values(array_diff($this->openFamilies, [$id]))
            : [...$this->openFamilies, $id];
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

    public function render()
    {
        $data = $this->productsQuery()->paginate($this->limit, total: fn (): int => $this->productsQuery(forCount: true)->toBase()->getCountForPagination());
        $familyIds = $this->groupVariants ? $data->getCollection()->filter(fn (Product $row) => $row->variants_count > 0)->pluck('id')->all() : [];
        $this->loadOpenFamilies($data->getCollection(), $familyIds);

        return view('livewire.product.table', [
            'data' => $data,
            'rowFacets' => $this->rowFacets($data->getCollection(), $familyIds),
            'colourPalette' => ProductColours::palette(),
            'activeFilters' => $this->activeFilters(),
            'columnLabels' => $this->columnLabels(),
        ]);
    }

    /**
     * Design / size / colour chips per listed row. A family's chips cover its head and
     * every variant, read as distinct values in one grouped query instead of loading
     * each variant (a page of large families used to hydrate thousands of models).
     * Values keep the order they first appear in (head first, then by variant id).
     *
     * @param  Collection<int, Product>  $rows
     * @param  array<int, int>  $familyIds  listed heads that have variants
     * @return array<int, array{designs: Collection<int, string>, sizes: Collection<int, string>, colours: Collection<int, string>}>
     */
    private function rowFacets(Collection $rows, array $familyIds): array
    {
        $facets = ['variant_value' => 'designs', 'size' => 'sizes', 'color' => 'colours'];
        $values = [];
        foreach ($rows as $row) {
            foreach ($facets as $column => $facet) {
                $values[$row->id][$facet] = [$row->{$column}];
            }
        }

        if ($familyIds) {
            $variantValues = null;
            foreach ($facets as $column => $facet) {
                $query = Product::query()
                    ->whereIn('parent_id', $familyIds)
                    ->whereNotNull($column)
                    ->where($column, '!=', '')
                    ->select('parent_id')
                    ->selectRaw('? as facet, MIN(id) as first_id', [$facet])
                    ->addSelect("{$column} as value")
                    ->groupBy('parent_id', $column)
                    ->toBase();
                $variantValues = $variantValues ? $variantValues->unionAll($query) : $query;
            }
            foreach ($variantValues->get()->sortBy('first_id') as $variantValue) {
                $values[$variantValue->parent_id][$variantValue->facet][] = $variantValue->value;
            }
        }

        return array_map(fn (array $row) => [
            'designs' => $this->distinctChips($row['designs'], caseInsensitive: true),
            'sizes' => $this->distinctChips($row['sizes'], caseInsensitive: false),
            'colours' => $this->distinctChips($row['colours'], caseInsensitive: true),
        ], $values);
    }

    /**
     * @param  array<int, mixed>  $values
     * @return Collection<int, string>
     */
    private function distinctChips(array $values, bool $caseInsensitive): Collection
    {
        return collect($values)
            ->map(fn ($value) => trim((string) $value))
            ->filter(fn (string $value) => $value !== '')
            ->unique(fn (string $value) => $caseInsensitive ? mb_strtolower($value) : $value)
            ->values();
    }

    /**
     * Full variant rows only for the families the user has expanded on this page.
     *
     * @param  Collection<int, Product>  $rows
     * @param  array<int, int>  $familyIds
     */
    private function loadOpenFamilies(Collection $rows, array $familyIds): void
    {
        $openIds = array_values(array_intersect($familyIds, array_map('intval', $this->openFamilies)));
        if (! $openIds) {
            return;
        }

        $variants = Product::query()
            ->whereIn('parent_id', $openIds)
            ->get(['id', 'parent_id', 'name', 'code', 'barcode', 'size', 'color', 'variant_value', 'cost', 'mrp'])
            ->sortBy('id')
            ->groupBy('parent_id');

        foreach ($rows as $row) {
            if (in_array($row->id, $openIds, true)) {
                $row->setRelation('variants', $variants->get($row->id, new EloquentCollection())->values());
            }
        }
    }

    /**
     * The list query. In grouped mode a family is listed (by its head) when the
     * head or any of its variants matches the search, size, colour or SKU code.
     *
     * A flat page keeps the search inline: walking ids newest-first stops after one
     * page of hits. Its total has to visit every match, so the count (and the grouped
     * list, whose family subquery always visits every match) reads the covering index.
     */
    protected function productsQuery(bool $forCount = false): Builder
    {
        $searchIndex = $this->groupVariants || $forCount ? self::SEARCH_INDEX : null;
        $terms = preg_split('/\s+/', trim((string) $this->search), -1, PREG_SPLIT_NO_EMPTY);
        $size = trim((string) $this->size);
        $sku = trim($this->sku);
        $colour = trim($this->color);

        $query = Product::query()
            ->product()
            ->with(['brand:id,name', 'department:id,name', 'mainCategory:id,name', 'subCategory:id,name', 'unit:id,name'])
            ->withCount('variants')
            ->when($this->groupVariants, fn (Builder $query) => $query->familyHeads())
            ->when($terms, fn (Builder $query) => $this->whereFamilyMatches($query, fn (Builder $member) => $this->matchSearchTerms($member, $terms), $searchIndex))
            ->when($size !== '', fn (Builder $query) => $this->whereFamilyMatches($query, fn (Builder $member) => $member->where('size', $size)))
            ->when($colour !== '', fn (Builder $query) => $this->whereFamilyMatches($query, fn (Builder $member) => $member->where('color', $colour)))
            ->when($sku !== '', fn (Builder $query) => $this->whereFamilyMatches($query, fn (Builder $member) => $member->where('code', '=', $sku)))
            ->when($this->is_selling, fn (Builder $query) => $query->where('is_selling', true))
            ->when($this->image_status === 'with_image', fn (Builder $query) => $query->whereHas('images'))
            ->when($this->image_status === 'without_image', fn (Builder $query) => $query->whereDoesntHave('images'))
            ->when($this->variant === 'main', fn (Builder $query) => $query->whereNull('products.parent_id'))
            ->when($this->variant === 'variants', fn (Builder $query) => $query->whereNotNull('products.parent_id'));

        foreach (self::EXACT_FILTERS as $column) {
            $query->when($this->{$column}, fn (Builder $query, $value) => $query->where($column, $value));
        }

        return $query
            ->orderBy(in_array($this->sortField, self::SORTABLE, true) ? $this->sortField : 'id', $this->sortDirection === 'asc' ? 'asc' : 'desc')
            ->orderByDesc('id');
    }

    /**
     * Every word must appear in one of the text columns ("shoe black" finds a
     * black running shoe); a number also matches an exact cost or price.
     * The columns are read through `search_text` (all of them joined), which
     * lives in a covering index, so the scan never touches the full rows.
     *
     * @param  array<int, string>  $terms
     */
    protected function matchSearchTerms(Builder $query, array $terms): void
    {
        foreach ($terms as $term) {
            $query->where(function (Builder $match) use ($term): void {
                $match->where('products.search_text', 'like', '%'.addcslashes($term, '\\%_').'%');
                if (is_numeric($term)) {
                    $match->orWhere('mrp', $term)->orWhere('cost', $term);
                }
            });
        }
    }

    /**
     * Grouped: keep heads whose family has a matching member (one subquery). Flat: match the row itself.
     * With an index, the match always runs as an id subquery pinned to that index, so a covering
     * index can serve it even when the optimizer would rather walk the full rows.
     */
    protected function whereFamilyMatches(Builder $query, callable $constraint, ?string $index = null): Builder
    {
        if (! $this->groupVariants && $index === null) {
            return $query->where($constraint);
        }

        $members = Product::query()
            ->when($index, fn (Builder $members) => $members->forceIndex($index))
            ->where($constraint);

        return $query->whereIn('products.id', $this->groupVariants ? $members->selectRaw('COALESCE(parent_id, id)') : $members->select('id'));
    }
}
