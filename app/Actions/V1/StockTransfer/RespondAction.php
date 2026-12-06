<?php

namespace App\Actions\V1\StockTransfer;

use App\Actions\InventoryTransfer\ApproveAction;
use App\Actions\InventoryTransfer\CancelRequestAction;
use App\Actions\InventoryTransfer\ConfirmReceiptAction;
use App\Actions\InventoryTransfer\RejectAction;
use App\Http\Requests\V1\StockTransfer\RespondRequest;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Approve, confirm receipt, reject or cancel from the app — each delegated to
 * the web action with the app's working branch as the acting branch, inside
 * one transaction so a failure moves no stock.
 */
class RespondAction
{
    public const APPROVE = 'approve';

    public const CONFIRM_RECEIPT = 'confirm_receipt';

    public const REJECT = 'reject';

    public const CANCEL = 'cancel';

    public function execute(string $action, int $id, RespondRequest $request): string
    {
        $user = $request->user();
        $branchId = $user->operatingBranchId($request->input('branch_id'));
        if (! $branchId) {
            throw new RuntimeException('Your account is not assigned to a branch.');
        }
        $quantities = (array) ($request->validated('quantities') ?? []);
        $note = trim((string) $request->validated('note'));

        return DB::transaction(function () use ($action, $id, $user, $branchId, $quantities, $note): string {
            $response = match ($action) {
                self::APPROVE => (new ApproveAction())->execute($id, $quantities, $user->id, $branchId, $note),
                self::CONFIRM_RECEIPT => (new ConfirmReceiptAction())->execute($id, $quantities, $user->id, $branchId, $note),
                self::REJECT => (new RejectAction())->execute($id, $user->id, $branchId, $note),
                self::CANCEL => (new CancelRequestAction())->execute($id, $user->id, $branchId),
                default => ['success' => false, 'message' => 'Unknown action.'],
            };
            if (! $response['success']) {
                throw new RuntimeException($response['message']);
            }

            return $response['message'];
        });
    }
}
