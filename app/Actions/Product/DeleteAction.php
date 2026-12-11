<?php

namespace App\Actions\Product;

use App\Models\Product;
use App\Models\PurchaseItem;
use App\Models\SaleItem;
use App\Models\SaleReturnItem;
use Exception;

class DeleteAction
{
    /**
     * Deletes a product only when no sale, sale return or purchase line uses it.
     * Usage is checked before the delete, so a refusal never touches the row.
     *
     * @return array{success: bool, message: string, data?: Product}
     */
    public function execute(int|string $id): array
    {
        try {
            $model = Product::find($id);
            if (! $model) {
                throw new Exception("Product not found with the specified ID: $id.", 1);
            }
            $variantCount = $model->variants()->count();
            if ($variantCount) {
                throw new Exception("{$model->name} has {$variantCount} variant(s). Delete the variants first.", 1);
            }
            $saleItemCount = SaleItem::where('product_id', $id)->count();
            if ($saleItemCount) {
                throw new Exception("{$model->name} is already used in sales.", 1);
            }

            $saleReturnItemCount = SaleReturnItem::where('product_id', $id)->count();
            if ($saleReturnItemCount) {
                throw new Exception("{$model->name} is already used in sales return.", 1);
            }

            $purchaseItemCount = PurchaseItem::where('product_id', $id)->count();
            if ($purchaseItemCount) {
                throw new Exception("{$model->name} is already used in purchases.", 1);
            }

            if (! $model->delete()) {
                throw new Exception('Oops! Something went wrong while deleting the Product. Please try again.', 1);
            }

            $model->inventories()->delete();

            $return['success'] = true;
            $return['message'] = 'Successfully Deleted Product';
            $return['data'] = $model;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
