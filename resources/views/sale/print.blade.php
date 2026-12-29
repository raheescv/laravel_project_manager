<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>
        Customer Invoice
        @if ($thermal_printer_style == 'with_arabic')
            | فاتورة العميل
        @endif
    </title>
    <style>
        h1,
        h2,
        h3 {
            margin: 5px 0;
            text-align: center;
            font-size: 15px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            color: #000;
        }

        body {
            font-family: 'Arial', 'Courier New', monospace;
            line-height: 1.2;
            font-size: 14px;
            margin: 0 auto;
            width: 80mm;
            background-color: #fff;
            padding: 5px 10px;
            color: #000;
        }

        @page {
            margin: 0;
            size: 80mm auto;
        }

        .receipt-container {
            background-color: #fff;
            width: 100%;
            padding: 5px 5px;
        }

        h1,
        h2,
        h3 {
            margin: 3px 0;
            text-align: center;
            font-size: 14px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            color: black;
        }

        .divider {
            border-top: 1px dashed #000;
            margin: 5px 0;
        }

        .store-info {
            text-align: center;
            margin-bottom: 8px;
        }

        .invoice-header {
            background-color: transparent;
            border-radius: 4px;
            padding: 5px;
            margin-bottom: 8px;
            border-left: 2px solid #000;
        }

        .table {
            width: 100%;
            border-collapse: collapse;
            margin: 8px 0;
            font-size: 11px;
        }

        .nowrap {
            white-space: nowrap !important;
        }

        /* Each meta row is its own table; a fixed layout + shared colgroup keeps
           their vertical borders on the same lines. */
        .info-table {
            table-layout: fixed;
        }

        .table th,
        .table td {
            border: 1px solid #000;
            padding: 3px 3px;
            text-align: center;
        }

        .table th {
            background-color: transparent;
            font-size: 11px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            color: #000;
        }

        .table-striped tr:nth-child(even) {
            background-color: transparent;
        }

        .item-name {
            font-weight: 700;
            color: #000;
            font-size: 11px;
        }

        .item-description {
            font-size: 9px;
            color: #000;
            font-style: italic;
            margin-top: 1px;
            white-space: pre-line;
            overflow-wrap: anywhere;
        }

        .item-option {
            font-size: 10px;
            color: #000;
            padding-left: 8px;
        }

        .item-option.nested {
            padding-left: 16px;
        }

        .text-left {
            text-align: left !important;
        }

        .text-right {
            text-align: right !important;
        }

        .text-center {
            text-align: center !important;
        }

        .bold {
            font-weight: bold;
        }

        .barcode {
            text-align: center;
            margin: 8px 0;
            padding: 5px;
            background: transparent;
            border: 1px solid #000;
        }

        .barcode img {
            max-width: 100%;
            height: auto;
        }

        .barcode p {
            margin: 2px 0 0;
            font-size: 10px;
            color: #000;
            letter-spacing: 0.3px;
        }

        .qrcode {
            text-align: center;
            margin: 8px 0;
        }

        .qrcode img {
            max-width: 80px;
            height: auto;
        }

        .codes-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 8px 0;
        }

        .codes-container .barcode {
            flex: 1;
            margin: 0 3px;
        }

        .codes-container .qrcode {
            max-width: 30%;
            margin: 0 3px;
        }

        .footer {
            text-align: center;
            font-size: 10px;
            margin-top: 8px;
            padding: 6px 0;
            border-top: 1px dashed #000;
            color: #000;
        }

        .thank-you {
            text-align: center;
            font-size: 12px;
            font-weight: 700;
            margin: 8px 0 5px;
            color: #000;
        }

        .policies {
            font-size: 11px;
            color: #000;
            text-align: center;
            margin: 5px 0;
            padding: 5px;
            background-color: transparent;
            border: 1px solid #000;
            line-height: 1.2;
        }

        .meta-info {
            font-size: 10px;
            color: #000;
            text-align: right;
            margin-top: 3px;
        }

        .highlight-box {
            background-color: transparent;
            border: 1px solid #000;
            padding: 5px;
            margin: 5px 0;
        }

        .notes-box .notes-text {
            margin-top: 2px;
            font-size: 11px;
            font-weight: bold;
            white-space: pre-line;
            overflow-wrap: anywhere;
        }

        .savings-box {
            text-align: center;
            font-size: 12px;
            border-style: dashed;
        }

        .served-by-row {
            font-size: 11px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 4px;
        }

        .served-by-row > * {
            flex: 1;
        }

        .payment-badge {
            display: inline-block;
            background-color: transparent;
            color: #000;
            font-size: 10px;
            padding: 2px 5px;
            border: 1px solid #000;
            margin: 1px;
        }

        .payment-badge.cash {
            background-color: transparent;
            color: #000;
        }

        .payment-badge.card {
            background-color: transparent;
            color: #000;
        }

        @media print {
            @page {
                margin: 0 auto;
                width: 80mm;
                height: 100% !important;
                sheet-size: 80mm auto;
            }

            .receipt-container {
                border: none;
                box-shadow: none;
            }

            body {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
                color-adjust: exact;
                color: #000 !important;
                background: #fff !important;
            }

            .no-print {
                display: none;
            }

            /* Force all elements to use black color only */
            * {
                color: #000 !important;
                background-color: transparent !important;
                border-color: #000 !important;
            }

            /* Keep white background only for body and main container */
            body,
            .receipt-container {
                background-color: #fff !important;
            }

            .table th {
                background-color: transparent !important;
                color: #000 !important;
            }

            .table td,
            .table th {
                border-color: #000 !important;
                color: #000 !important;
            }

            .highlight-box {
                background-color: transparent !important;
                border-color: #000 !important;
                color: #000 !important;
            }

            .payment-badge {
                background-color: transparent !important;
                color: #000 !important;
                border: 1px solid #000 !important;
            }

            .payment-badge.cash,
            .payment-badge.card {
                background-color: transparent !important;
                color: #000 !important;
                border: 1px solid #000 !important;
            }

            .barcode {
                background: transparent !important;
                border: 1px solid #000 !important;
            }

            .footer {
                border-top: 1px dashed #000 !important;
                color: #000 !important;
            }

            .divider {
                border-top: 1px dashed #000 !important;
            }
        }
    </style>
