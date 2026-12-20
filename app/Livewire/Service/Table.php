<?php

namespace App\Livewire\Service;

use App\Actions\Product\DeleteAction;
use App\Exports\ServiceExport;
use App\Jobs\Export\ExportServiceJob;
use App\Livewire\Concerns\HasColumnPreferences;
use App\Models\Product;
use App\Support\ProductColours;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

class Table extends Component
{
    use HasColumnPreferences;
    use WithPagination;

    public $search = '';

    public $department_id = '';

    public $main_category_id = '';

    public $sub_category_id = '';

    public $status = '';

    public $limit = 10;

    public $selected = [];

    public $selectAll = false;

    public $sortField = 'id';

    public $sortDirection = 'desc';

    /** One row per family (head + its variants) instead of one per variant. */
    public bool $groupVariants = true;

    /** @var array<int, int> family heads whose variants are expanded */
    public array $openFamilies = [];

    protected $paginationTheme = 'bootstrap';

    protected $listeners = [
        'Service-Refresh-Component' => '$refresh',
    ];

    public function mount(): void
    {
        $this->initializeColumnPreferences();
    }

    /** @return array<string, bool> */
    protected function defaultColumns(): array
    {
        return [
            'department' => true,
            'main_category' => true,
            'sub_category' => true,
            'code' => true,
            'name' => true,
            'variants' => true,
            'name_arabic' => true,
            'priority' => true,
            'mrp' => true,
            'time' => true,
        ];
    }

    protected function columnPreferenceKey(): string
    {
        return 'service.table.columns';
    }

    /** @return array<string, string> */
    protected function columnLabels(): array
    {
        return [
            'department' => 'Department',
            'main_category' => 'Main Category',
            'sub_category' => 'Sub Category',
            'code' => 'Code',
            'name' => 'Name',
            'variants' => 'Variants',
            'name_arabic' => 'Arabic Name',
            'priority' => 'Priority',
            'mrp' => 'Price',
            'time' => 'Duration',
        ];
    }

    /**
     * Deletes the selected items one by one. Variants go before their family
     * head; an item already used in sales, returns or purchases is skipped
     * (its own work rolled back) without blocking the rest.
     */
    public function delete(): void
    {
        abort_unless(auth()->user()?->can('service.delete'), 403);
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
        $this->dispatch('RefreshServiceTable');
    }

    public function updateSelling(bool $isSelling): void
    {
        $this->bulkUpdateFlag('is_selling', $isSelling, $isSelling ? 'selling' : 'not selling');
    }

    public function updateFavorite(bool $isFavorite): void
    {
        $this->bulkUpdateFlag('is_favorite', $isFavorite, $isFavorite ? 'favorite' : 'not favorite');
    }

    public function clearSelection(): void
    {
        $this->selected = [];
        $this->selectAll = false;
    }

    /** Sets one boolean column on every selected service inside a single transaction. */
    private function bulkUpdateFlag(string $column, bool $value, string $label): void
    {
        abort_unless(auth()->user()?->can('service.edit'), 403);
        if (! count($this->selected)) {
            $this->dispatch('error', ['message' => 'Please select any item to update.']);

            return;
        }
        try {
            DB::beginTransaction();
            $services = Product::service()->whereIn('id', $this->selected)->get();
            foreach ($services as $service) {
                $service->update([$column => $value]);
            }
            DB::commit();
            $this->dispatch('success', ['message' => 'Marked '.$services->count().' items as '.$label]);
            $this->clearSelection();
        } catch (\Exception $e) {
            DB::rollback();
            $this->dispatch('error', ['message' => $e->getMessage()]);
        }
    }

    public function updated($key, $value)
    {
        if (! in_array($key, ['selectAll', 'openFamilies']) && ! preg_match('/^(selected|columns|openFamilies)\..*/', $key)) {
            $this->resetPage();
            if ($this->selectAll) {
                $this->selected = $this->filteredSelection();
            }
        }
    }

    public function updatedSelectAll($value)
    {
        $this->selected = $value ? $this->filteredSelection() : [];
    }

    /** @return array<int, int> ids of the filtered services, capped at 2000 */
    private function filteredSelection(): array
    {
        return $this->filteredQuery()->latest()->limit(2000)->pluck('products.id')->all();
    }

