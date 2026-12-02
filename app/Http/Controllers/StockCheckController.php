<?php

namespace App\Http\Controllers;

use App\Actions\Product\Inventory\StockCheck\CreateStockCheckAction;
use App\Actions\Product\Inventory\StockCheck\DeleteStockCheckAction;
use App\Actions\Product\Inventory\StockCheck\Item\GetStockCheckItemsAction;
use App\Actions\Product\Inventory\StockCheck\Item\RefreshStockCheckItemAction;
use App\Actions\Product\Inventory\StockCheck\Item\ScanBarcodeAction;
use App\Actions\Product\Inventory\StockCheck\Item\UpdateStockCheckAction;
use App\Actions\Product\Inventory\StockCheck\Item\UpdateStockCheckItemProductAction;
use App\Actions\Product\Inventory\StockCheck\UpdateStockCheckMetadataAction;
use App\Actions\Product\Inventory\StockCheck\UpdateStockCheckStatusAction;
use App\Exports\StockCheckItemExport;
use App\Http\Requests\Inventory\StockCheck\CreateStockCheckRequest;
use App\Http\Requests\Inventory\StockCheck\UpdateStockCheckItemProductRequest;
use App\Http\Requests\Inventory\StockCheck\UpdateStockCheckRequest;
use App\Http\Requests\Inventory\StockCheck\UpdateStockCheckStatusRequest;
use App\Jobs\StockCheck\ImportStockCheckItemJob;
use App\Models\StockCheck;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;

class StockCheckController extends Controller
{
    use ApiResponseTrait;

    public function index()
    {
        return view('inventory.stock-check', ['branch_id' => session('branch_id')]);
    }

    public function get(Request $request)
    {
        try {
            $query = StockCheck::with(['branch:id,name', 'createdBy:id,name'])->orderBy('created_at', 'desc');
            $search = trim($request->search);
            if ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('title', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            }

            $stockChecks = $query->get();

            return $this->sendSuccess($stockChecks, 'Stock checks retrieved successfully');
        } catch (Exception $e) {
            return $this->sendError($e->getMessage(), []);
        }
    }

    public function store(CreateStockCheckRequest $request, CreateStockCheckAction $action)
    {
        $userId = Auth::id();
        try {
            $response = $action->execute($request->validated(), $userId);
            if (! $response['success']) {
                throw new Exception($response['message']);
            }

            return $this->sendSuccess($response['data'], $response['message']);
        } catch (Exception $e) {
            return $this->sendError($e->getMessage(), $response['data'] ?? []);
        }
    }

    public function show($id)
    {
        $stockCheck = StockCheck::with(['branch', 'createdBy'])->findOrFail($id);

        return view('inventory.stock-check-show', compact('stockCheck'));
    }

    /**
     * JSON for the show page lives on its own URL: sharing the page URL let the
     * browser cache the JSON and replay it on back/restore instead of the page.
     */
    public function detail($id)
    {
        $stockCheck = StockCheck::with(['branch', 'createdBy'])->findOrFail($id);

        return $this->sendSuccess($stockCheck, 'Stock check retrieved successfully');
    }

    public function update($id, UpdateStockCheckRequest $request, UpdateStockCheckAction $action)
    {
        try {
            $userId = Auth::id();
            $response = $action->execute($id, $request->items, $userId);
            if (! $response['success']) {
                throw new Exception($response['message']);
            }

            return $this->sendSuccess($response['data'], $response['message']);
        } catch (Exception $e) {
            return $this->sendError($e->getMessage(), $response['data'] ?? []);
        }
    }

    public function delete(DeleteStockCheckAction $action, $id)
    {
        try {
            $response = $action->execute($id);
            if (! $response['success']) {
                throw new Exception($response['message']);
            }

            return $this->sendSuccess($response['data'], $response['message']);
        } catch (Exception $e) {
            return $this->sendError($e->getMessage(), $response['data'] ?? []);
        }
    }

    public function scanBarcode($id, Request $request, ScanBarcodeAction $action)
    {
        $request->validate([
            'barcode' => 'required|string',
        ]);

        try {
            $response = $action->execute($id, $request->barcode);
            if (! $response['success']) {
                throw new Exception($response['message'] ?? 'Barcode scan failed');
            }

            return $this->sendSuccess($response['data'], 'Barcode scanned successfully');
        } catch (Exception $e) {
            return $this->sendError($e->getMessage(), []);
        }
    }

    public function updateMetadata($id, CreateStockCheckRequest $request, UpdateStockCheckMetadataAction $action)
    {
        $userId = Auth::id();
        try {
            $response = $action->execute($id, $request->validated(), $userId);
            if (! $response['success']) {
                throw new Exception($response['message']);
            }

            return $this->sendSuccess($response['data'], $response['message']);
        } catch (Exception $e) {
            return $this->sendError($e->getMessage(), $response['data'] ?? []);
        }
    }

    public function updateStatus($id, UpdateStockCheckStatusRequest $request, UpdateStockCheckStatusAction $action)
    {
        try {
            $response = $action->execute($id, $request->validated()['status'], Auth::id());
            if (! $response['success']) {
                throw new Exception($response['message']);
            }

            return $this->sendSuccess($response['data'], $response['message']);
        } catch (Exception $e) {
            return $this->sendError($e->getMessage(), []);
        }
    }

    public function updateItemProduct(int $id, int $itemId, UpdateStockCheckItemProductRequest $request, UpdateStockCheckItemProductAction $action)
    {
        try {
            $response = $action->execute($id, $itemId, $request->validated(), Auth::id());
            if (! $response['success']) {
                throw new Exception($response['message']);
            }

            $data = $request->user()->can('inventory.stock check price edit')
                ? $response['data']
                : Arr::except($response['data'], ['cost', 'mrp']);

            return $this->sendSuccess($data, $response['message']);
        } catch (Exception $e) {
            return $this->sendError($e->getMessage(), []);
        }
    }

    public function refreshItem(int $id, int $itemId, RefreshStockCheckItemAction $action)
    {
        try {
            $response = $action->execute($id, $itemId);
            if (! $response['success']) {
                throw new Exception($response['message']);
            }

            return $this->sendSuccess($response['data'], $response['message']);
        } catch (Exception $e) {
            return $this->sendError($e->getMessage(), []);
        }
    }

    public function getItems($id, Request $request, GetStockCheckItemsAction $action)
    {
        try {
            $response = $action->execute($id, $request);
            if (! $response['success']) {
                throw new Exception($response['message']);
            }

            return $this->sendSuccess($response['data'], $response['message']);
        } catch (Exception $e) {
            return $this->sendError($e->getMessage(), []);
        }
    }

    public function export($id)
    {
        $stockCheck = StockCheck::findOrFail($id);
        $fileName = 'stock-check-'.$stockCheck->id.'-'.now()->format('Y-m-d').'.xlsx';

        return Excel::download(new StockCheckItemExport($stockCheck->id), $fileName);
    }

    public function import($id, Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:xlsx,csv|max:10240',
        ]);

        try {
            $stockCheck = StockCheck::findOrFail($id);

            $filePath = $request->file('file')->store('imports/stock-check', 'public');

            ImportStockCheckItemJob::dispatch(
                Auth::id(),
                $filePath,
                $stockCheck->id,
                session('tenant_id'),
            );

            return $this->sendSuccess(
                [],
                'Import started. You will be notified when it completes.'
            );
        } catch (Exception $e) {
            return $this->sendError('Import failed: '.$e->getMessage(), []);
        }
    }
}