</head>

<body onload="window.print();">
    <div class="receipt-container">
        <div class="store-info">
            @if ($enable_logo_in_print == 'yes' && tenant_cache('logo'))
                <img src="{{ tenant_cache('logo') }}" alt="Logo"
                    style="display: block; width: 100%; max-width: 100%; height: auto; margin: 0 auto 3px;">
            @endif
            @if ($enable_company_name_in_print == 'yes')
                <h3>
                    {{ $company_name }}
                </h3>
            @endif
            <h3>
                {{ $sale->branch?->location }}
            </h3>
            <div style="font-size: 13px; margin-top: 2px;">
                @if ($sale->branch?->mobile)
                    <strong>Mobile: {{ $sale->branch?->mobile }} </strong>
                @endif
                @if ($sale->branch?->email)
                    <br><strong>Email:</strong> {{ $sale->branch?->email }}
                @endif
                @if ($gst_no)
                    <br><strong>GST:</strong> {{ $gst_no }}
                @endif
            </div>
        </div>

        <div class="divider"></div>

        <div class="invoice-header">
            <h3 style="margin: 2px 0;">
                Invoice
                @if ($thermal_printer_style == 'with_arabic')
                    | {{ __('lang.invoice', [], 'ar') }}
                @endif
            </h3>
        </div>
        @if ($thermal_printer_style == 'with_arabic')
            <table class="table info-table">
                <colgroup>
                    <col style="width: 30%;">
                    <col style="width: 40%;">
                    <col style="width: 30%;">
                </colgroup>
                <tr>
                    <td class="text-left"><b>Invoice No</b></td>
                    <td class="text-left"><b>{{ $sale->invoice_no }}</b></td>
                    <td class="text-right"> <b>{{ __('lang.invoice_no', [], 'ar') }}</b> </td>
                </tr>
            </table>

            <table class="table info-table">
                <colgroup>
                    <col style="width: 30%;">
                    <col style="width: 40%;">
                    <col style="width: 30%;">
                </colgroup>
                <tr>
                    <td class="text-left"><b>Date</b></td>
                    <td class="text-left"><b>{{ systemDate($sale->date) }}</b></td>
                    <td class="text-right"> <b>{{ __('lang.date', [], 'ar') }}</b> </td>
                </tr>
            </table>
            <table class="table info-table">
                <colgroup>
                    <col style="width: 30%;">
                    <col style="width: 40%;">
                    <col style="width: 30%;">
                </colgroup>
                <tr>
                    <td class="text-left"><b>Customer</b></td>
                    <td class="text-left">
                        <b>
                            @if ($sale->customer_name)
                                {{ ucFirst($sale->customer_name) }}
                            @else
                                {{ ucFirst($sale->account?->name) }}
                            @endif
                        </b>
                    </td>
                    <td class="text-right">
                        <b>{{ __('lang.customer', [], 'ar') }}</b>
                    </td>
                </tr>
            </table>
            @if ($enable_customer_mobile_in_print == 'yes' && $sale->account?->mobile)
                <table class="table info-table">
                    <colgroup>
                        <col style="width: 30%;">
                        <col style="width: 40%;">
                        <col style="width: 30%;">
                    </colgroup>
                    <tr>
                        <td class="text-left"><b>Mobile</b></td>
                        <td class="text-left"><b>{{ $sale->account->mobile }}</b></td>
                        <td class="text-right">
                            <b>{{ __('lang.mobile', [], 'ar') }}</b>
                        </td>
                    </tr>
                </table>
            @endif
            @if ($sale->account?->email)
                <table class="table info-table">
                    <colgroup>
                        <col style="width: 30%;">
                        <col style="width: 40%;">
                        <col style="width: 30%;">
                    </colgroup>
                    <tr>
                        <td class="text-left"><b>Email</b></td>
                        <td colspan="2" class="text-left"><b>{{ $sale->account->email }}</b></td>
                    </tr>
                </table>
            @endif
            @if ($sale->account?->tax_no)
                <table class="table info-table">
                    <colgroup>
                        <col style="width: 30%;">
                        <col style="width: 40%;">
                        <col style="width: 30%;">
                    </colgroup>
                    <tr>
                        <td class="text-left"><b>GST No.</b></td>
                        <td colspan="2" class="text-left"><b>{{ $sale->account->tax_no }}</b></td>
                    </tr>
                </table>
            @endif
            <table class="table info-table">
                <colgroup>
                    <col style="width: 30%;">
                    <col style="width: 40%;">
                    <col style="width: 30%;">
                </colgroup>
                <tr>
                    <td class="text-left"><b>Payment Mode</b></td>
                    <td colspan="2" class="text-right">
                        <b>{{ __('lang.payment_mode', [], 'ar') }}</b>
                    </td>
                </tr>
                <tr>
                    <td colspan="3" class="text-center">
                        @if (isset($payments))
                            @foreach ($payments as $payment)
                                <span class="payment-badge">{{ $payment['payment_method']['alias_name'] ?? $payment['payment_method']['name'] }} :
                                    {{ currency($payment['amount']) }}</span>
                            @endforeach
                        @endif
                    </td>
                </tr>
            </table>
        @endif
        @if ($thermal_printer_style == 'english_only')
            <table class="table table-striped">
                <tr>
                    <td class="text-left"><b>Invoice No</b></td>
                    <td class="text-left"><b>{{ $sale->invoice_no }}</b></td>
                </tr>
                <tr>
                    <td class="nowrap text-left"><b>Date</b></td>
                    <td class="text-left"><b>{{ systemDate($sale->date) }}</b></td>
                </tr>
                <tr>
                    <td class="nowrap text-left"><b>Time</b></td>
                    <td class="text-left"><b>{{ date('h:i A', strtotime($sale->created_at)) }}</b></td>
                </tr>
                <tr>
                    <td class="nowrap text-left"><b>Customer</b></td>
                    <td class="text-left">
                        <b>
                            @if ($sale->customer_name)
                                {{ ucFirst($sale->customer_name) }}
                            @else
                                {{ ucFirst($sale->account?->name) }}
                            @endif
                        </b>
                    </td>
                </tr>
                @if ($enable_customer_mobile_in_print == 'yes' && $sale->account?->mobile)
                    <tr>
                        <td class="nowrap text-left"><b>Mobile</b></td>
                        <td class="text-left"><b>{{ $sale->account->mobile }}</b></td>
                    </tr>
                @endif
                @if ($sale->account?->email)
                    <tr>
                        <td class="nowrap text-left"><b>Email</b></td>
                        <td class="text-left"><b>{{ $sale->account->email }}</b></td>
                    </tr>
                @endif
                @if ($sale->account?->tax_no)
                    <tr>
                        <td class="nowrap text-left"><b>GST No</b></td>
                        <td class="text-left"><b>{{ $sale->account->tax_no }}</b></td>
                    </tr>
                @endif
                <tr>
                    <td class="text-left"><b>Payment Mode</b></td>
                    <td class="text-left">
                        @if (isset($payments))
                            @foreach ($payments as $payment)
                                <span class="payment-badge">{{ $payment['payment_method']['alias_name'] ?? $payment['payment_method']['name'] }} :
                                    {{ currency($payment['amount']) }}</span>
                            @endforeach
                        @endif
                    </td>
                </tr>
            </table>
        @endif
        <div class="divider"></div>
        <table class="table table-striped">
            <thead>
                @if ($thermal_printer_style == 'with_arabic')
                    <tr>
                        <th>#</th>
                        <th class="text-right"> Price <br> {{ __('lang.price', [], 'ar') }} </th>
                        <th class="text-right"> {{ $print_quantity_label == 'quantity' ? 'Qty' : 'Weight' }} <br>
                            {{ __('lang.quantity', [], 'ar') }} </th>
                        <th class="text-right"> Amount <br> {{ __('lang.amount', [], 'ar') }} </th>
                    </tr>
                @endif
                @if ($thermal_printer_style == 'english_only')
                    <tr>
                        <th>#</th>
                        <th class="text-right">Price</th>
                        <th class="text-right">{{ $print_quantity_label == 'quantity' ? 'Qty' : 'Weight' }}</th>
                        <th class="text-right">Amount</th>
                    </tr>
                @endif
            </thead>
            <tbody>
                {{--  Combo Offers Table Area --}}
                @foreach ($sale->comboOffers as $item)
                    <tr>
                        <td colspan="4" class="text-left"><b>{{ $item->comboOffer->name }}</b></td>
                    </tr>
                    @if ($item->comboOffer->name_arabic)
                        <tr>
                            <td colspan="4" class="text-right"><b>{{ $item->comboOffer->name_arabic }}</b></td>
                        </tr>
                    @endif
                    @foreach ($item->items as $comboItem)
                        <tr>
                            <td></td>
                            <td colspan="3" class="text-left"><i><b>{{ $comboItem->name }}</b></i> </td>
                        </tr>
                        @if ($comboItem->name_arabic)
                            <tr>
                                <td colspan="4" class="text-right"><b>{{ $comboItem->name_arabic }}</b></td>
                            </tr>
                        @endif
                    @endforeach
                    <tr>
                        <td class="text-right"> <b>{{ $loop->iteration }}</b> </td>
                        <td class="text-right"> <b>{{ currency($item->amount) }}</b> </td>
                        <td class="text-right"> <b>1</b> </td>
                        <td class="text-right"> <b>{{ currency($item->amount) }}</b> </td>
                    </tr>
                @endforeach
                {{--  Items Table Area --}}
                @foreach ($sale->items()->whereNull('sale_combo_offer_id')->with('options')->get() as $item)
                    <tr>
                        <td colspan="4" class="text-left">
                            <div class="item-name">
                                @if ($print_item_label == 'product')
                                    {{ $item->product->displayName() }}
                                @else
                                    {{ $item->product->code }}) {{ $item->product->mainCategory->name }}
                                @endif
                            </div>
                            @if ($item->product->description)
                                <div class="item-description">{{ trim($item->product->description) }}</div>
                            @endif
                            @foreach ($item->options as $option)
                                <div @class(['item-option', 'nested' => $option->parent_id])>{{ $option->receiptLabel() }}</div>
                            @endforeach
                        </td>
                    </tr>
                    @if ($thermal_printer_style == 'with_arabic')
                        @if ($print_item_label == 'product' && $item->product->name_arabic)
                            <tr>
                                <td colspan="4" class="text-right"><b>{{ $item->product->name_arabic }}</b></td>
                            </tr>
                        @elseif ($print_item_label == 'category' && optional($item->product->mainCategory)->name_arabic)
                            <tr>
                                <td colspan="4" class="text-right"><b>{{ optional($item->product->mainCategory)->name_arabic }}</b></td>
                            </tr>
                        @endif
                    @endif
                    <tr>
                        <td class="text-right"> <b>{{ $sale->comboOffers->count() + $loop->iteration }}</b> </td>
                        @if ($enable_discount_in_print == 'yes')
                            <td class="text-right"> <b>{{ currency($item->unit_price) }}</b> </td>
                        @else
                            @php
                                $difference = $item->total - $item->effective_total;
                                $unit_price = round(($item->unit_price - $difference - $item->discount) / $item->quantity, 2);
                            @endphp
                            <td class="text-right"> <b>{{ currency($unit_price) }}</b> </td>
                        @endif
                        <td class="text-right">
                            <b>{{ round($item->quantity, 3) }}</b>
                            @if ($item->unit?->name)
                                <span style="font-size: 9px;">{{ $item->unit->name }}</span>
                            @endif
                        </td>
                        @if ($enable_discount_in_print == 'yes')
                            <td class="text-right"> <b>{{ currency($item->total) }}</b> </td>
                        @else
                            <td class="text-right"> <b>{{ currency($item->effective_total) }}</b> </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="divider"></div>

        <table class="table">
            @if ($enable_total_quantity_in_print == 'yes')
                <tr>
                    <td class="text-left"><b>{{ $print_quantity_label == 'quantity' ? 'Total Qty' : 'Total Weight' }}</b></td>
                    <td class="text-right"><b>{{ round($sale->items()->sum('quantity'), 3) }}</b></td>
                    @if ($thermal_printer_style == 'with_arabic')
                        <td width="39%" class="text-right"> <b>{{ __('lang.total_quantity', [], 'ar') }}</b> </td>
                    @endif
                </tr>
            @endif
            @if ($enable_discount_in_print == 'yes')
                <tr>
                    <td class="text-left" width="39%"><b>Net Value ({{ tenant_cache('currency_code', '') }})</b></td>
                    <td class="text-right"><b>{{ currency($sale->gross_amount) }}</b></td>
                    @if ($thermal_printer_style == 'with_arabic')
                        <td width="39%" class="text-right"> <b>{{ __('lang.net_value', [], 'ar') }}
                                ({{ tenant_cache('currency_symbol', '') }})</b> </td>
                    @endif
                </tr>
                @if ($sale->other_discount + $sale->item_discount != 0)
                    @php
                        $total_discount = $sale->other_discount + $sale->item_discount;
                        // Percentage is measured against the pre-discount list value (gross_amount),
                        // not $sale->total — total is already net of item_discount.
                        $discount_base = $sale->gross_amount;
                        $discount_percentage = $discount_base > 0 ? round(($total_discount / $discount_base) * 100, 2) : 0;
                    @endphp
                    <tr>
                        <td class="text-left" width="39%"><b>Discount ({{ tenant_cache('currency_code', '') }})</b></td>
                        <td class="text-right"><b>{{ currency($total_discount) }} ({{ $discount_percentage }}%)</b></td>
                        @if ($thermal_printer_style == 'with_arabic')
                            <td width="39%" class="text-right"> <b>{{ __('lang.discount', [], 'ar') }}
                                    ({{ tenant_cache('currency_symbol', '') }})</b>
                            </td>
                        @endif
                    </tr>
                @endif
            @else
                @if ($sale->other_discount != 0)
                    @php
                        // Item discounts are hidden here (line prices print net), so the base is the
                        // printed pre-tax value: gross_amount - item_discount.
                        $discount_base = $sale->gross_amount - $sale->item_discount;
                        $discount_percentage = $discount_base > 0 ? round(($sale->other_discount / $discount_base) * 100, 2) : 0;
                    @endphp
                    <tr>
                        <td class="text-left" width="39%"><b>Discount ({{ tenant_cache('currency_code', '') }})</b></td>
                        <td class="text-right"><b>{{ currency($sale->other_discount) }} ({{ $discount_percentage }}%)</b></td>
                        @if ($thermal_printer_style == 'with_arabic')
                            <td width="39%" class="text-right"> <b>{{ __('lang.discount', [], 'ar') }}
                                    ({{ tenant_cache('currency_symbol', '') }})</b>
                            </td>
                        @endif
                    </tr>
                @endif
            @endif
            @if ($sale->tax_amount != 0)
                <tr>
                    <td class="text-left" width="39%"><b>Tax ({{ tenant_cache('currency_code', '') }})</b></td>
                    <td class="text-right"><b>{{ currency($sale->tax_amount) }}</b></td>
                    @if ($thermal_printer_style == 'with_arabic')
                        <td width="39%" class="text-right"> <b>{{ __('lang.tax', [], 'ar') }} ({{ tenant_cache('currency_symbol', '') }})</b>
                        </td>
                    @endif
                </tr>
            @endif
            @if ($sale->round_off != 0)
                <tr>
                    <td class="text-left" width="39%"><b>Round Off ({{ tenant_cache('currency_code', '') }})</b></td>
                    <td class="text-right"><b>{{ currency($sale->round_off) }}</b></td>
                    @if ($thermal_printer_style == 'with_arabic')
                        <td width="39%" class="text-right"> <b>{{ __('lang.round_off', [], 'ar') }}
                                ({{ tenant_cache('currency_symbol', '') }})</b>
                        </td>
                    @endif
                </tr>
            @endif
            <tr>
                <td class="text-left" width="39%"><b>Total ({{ tenant_cache('currency_code') }})</b></td>
                <td class="text-right"><b>{{ currency($sale->grand_total) }}</b></td>
                @if ($thermal_printer_style == 'with_arabic')
                    <td width="39%" class="text-right"> <b>{{ __('lang.total', [], 'ar') }} ({{ tenant_cache('currency_symbol', '') }})</b>
                    </td>
                @endif
            </tr>
            @if ($sale->tip != 0)
                <tr>
                    <td class="text-left" width="39%"><b>Tip ({{ tenant_cache('currency_code') }})</b></td>
                    <td class="text-right"><b>{{ currency($sale->tip) }}</b></td>
                    @if ($thermal_printer_style == 'with_arabic')
                        <td width="39%" class="text-right"> <b>{{ __('lang.tip', [], 'ar') }} ({{ tenant_cache('currency_symbol', '') }})</b>
                        </td>
                    @endif
                </tr>
            @endif
            <tr>
                <td class="text-left" width="39%"><b>Paid ({{ tenant_cache('currency_code') }})</b></td>
                <td class="text-right"><b>{{ currency($sale->paid) }}</b></td>
                @if ($thermal_printer_style == 'with_arabic')
                    <td width="39%" class="text-right"> <b>{{ __('lang.paid', [], 'ar') }} ({{ tenant_cache('currency_symbol', '') }})</b>
                    </td>
                @endif
            </tr>
            @if ($sale->balance != 0)
                <tr>
                    <td class="text-left" width="39%"><b>Balance ({{ tenant_cache('currency_code') }})</b></td>
                    <td class="text-right"><b>{{ currency($sale->balance) }}</b></td>
                    @if ($thermal_printer_style == 'with_arabic')
                        <td width="39%" class="text-right"> <b>{{ __('lang.balance', [], 'ar') }}
                                ({{ tenant_cache('currency_symbol', '') }})</b> </td>
                    @endif
                </tr>
            @endif
        </table>
        @php
            $total_saved = $sale->other_discount + $sale->item_discount;
        @endphp
        @if ($enable_discount_in_print == 'yes' && $total_saved > 0)
            <div class="highlight-box savings-box">
                @if ($thermal_printer_style == 'with_arabic')
                    <div dir="rtl"><b>{{ __('lang.you_saved', ['amount' => currency($total_saved), 'currency' => tenant_cache('currency_symbol', '')], 'ar') }}</b></div>
                @endif
                <div><b>{{ __('lang.you_saved', ['amount' => currency($total_saved), 'currency' => tenant_cache('currency_code', '')], 'en') }}</b></div>
            </div>
        @endif
        @if ($enable_notes_in_print == 'yes' && filled(trim((string) $sale->notes)))
            <div class="highlight-box notes-box">
                <div class="served-by-row">
                    <b class="text-left">Notes :</b>
                    @if ($thermal_printer_style == 'with_arabic')
                        <b class="text-right" dir="ltr">{{ __('lang.notes', [], 'ar') }} :</b>
                    @endif
                </div>
                <div class="notes-text">{{ trim($sale->notes) }}</div>
            </div>
        @endif
        @if ($enable_barcode_in_print == 'yes')
            <div class="codes-container">
                <div class="barcode">
                    <img src="data:image/png;base64,{{ DNS1D::getBarcodePNG($barcode_string, 'C128') }}" alt="barcode" />
                    <p> <b>{{ $barcode_string }}</b> </p>
                </div>
                <div class="qrcode">
                    <img src="data:image/png;base64,{{ DNS2D::getBarcodePNG(url('/') . '/invoice/' . $sale->id, 'QRCODE', 2, 2) }}"
                        alt="QR Code" />
                </div>
            </div>
        @endif
        <div class="highlight-box">
            <div class="served-by-row">
                <b class="text-left">Served By :</b>
                @if ($thermal_printer_style == 'with_arabic')
                    <b class="text-right" dir="ltr">{{ __('lang.served_by', [], 'ar') }} :</b>
                @endif
            </div>
            <div class="text-center" style="margin-top: 2px; font-size: 11px;">
                <b>{!! $sale->employeeNames() !!}</b>
            </div>
            <div class="text-center" style="margin-top: 2px; font-size: 11px;">
                <b><?= date('d-M-Y h:i A', strtotime($sale->updated_at)) ?></b>
            </div>
        </div>

        <div class="footer">
             @if ($thermal_printer_style == 'with_arabic')
                <b>
                    <p dir="rtl">{!! $thermal_printer_footer_arabic !!}</p>
                </b>
            @endif
            <p style="font-weight: bold; margin-bottom: 5px;">{!! $thermal_printer_footer_english !!}</p>
            <div style="margin-top: 4px; font-size: 9px; color: #777;">
                {{ date('d/m/Y h:i A') }}
            </div>
        </div>
    </div>
</body>

<script>
    window.onFocus = function() {
        window.close();
    };

    // Auto close after printing or after 60 seconds
    window.addEventListener('afterprint', function() {
        setTimeout(function() {
            window.close();
        }, 5000);
    });

    setTimeout(function() {
        window.close();
    }, 60000);
</script>

</html>