    public function export()
    {
        abort_unless(auth()->user()?->can('service.export'), 403);
        $filter = [
            'type' => 'service',
            'department_id' => $this->department_id,
            'main_category_id' => $this->main_category_id,
            'sub_category_id' => $this->sub_category_id,
            'status' => $this->status,
        ];
        $count = Product::service()->count();
        if ($count > 2000) {
            ExportServiceJob::dispatch(Auth::user(), $filter);
            $this->dispatch('success', ['message' => 'You will get your file in your mailbox.']);
        } else {
            $exportFileName = 'Service_'.now()->timestamp.'.xlsx';

            return Excel::download(new ServiceExport($filter), $exportFileName);
        }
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
        $data = $this->filteredQuery()
            ->with(['department:id,name', 'mainCategory:id,name', 'subCategory:id,name'])
            ->withCount('variants')
            ->orderBy($this->sortField, $this->sortDirection)
            ->latest()
            ->paginate($this->limit);

        $this->loadOpenFamilies($data->getCollection());
        $rowVariants = $this->rowVariants($data->getCollection());

        return view('livewire.service.table', [
            'data' => $data,
            'rowVariants' => $rowVariants,
            'hasVariantData' => collect($rowVariants)->contains(fn (array $row) => $row['designs'] || $row['sizes'] || $row['colours']),
            'colourPalette' => ProductColours::palette(),
            'columnLabels' => $this->columnLabels(),
        ]);
    }

    /**
     * The services the list shows for the current search and filters, across every
     * page. Select All works from this same query, so it never reaches past the filter.
     */
    private function filteredQuery(): Builder
    {
        $search = trim((string) $this->search);

        return Product::query()
            ->service()
            ->when($this->groupVariants, fn (Builder $query) => $query->familyHeads())
            ->when($search !== '', fn (Builder $query) => $this->whereFamilyMatches($query, function (Builder $member) use ($search): void {
                $member->where('name', 'like', "%{$search}%")
                    ->orWhere('name_arabic', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('cost', 'like', "%{$search}%")
                    ->orWhere('barcode', 'like', "%{$search}%")
                    ->orWhere('mrp', 'like', "%{$search}%")
                    ->orWhere('size', 'like', "%{$search}%")
                    ->orWhere('color', 'like', "%{$search}%")
                    ->orWhere('variant_value', 'like', "%{$search}%");
            }))
            ->when($this->department_id ?? '', function ($query, $value) {
                return $query->where('department_id', $value);
            })
            ->when($this->main_category_id ?? '', function ($query, $value) {
                return $query->where('main_category_id', $value);
            })
            ->when($this->sub_category_id ?? '', function ($query, $value) {
                return $query->where('sub_category_id', $value);
            })
            ->when($this->status ?? '', function ($query, $value) {
                return $query->where('status', $value);
            });
    }

    /**
     * Grouped: keep heads whose family has a member matching the search. Flat: match the row itself.
     */
    private function whereFamilyMatches(Builder $query, callable $constraint): Builder
    {
        if (! $this->groupVariants) {
            return $query->where($constraint);
        }

        return $query->whereIn('products.id', Product::query()->service()->where($constraint)->selectRaw('COALESCE(parent_id, id)'));
    }

    /**
     * Design / size / colour values per listed row. Grouped, a family's values cover
     * its head and every variant (head first, then by variant id); flat, the row's own.
     *
     * @param  Collection<int, Product>  $rows
     * @return array<int, array{designs: array<int, string>, sizes: array<int, string>, colours: array<int, string>}>
     */
    private function rowVariants(Collection $rows): array
    {
        $familyIds = $this->groupVariants ? $rows->filter(fn (Product $row) => $row->variants_count > 0)->pluck('id')->all() : [];
        $members = $familyIds
            ? Product::query()->whereIn('parent_id', $familyIds)->orderBy('id')->get(['id', 'parent_id', 'size', 'color', 'variant_value'])->groupBy('parent_id')
            : collect();

        $values = [];
        foreach ($rows as $row) {
            $family = collect([$row])->merge($members->get($row->id, []));
            $distinct = fn (string $column, bool $caseInsensitive): array => $family
                ->map(fn (Product $member) => trim((string) $member->{$column}))
                ->filter(fn (string $value) => $value !== '')
                ->unique(fn (string $value) => $caseInsensitive ? mb_strtolower($value) : $value)
                ->values()
                ->all();
            $values[$row->id] = [
                'designs' => $distinct('variant_value', true),
                'sizes' => $distinct('size', false),
                'colours' => $distinct('color', true),
            ];
        }

        return $values;
    }

    /**
     * Variant rows only for the families the user has expanded on this page.
     *
     * @param  Collection<int, Product>  $rows
     */
    private function loadOpenFamilies(Collection $rows): void
    {
        if (! $this->groupVariants) {
            return;
        }
        $openIds = $rows->filter(fn (Product $row) => $row->variants_count > 0 && in_array($row->id, array_map('intval', $this->openFamilies), true))->pluck('id')->all();
        if (! $openIds) {
            return;
        }

        $variants = Product::query()
            ->whereIn('parent_id', $openIds)
            ->orderBy('id')
            ->get(['id', 'parent_id', 'name', 'code', 'size', 'color', 'variant_value', 'mrp', 'time'])
            ->groupBy('parent_id');

        foreach ($rows as $row) {
            if (in_array($row->id, $openIds, true)) {
                $row->setRelation('variants', $variants->get($row->id, new EloquentCollection())->values());
            }
        }
    }
}
