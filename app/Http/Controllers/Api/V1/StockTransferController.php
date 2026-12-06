<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\StockTransfer\CreateAction;
use App\Actions\V1\StockTransfer\GetAction;
use App\Actions\V1\StockTransfer\InventoryAction;
use App\Actions\V1\StockTransfer\ListAction;
use App\Actions\V1\StockTransfer\MetaAction;
use App\Actions\V1\StockTransfer\RespondAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\StockTransfer\RespondRequest;
use App\Http\Requests\V1\StockTransfer\StoreRequest;
use App\Traits\ApiResponseTrait;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

#[Group('Mobile - Stock Transfer')]
class StockTransferController extends Controller
{
    use ApiResponseTrait;

    /**
     * Transfer setup.
     *
     * The configured method (`direct` / `approval`), the working branch, the
     * other branches, and how many transfers are waiting on this branch.
     */
    public function meta(Request $request, MetaAction $action): JsonResponse
    {
        try {
            return $this->sendSuccess($action->execute($request->user(), $request->input('branch_id')), 'Transfer setup retrieved successfully');
        } catch (RuntimeException $e) {
            return $this->sendError($e->getMessage(), [], 422);
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to load transfer setup: '.$e->getMessage());
        }
    }

    /**
     * List transfers.
     *
     * Transfers this branch sends or receives, newest first. `scope=waiting`
     * keeps only those waiting on this branch to approve or confirm receipt.
     * Filters: `status`, `type` (send|request), `search`.
     */
    public function index(Request $request, ListAction $action): JsonResponse
    {
        try {
            return $this->sendSuccess($action->execute($request), 'Transfers retrieved successfully');
        } catch (RuntimeException $e) {
            return $this->sendError($e->getMessage(), [], 422);
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to retrieve transfers: '.$e->getMessage());
        }
    }

    /**
     * Transfer stock rows.
     *
     * Branch stock of `source_branch_id` (the branch the goods leave) to add to a
     * transfer. `barcode` finds one exact row; `search` matches name, code,
     * barcode or batch.
     */
    public function inventory(Request $request, InventoryAction $action): JsonResponse
    {
        try {
            return $this->sendSuccess($action->execute($request), 'Stock retrieved successfully');
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to retrieve stock: '.$e->getMessage());
        }
    }

    /**
     * Create transfer or stock request.
     *
     * `type=send` sends stock from this branch to `other_branch_id`;
     * `type=request` asks `other_branch_id` for stock. The server decides the
     * status from Settings: a request (and any transfer under Request & Approval)
     * waits for the other branch; a direct transfer completes at once.
     */
    public function store(StoreRequest $request, CreateAction $createAction, GetAction $getAction): JsonResponse
    {
        try {
            $transfer = $createAction->execute($request);
            $message = $transfer->status === 'completed' ? 'Stock transferred' : 'Request sent for approval';

            return $this->sendSuccess($getAction->execute((int) $transfer->id, $request->user(), $request->input('branch_id')), $message, 201);
        } catch (RuntimeException $e) {
            return $this->sendError($e->getMessage(), [], 422);
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to save transfer: '.$e->getMessage());
        }
    }

    /**
     * View transfer.
     *
     * Lines with requested / approved / final quantities and the source stock,
     * the actions allowed from this branch, and who it is waiting on.
     */
    public function show(int $id, Request $request, GetAction $action): JsonResponse
    {
        try {
            return $this->sendSuccess($action->execute($id, $request->user(), $request->input('branch_id')), 'Transfer retrieved successfully');
        } catch (ModelNotFoundException) {
            return $this->sendNotFoundError('Transfer not found.');
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to retrieve transfer: '.$e->getMessage());
        }
    }

    /**
     * Approve.
     *
     * The approving branch sets each line's quantity (`quantities` keyed by item
     * id, a missing line keeps its full quantity). A transfer completes and stock
     * moves; a stock request goes to the requesting branch to confirm receipt.
     */
    public function approve(int $id, RespondRequest $request, RespondAction $respondAction, GetAction $getAction): JsonResponse
    {
        return $this->respond(RespondAction::APPROVE, $id, $request, $respondAction, $getAction);
    }

    /**
     * Confirm receipt.
     *
     * The requesting branch enters what actually arrived (at most the approved
     * quantity per line). Stock moves now.
     */
    public function confirmReceipt(int $id, RespondRequest $request, RespondAction $respondAction, GetAction $getAction): JsonResponse
    {
        return $this->respond(RespondAction::CONFIRM_RECEIPT, $id, $request, $respondAction, $getAction);
    }

    /**
     * Reject.
     *
     * Turn down a request (approving branch) or a dispatched delivery (requesting
     * branch). No stock moves. Optional `note`.
     */
    public function reject(int $id, RespondRequest $request, RespondAction $respondAction, GetAction $getAction): JsonResponse
    {
        return $this->respond(RespondAction::REJECT, $id, $request, $respondAction, $getAction);
    }

    /**
     * Cancel request.
     *
     * The branch that raised a request withdraws it before it is answered.
     */
    public function cancel(int $id, RespondRequest $request, RespondAction $respondAction, GetAction $getAction): JsonResponse
    {
        return $this->respond(RespondAction::CANCEL, $id, $request, $respondAction, $getAction);
    }

    private function respond(string $action, int $id, RespondRequest $request, RespondAction $respondAction, GetAction $getAction): JsonResponse
    {
        try {
            $message = $respondAction->execute($action, $id, $request);

            return $this->sendSuccess($getAction->execute($id, $request->user(), $request->input('branch_id')), $message);
        } catch (ModelNotFoundException) {
            return $this->sendNotFoundError('Transfer not found.');
        } catch (RuntimeException $e) {
            return $this->sendError($e->getMessage(), [], 422);
        } catch (\Exception $e) {
            return $this->sendServerError('Failed to update transfer: '.$e->getMessage());
        }
    }
}
