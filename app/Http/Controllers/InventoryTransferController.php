<?php

namespace App\Http\Controllers;

use App\Models\InventoryTransfer;
use App\Traits\UsesBrowsershot;

class InventoryTransferController extends Controller
{
    use UsesBrowsershot;

    public function index()
    {
        return view('inventory-transfer.index');
    }

    public function page($id = null)
    {
        $type = InventoryTransfer::TYPE_SEND;

        return view('inventory-transfer.page', compact('id', 'type'));
    }

    /**
     * Ask another branch for stock: the current branch is the receiver and the
     * other branch approves what it will deliver.
     */
    public function requestPage()
    {
        $id = null;
        $type = InventoryTransfer::TYPE_REQUEST;

        return view('inventory-transfer.page', compact('id', 'type'));
    }

    public function view($id)
    {
        return view('inventory-transfer.view', compact('id'));
    }

    public function print($id)
    {
        $model = InventoryTransfer::with('items.inventory', 'fromBranch', 'toBranch')->findOrFail($id);
        $html = view('inventory-transfer.print', compact('model', 'id'));
        if (! $model->signature) {
            return $html;
        }
        $html = $html->render();
        $pdf = $this->makeBrowsershot($html)->transparentBackground()->pdf();

        return response($pdf)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="inventory-transfer-'.time().'.pdf"');

    }
}
