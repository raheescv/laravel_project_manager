<?php

namespace App\Http\Controllers;

use App\Actions\Sale\Pos\GetProductsAction;
use App\Models\Account;
use App\Models\Category;
use App\Models\Configuration;
use App\Models\Country;
use App\Models\CustomerType;
use App\Models\Sale;
use App\Models\SaleDaySession;
use App\Models\TailoringPayment;
use App\Models\User;
use App\Support\ProductColours;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SaleController extends Controller
{
    public function index()
    {
        return view('sale.index');
    }

    public function page($id = null)
    {
        if (tenant_cache('sale_type') == 'pos') {
            return redirect()->route('sale::pos', $id);
        }

        return view('sale.page', compact('id'));
    }

    /**
     * The till's category rail: every category with something on this branch's
     * grid (of any product type, so switching type never hides one), each badge
     * counting the cards it shows under the opening product type.
     *
     * @return list<array<string, mixed>>
     */
    private function posCategories(string $productType): array
    {
        $getProducts = new GetProductsAction();
        $branchId = session('branch_id');
        $listedCategoryIds = array_keys($getProducts->categoryCounts([], $branchId));
        $cardCounts = $getProducts->categoryCounts(['type' => $productType], $branchId);

        return Category::query()
            ->where('sale_visibility_flag', true)
            ->whereIn('id', $listedCategoryIds)
            ->get()
            ->map(fn (Category $category): array => [...$category->toArray(), 'products_count' => $cardCounts[$category->id] ?? 0])
            ->all();
    }

    /**
     * @param  int|string|null  $id
     */
    public function posPage($id = null)
    {
        $showColleague = Configuration::where('key', 'show_colleague')->value('value') ?? 'yes';
        $branchWiseEmployeeList = Configuration::where('key', 'branch_wise_employee_list')->value('value') ?? 'no';
        $saleItemRowMode = Configuration::where('key', 'sale_item_row_mode')->value('value') ?? 'merge';
        $defaultProductType = Configuration::where('key', 'default_product_type')->value('value') ?? 'service';
        $categories = $this->posCategories($defaultProductType);

        $employees = User::employee()->where('is_active', true);
        if ($showColleague == 'no' && Auth::user()->type == 'employee') {
            $employees = $employees->where('id', Auth::id());
        }
        if ($branchWiseEmployeeList === 'yes' && session('branch_id')) {
            $employees = $employees->whereHas('branches', function ($query): void {
                $query->where('user_has_branches.branch_id', session('branch_id'));
            });
        }
        $employees = $employees->pluck('name', 'id')->toArray();

        $useDefaultCustomer = (Configuration::where('key', 'default_customer_enabled')->value('value') ?: 'yes') === 'yes';
        $generalCustomer = Account::where('slug', 'general_customer')->first(['id', 'name', 'mobile']);
        $defaultCustomer = $generalCustomer ? [
            'id' => $generalCustomer->id,
            'name' => $generalCustomer->name,
            'mobile' => $generalCustomer->mobile ?? '',
        ] : null;
        $useDefaultCustomer = $useDefaultCustomer && $defaultCustomer !== null;
        $customers = [];
        if ($useDefaultCustomer) {
            $customers[$defaultCustomer['id']] = $defaultCustomer;
        }
        $priceTypes = priceTypes();
        $customerTypes = CustomerType::pluck('name', 'id')->toArray();
        $countries = Country::pluck('name', 'name')->toArray();

        // Get payment methods from configuration
        $paymentMethodIds = json_decode(Configuration::where('key', 'payment_methods')->value('value'), true);
        $accountSlugIds = Account::slugIdMap();
        $cashPaymentMethodId = $accountSlugIds['cash'] ?? null;
        $posPaymentButtons = posPaymentButtons();
        $defaultPaymentMethodId = $posPaymentButtons[0]['id'] ?? $cashPaymentMethodId;
        $paymentMethods = [];
        if ($paymentMethodIds) {
            $paymentMethods = Account::whereIn('id', $paymentMethodIds)
                ->get(['name', 'id'])
                ->toArray();
        }

        // Get default quantity from configuration
        $defaultQuantity = (float) (Configuration::where('key', 'default_quantity')->value('value') ?? '0.001');

        $defaultEmployeeId = null;
        if (User::employee()->count() == 1) {
            $defaultEmployeeId = User::employee()->first(['id'])->id;
        }
        // Default sale data
        $saleData = [
            'id' => null,
            'employee_id' => $defaultEmployeeId,
            'sale_type' => 'normal',
            'account_id' => $useDefaultCustomer ? $defaultCustomer['id'] : null,
            'account_name' => $useDefaultCustomer ? $defaultCustomer['name'] : null,
            'customer_mobile' => '',
            'other_discount' => 0,
            'round_off' => 0,
            'tip' => 0,
            'total' => 0,
            'grand_total' => 0,
            'items' => [],
            'comboOffers' => [],
            'payment_method' => $defaultPaymentMethodId,
            'custom_payment_data' => null,
            'status' => null,
            'notes' => '',
        ];
        if (Auth::user()->type == 'employee') {
            $saleData['employee_id'] = Auth::id();
        }
        // If ID is provided, load the sale data
        if ($id) {
            try {
                $sale = Sale::with([
                    'account:id,name,mobile',
                    'branch:id,name',
                    'items' => function ($query): void {
                        $query->with(['product:id,name,mrp,size,barcode,unit_id', 'product.unit:id,name', 'product.units.subUnit:id,name', 'employee:id,name', 'assistant:id,name', 'unit:id,name', 'options']);
                    },
                    'comboOffers.comboOffer:id,name',
                    'createdUser:id,name',
                    'updatedUser:id,name',
                    'cancelledUser:id,name',
                    'payments.paymentMethod:id,name',
                    'saleDaySession:id,opened_at,status',
                ])->findOrFail($id);

                // Add the sale's customer to the customers array if it exists
                if ($sale->account && $sale->account_id !== ($defaultCustomer['id'] ?? null)) {
                    $customers[$sale->account_id] = [
                        'id' => $sale->account->id,
                        'name' => $sale->account->name,
                        'mobile' => $sale->account->mobile ?? ($sale->customer_mobile ?? ''),
                    ];
                } elseif ($sale->account_id && $sale->account_id !== ($defaultCustomer['id'] ?? null) && $sale->customer_name) {
                    // Handle case where account relation doesn't exist but we have customer data
                    $customers[$sale->account_id] = [
                        'id' => $sale->account_id,
                        'name' => $sale->customer_name,
                        'mobile' => $sale->customer_mobile ?? '',
                    ];
                }

                // Transform the sale data to match POS form structure
                $saleData = [
                    'id' => $sale->id,
                    'invoice_no' => $sale->invoice_no,
                    'reference_no' => $sale->reference_no,
                    'sale_type' => $sale->sale_type,
                    'employee_id' => $sale->created_by,
                    'account_id' => $sale->account_id,
                    'account_name' => $sale->account ? $sale->account->name : $sale->customer_name,
                    'customer_mobile' => $sale->customer_mobile,
                    'date' => $sale->date,
                    'due_date' => $sale->due_date,
                    'gross_amount' => $sale->gross_amount,
                    'item_discount' => $sale->item_discount,
                    'tax_amount' => $sale->tax_amount,
                    'other_discount' => $sale->other_discount,
                    'freight' => $sale->freight,
                    'round_off' => $sale->round_off,
                    'tip' => (float) $sale->tip,
                    'total' => $sale->total,
                    'grand_total' => $sale->grand_total,
                    'status' => $sale->status,
                    'notes' => $sale->notes ?? '',
                    'items' => [],
                    'comboOffers' => [],
                    'payment_method' => 'credit', // Default, will be overridden if needed
                    'custom_payment_data' => null,
                ];

                // Transform sale items to match POS item structure (as object with keys)
                $cartItems = [];
                foreach ($sale->items as $item) {
                    $key = $this->buildSaleItemKey($item->employee_id, $item->inventory_id, $item->id);
                    $cartItems[$key] = [
                        'key' => $key,
                        'id' => $item->id,
                        'product_id' => $item->product_id,
                        'inventory_id' => $item->inventory_id,
                        'name' => $item->product->name,
                        'barcode' => $item->product->barcode,
                        'size' => $item->product->size,
                        'color' => ProductColours::displayName($item->product->color) ?: null,
                        'color_hex' => filled($item->product->color) ? ProductColours::hexFor($item->product->color) : null,
                        'category' => $item->product->category->name ?? 'N/A',
                        'unit_price' => (float) $item->unit_price,
                        'quantity' => $item->quantity,
                        'discount' => (float) ($item->discount ?? 0),
                        'tax' => (float) ($item->tax ?? 0),
                        'gross_amount' => (float) $item->gross_amount,
                        'net_amount' => (float) $item->net_amount,
                        'tax_amount' => (float) $item->tax_amount,
                        'total' => (float) $item->total,
                        'stock_available' => $item->inventory->quantity ?? 0,
                        'employee_id' => $item->employee_id,
                        'employee_name' => $item->employee->name ?? 'Unknown Employee',
                        'assistant_id' => $item->assistant_id,
                        'assistant_name' => $item->assistant->name ?? 'Unknown Assistant',
                        'unit_id' => $item->unit_id ?? $item->product->unit_id,
                        'unit_name' => $item->unit->name ?? ($item->product->unit->name ?? ''),
                        'units' => $item->product->getResolvedUnits(),
                        'combo_offer_price' => 0,
                        'combo_offer_id' => null,
                        // Shown under the line only: a saved line keeps its picks unless the cashier re-picks it.
                        'option_lines' => $item->options->map->toLine()->values()->all(),
                    ];
                }
                $saleData['items'] = $cartItems;

                // Handle payment method
                $isButtonMethod = in_array($sale->payments->first()?->payment_method_id, array_column($posPaymentButtons, 'id'));
                if ($sale->payments->count() === 1 && $sale->balance == 0 && $isButtonMethod) {
                    $payment = $sale->payments->first();
                    $saleData['payment_method'] = $payment->payment_method_id;
                } elseif ($sale->payments->count() >= 1 || $sale->balance != 0) {
                    $saleData['payment_method'] = 'custom';
                    $saleData['custom_payment_data'] = [
                        'payments' => $sale->payments
                            ->map(function ($payment) {
                                return [
                                    'id' => $payment->id,
                                    'amount' => (float) $payment->amount,
                                    'payment_method_id' => $payment->payment_method_id,
                                    'name' => $payment->paymentMethod->name ?? 'Unknown',
                                ];
                            })
                            ->toArray(),
                        'totalPaid' => (float) $sale->payments->sum('amount'),
                        'balanceDue' => (float) ($sale->grand_total + $sale->tip - $sale->payments->sum('amount')),
                    ];
                }

                // Handle combo offers and update cart items with combo pricing
                if ($sale->comboOffers->count() > 0) {
                    $comboOffers = [];
                    foreach ($sale->comboOffers as $saleComboOffer) {
                        $comboOfferItems = [];
                        foreach ($saleComboOffer->items as $item) {
                            $key = $this->buildSaleItemKey($item->employee_id, $item->inventory_id, $item->id);
                            $comboOfferPrice = round((float) $item->unit_price - (float) $item->discount, 2);
                            $discount = round((float) $item->unit_price - $comboOfferPrice, 2);

                            $comboOfferItems[] = [
                                'key' => $key,
                                'employee_id' => $item->employee_id,
                                'employee_name' => $item->employee->name ?? 'Unknown Employee',
                                'inventory_id' => $item->inventory_id,
                                'product_id' => $item->product_id,
                                'name' => $item->product->name ?? 'Unknown Product',
                                'unit_price' => (float) $item->unit_price,
                                'quantity' => (int) $item->quantity,
                                'discount' => $discount,
                                'tax' => (float) ($item->tax_percentage ?? 0),
                                'gross_amount' => (float) $item->gross_amount,
                                'net_amount' => (float) $item->net_amount,
                                'tax_amount' => (float) $item->tax_amount,
                                'total' => (float) $item->total,
                                'combo_offer_price' => $comboOfferPrice,
                                'combo_offer_id' => $saleComboOffer->combo_offer_id,
                            ];

                            // Update the corresponding cart item with combo offer pricing
                            if (isset($cartItems[$key])) {
                                $cartItems[$key]['combo_offer_price'] = $comboOfferPrice;
                                $cartItems[$key]['discount'] = $discount;
                                $cartItems[$key]['combo_offer_id'] = $saleComboOffer->combo_offer_id;
                            }
                        }

                        $comboOffers[] = [
                            'id' => $saleComboOffer->id,
                            'combo_offer_id' => $saleComboOffer->combo_offer_id,
                            'combo_offer_name' => $saleComboOffer->comboOffer->name,
                            'amount' => (float) $saleComboOffer->amount,
                            'items' => $comboOfferItems,
                        ];
                    }
                    $saleData['comboOffers'] = $comboOffers;
                    $saleData['items'] = $cartItems; // Update with combo pricing
                } else {
                    $saleData['comboOffers'] = [];
                }
            } catch (\Exception $e) {
                // If sale not found or error, use default data but show the ID for error handling
                $saleData['id'] = $id;
                $saleData['load_error'] = 'Sale not found or could not be loaded';
            }
        }

        // The sale day this ticket books into. A sale takes its date from the
        // branch's open session, not from today (see Sale::booted()), so the POS
        // shows that date rather than leaving the cashier to assume it is today —
        // a day left open overnight files this morning's sales under yesterday.
        // An existing ticket keeps its own session; a new one uses the open one,
        // which the sale::pos route guarantees exists (RequireOpenDaySession).
        //
        // Without day sessions (posSkipsDaySession()) a new ticket has no session:
        // the cashier picks its date instead, starting from today or from the
        // date a backdated batch is being rung up under (?date=).
        $skipsDaySession = posSkipsDaySession();
        $session = ($sale ?? null)?->saleDaySession ?: ($skipsDaySession ? null : SaleDaySession::getOpenSessionForBranch(session('branch_id')));
        $today = today()->toDateString();
        $dateEditable = $skipsDaySession && ! $session;
        if ($dateEditable && empty($saleData['id'])) {
            $requestedDate = request()->query('date');
            $isValidDate = validator(['date' => $requestedDate], ['date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']])->passes();
            $saleData['date'] = $isValidDate ? $requestedDate : $today;
        }

        $data = [
            'categories' => $categories,
            'employees' => $employees,
            'customers' => $customers,
            'priceTypes' => $priceTypes,
            'customerTypes' => $customerTypes,
            'countries' => $countries,
            'paymentMethods' => $paymentMethods,
            'saleData' => $saleData,
            'daySession' => $session ? [
                'id' => $session->id,
                'date' => $session->opened_at->format('Y-m-d'),
                'label' => $session->opened_at->format('D, d M Y'),
                'opened_at' => $session->opened_at->format('h:i A'),
                'is_today' => $session->opened_at->isToday(),
            ] : null,
            // POS Without Day Session: the header shows a date picker (capped at
            // today) instead of the session chip.
            'dateEditable' => $dateEditable,
            'today' => $today,
            'defaultProductType' => $defaultProductType,
            'defaultCustomerEnabled' => $useDefaultCustomer,
            'defaultCustomer' => $defaultCustomer,
            // Settings → System Configurations → POS Payment Buttons: the quick
            // buttons ahead of Credit and Custom, the first one preselected.
            'posPaymentButtons' => $posPaymentButtons,
            'defaultPaymentMethodId' => $defaultPaymentMethodId,
            'defaultQuantity' => $defaultQuantity,
            'roundOffEnabled' => saleRoundOffEnabled(),
            'tipEnabled' => (Configuration::where('key', 'enable_tip')->value('value') ?? 'yes') === 'yes',
            'saleItemRowMode' => $saleItemRowMode,
            'canEditItemPrice' => Auth::user()->can('sale.item price edit'),
            'canFeedback' => Auth::user()->can('sale.feedback'),
            // Premium colour preset for the POS screen and its modals. 'theme'
            // follows the app theme colour; the rest are fixed palettes.
            'colorPreset' => Configuration::where('key', 'pos_color_preset')->value('value') ?: 'theme',
            // Product cards per catalogue row (`pos_grid_columns`); 'auto' fits
            // as many as the screen allows.
            'gridColumns' => Configuration::where('key', 'pos_grid_columns')->value('value') ?: 'auto',
        ];

        return inertia('Sale/POS', $data);
    }

    private function buildSaleItemKey(int $employeeId, int $inventoryId, int|string|null $suffix = null): string
    {
        $baseKey = $employeeId.'-'.$inventoryId;

        return $suffix === null ? $baseKey : $baseKey.'-'.$suffix;
    }

    public function view($id)
    {
        return view('sale.view', compact('id'));
    }

    public function receipts()
    {
        return view('sale.receipts');
    }

    public function get(Request $request)
    {
        $list = (new Sale())->getDropDownList($request->all());

        return response()->json($list);
    }

    public function dayManagement(Request $request)
    {
        return view('sale.day-management');
    }

    public function daySession($id)
    {
        $session = SaleDaySession::with(['branch', 'opener', 'closer', 'syncer'])->findOrFail($id);

        return view('sale.day-session-details', [
            'session' => $session,
            'stats' => $this->daySessionStats($session),
        ]);
    }

    /**
     * Headline figures for the day-session view: counts, collections,
     * expected vs counted cash and the running/final duration.
     */
    private function daySessionStats(SaleDaySession $session): array
    {
        $sales = $session->sales()
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(grand_total), 0) as sum_total, COALESCE(SUM(paid), 0) as sum_paid')
            ->first();

        $tailoring = $session->tailoringOrders()
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(grand_total), 0) as sum_total')
            ->first();

        $tailoringPaid = (float) TailoringPayment::whereHas('order', fn ($query) => $query->where('sale_day_session_id', $session->id))
            ->sum('amount');

        $isClosed = $session->status === 'closed';
        $opening = (float) $session->opening_amount;
        $collected = (float) ($sales->sum_paid ?? 0) + $tailoringPaid;

        $end = $isClosed && $session->closed_at ? $session->closed_at : now();
        $diff = $session->opened_at->diff($end);

        return [
            'is_closed' => $isClosed,
            'sales_count' => (int) ($sales->cnt ?? 0),
            'sales_total' => (float) ($sales->sum_total ?? 0),
            'sales_paid' => (float) ($sales->sum_paid ?? 0),
            'tailoring_count' => (int) ($tailoring->cnt ?? 0),
            'tailoring_total' => (float) ($tailoring->sum_total ?? 0),
            'tailoring_paid' => $tailoringPaid,
            'opening' => $opening,
            'collected' => $collected,
            'expected' => $isClosed ? (float) $session->expected_amount : $opening + $collected,
            'counted' => $isClosed ? (float) $session->closing_amount : null,
            'variance' => $isClosed ? (float) $session->difference_amount : null,
            'duration' => ($diff->days > 0 ? $diff->days.'d ' : '').$diff->h.'h '.$diff->i.'m',
        ];
    }

    public function daySessionsReport()
    {
        return view('sale.day-sessions-report');
    }

    public function onlinePayments()
    {
        return view('sale.online-payments');
    }
}
