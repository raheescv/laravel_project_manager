<?php

namespace App\Http\Controllers;

use App\Actions\Product\Inventory\GetProductAction;
use App\Models\Inventory;
use App\Models\Product;
use Illuminate\Http\Request;
use Inertia\Inertia;

class InventoryController extends Controller
{
    public function index()
    {
        return view('inventory.index');
    }

    public function search()
    {
        return Inertia::render('Inventory/ProductSearch');
    }

    public function employeeTransfer()
    {
        return view('inventory.employee-transfer');
    }

    public function employeeHoldings()
    {
        return view('inventory.employee-holdings');
    }

    public function view($product_id)
    {
        $product = Product::find($product_id);

        return view('inventory.view', compact('product_id', 'product'));
    }

    public function get(Request $request)
    {
        $filters = $request->all();
        if (! $request->user()?->can('inventory transfer.create')) {
            unset($filters['cross_branch']);
        }
        $list = (new Inventory())->getDropDownList($filters);

        return response()->json($list);
    }

    public function getProduct(Request $request)
    {
        $action = new GetProductAction();
        $result = $action->execute($request->all());

        return response()->json($result);
    }
}
