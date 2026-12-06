<?php

namespace App\Http\Controllers;

use App\Actions\KitchenProduction\CreateAction;
use App\Actions\KitchenProduction\UpdateAction;
use App\Http\Requests\KitchenProduction\SaveRequest;
use App\Models\Branch;
use App\Models\Inventory;
use App\Models\KitchenProduction;
use App\Models\Scopes\AssignedBranchScope;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class KitchenProductionController extends Controller
{
    use ApiResponseTrait;

    public function index(): View
    {
        return view('kitchen-production.index');
    }

    /**
     * The Vue entry page, for a new production or an existing draft/completed one.
     */
    public function page(?int $id = null): View|RedirectResponse
    {
        $model = null;
        $production = null;
        if ($id) {
            $model = KitchenProduction::with('items.product:id,name,code', 'items.inventory:id,barcode,quantity')->findOrFail($id);
            if ($model->isCancelled()) {
                return redirect()->route('kitchen-production::view', $model->id);
            }
            $production = [
                'id' => $model->id,
                'reference' => $model->reference,
                'date' => $model->date?->format('Y-m-d'),
                'title' => $model->title,
                'remarks' => $model->remarks,
                'status' => $model->status,
                'items' => $model->items->map(fn ($item): array => [
                    'id' => $item->id,
                    'inventory_id' => $item->inventory_id,
                    'product_id' => $item->product_id,
                    'name' => $item->product?->name,
                    'code' => $item->product?->code,
                    'barcode' => $item->inventory?->barcode,
                    'stock' => (float) $item->inventory?->quantity,
                    'cost' => (float) $item->unit_cost,
                    'quantity' => round((float) $item->quantity, 3),
                    'remarks' => $item->remarks,
                ])->values()->all(),
            ];
        }

        $branchId = $model?->branch_id ?? session('branch_id');
        $config = [
            'production' => $production,
            'today' => now()->toDateString(),
            'branch' => Branch::query()->whereKey($branchId)->value('name'),
            'currency' => (string) (base_currency()['code'] ?? ''),
            'decimals' => (int) currency_decimals(),
            'urls' => [
                'index' => route('kitchen-production::index'),
                'products' => route('kitchen-production::products', $production ? ['production_id' => $production['id']] : []),
                'save' => $production ? route('kitchen-production::update', $production['id']) : route('kitchen-production::store'),
                'view' => $production ? route('kitchen-production::view', $production['id']) : null,
            ],
        ];

        return view('kitchen-production.page', compact('id', 'config'));
    }

    /**
     * Branch stock records matching a name, code or barcode, exact barcode first.
     */
    public function products(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $branchId = $request->filled('production_id')
            ? KitchenProduction::query()->whereKey($request->integer('production_id'))->value('branch_id')
            : session('branch_id');

        $items = Inventory::query()
            ->withoutGlobalScope(AssignedBranchScope::class)
            ->join('products', 'products.id', '=', 'inventories.product_id')
            ->where('inventories.branch_id', $branchId)
            ->whereNull('inventories.employee_id')
            ->where('products.type', 'product')
            ->whereNull('products.deleted_at')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('products.name', 'like', "%{$search}%")
                        ->orWhere('products.code', 'like', "%{$search}%")
                        ->orWhere('inventories.barcode', $search);
                })->orderByRaw('inventories.barcode = ? desc', [$search]);
            })
            ->orderBy('products.name')
            ->limit(15)
            ->get([
                'inventories.id as inventory_id',
                'inventories.product_id',
                'inventories.barcode',
                'inventories.quantity',
                'inventories.cost',
                'products.name',
                'products.code',
            ])
            ->map(fn ($row): array => [
                'inventory_id' => $row->inventory_id,
                'product_id' => $row->product_id,
                'name' => $row->name,
                'code' => $row->code,
                'barcode' => $row->barcode,
                'stock' => (float) $row->quantity,
                'cost' => (float) $row->cost,
                'exact' => $search !== '' && $row->barcode === $search,
            ]);

        return $this->sendSuccess($items, 'Products');
    }

    public function store(SaveRequest $request): JsonResponse
    {
        return $this->save($request->validated(), null);
    }

    public function update(SaveRequest $request, int $id): JsonResponse
    {
        return $this->save($request->validated(), $id);
    }

    public function view(int $id): View
    {
        return view('kitchen-production.view', compact('id'));
    }

    public function print(int $id): View
    {
        $model = KitchenProduction::with('items.product:id,name,code', 'items.inventory:id,barcode,batch', 'branch:id,name', 'createdBy:id,name', 'completedBy:id,name')->findOrFail($id);

        return view('kitchen-production.print', compact('model'));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function save(array $data, ?int $id): JsonResponse
    {
        try {
            DB::beginTransaction();
            $response = $id
                ? (new UpdateAction())->execute($data, $id, Auth::id())
                : (new CreateAction())->execute($data, Auth::id());
            if (! $response['success']) {
                throw new Exception($response['message'], 1);
            }
            DB::commit();

            $model = $response['data'];
            session()->flash('success', $response['message']);

            return $this->sendSuccess([
                'id' => $model->id,
                'reference' => $model->reference,
                'status' => $model->status,
                'redirect' => $model->isCompleted()
                    ? route('kitchen-production::view', $model->id)
                    : route('kitchen-production::index'),
            ], $response['message']);
        } catch (\Throwable $th) {
            DB::rollBack();

            return $this->sendError($th->getMessage(), [], 422);
        }
    }
}
