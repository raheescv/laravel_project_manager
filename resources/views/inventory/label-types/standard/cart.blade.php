<!DOCTYPE html>
<html lang="en" dir="ltr">

@php
    use App\Support\BarcodeFonts;
    use App\Support\BarcodeLabel;

    if (! function_exists('convertToUnits')) {
        function convertToUnits($value)
        {
            if (is_numeric($value)) {
                if ($value == 100) {
                    return $value . '%';
                }
                return $value . 'px';
            }
            return $value;
        }

        function alignToFlex($align)
        {
            return match ($align ?? 'left') {
                'right' => 'right',
                'center' => 'center',
                default => 'left',
            };
        }

        function getElementStyle($element, $settings)
        {
            $style = [];
            foreach (['top', 'left', 'width', 'height'] as $prop) {
                $style[$prop] = convertToUnits($settings['elements'][$element][$prop] ?? 0);
            }

            $align = $settings[$element]['align'] ?? null;
            if ($align) {
                $style['display'] = 'flex';
                $style['justify-content'] = alignToFlex($align);
            }

            return implode('; ', array_map(fn($key, $value) => "$key: $value", array_keys($style), $style));
        }
    }
@endphp

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
    <title>Barcode Print</title>
    {{-- Always embedded: a cart print only ever goes to the PDF renderer, which
         cannot fetch anything. --}}
    {!! BarcodeFonts::styleTag($settings) !!}
    <style>
        @page {
            margin: 0;
            padding: 0;
        }

        @media print {
            .page-break {
                page-break-after: always;
            }
        }

        .barcode-container {
            position: relative;
            width: {{ $settings['width'] ?? 40 }}mm;
            height: {{ $settings['height'] ?? 30 }}mm;
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: {!! BarcodeFonts::templateStack($settings) !!};
            font-weight: {{ BarcodeFonts::templateWeight($settings) }};
            page-break-inside: avoid;
        }

        .barcode-element {
            position: absolute;
            overflow: hidden;
            margin: 0;
            padding: 0;
        }

        .barcode-element>bdi,
        .barcode-element>span {
            max-width: 100%;
            overflow: hidden;
            white-space: nowrap;
            text-overflow: ellipsis;
        }

        .product-name {
            font-size: {{ $settings['product_name']['font_size'] }}px;
            line-height: 1.1;
            font-family: {!! BarcodeFonts::elementStack($settings, 'product_name') !!};
            font-weight: {{ BarcodeFonts::elementWeight($settings, 'product_name', 600) }};
        }

        .product-name-arabic {
            font-size: {{ $settings['product_name_arabic']['font_size'] }}px;
            line-height: 1.1;
            direction: rtl;
            font-family: {!! BarcodeFonts::elementStack($settings, 'product_name_arabic') !!};
            font-weight: {{ BarcodeFonts::elementWeight($settings, 'product_name_arabic', 500) }};
        }

        .company-name {
            font-size: {{ $settings['company_name']['font_size'] }}px;
            font-family: {!! BarcodeFonts::elementStack($settings, 'company_name') !!};
            font-weight: {{ BarcodeFonts::elementWeight($settings, 'company_name', 700) }};
            letter-spacing: 0.5px;
        }

        .company-logo img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            display: block;
        }

        .product-size {
            font-size: {{ $settings['size']['font_size'] }}px;
            font-family: {!! BarcodeFonts::elementStack($settings, 'size') !!};
            font-weight: {{ BarcodeFonts::elementWeight($settings, 'size', 700) }};
            letter-spacing: 0.5px;
        }

        .barcode-stack {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            max-width: 100%;
        }

        .barcode-image svg {
            display: block;
            max-width: 100%;
        }

        .barcode-value {
            text-align: center;
            font-size: {{ $settings['barcode']['font_size'] ?? 12 }}px;
            margin-top: 2px;
            font-family: {!! BarcodeFonts::elementStack($settings, 'barcode') !!};
            font-weight: {{ BarcodeFonts::elementWeight($settings, 'barcode', 400) }};
            line-height: 1;
        }

        .price {
            font-size: {{ $settings['price']['font_size'] }}px;
            font-family: {!! BarcodeFonts::elementStack($settings, 'price') !!};
            font-weight: {{ BarcodeFonts::elementWeight($settings, 'price', 700) }};
            letter-spacing: 0.5px;
        }

        .price:before {
            content: {!! json_encode(\App\Support\BarcodeLabel::currency(), JSON_UNESCAPED_UNICODE) !!};
            font-size: 90%;
            margin-inline-end: 0.3em;
        }

        .qty {
            font-size: {{ $settings['qty']['font_size'] ?? 8 }}px;
            font-family: {!! BarcodeFonts::elementStack($settings, 'qty') !!};
            font-weight: {{ BarcodeFonts::elementWeight($settings, 'qty', 700) }};
        }

        @foreach (array_keys(BarcodeLabel::DATE_FIELDS) as $dateKey)
            .{{ str_replace('_', '-', $dateKey) }} {
                font-size: {{ $settings[$dateKey]['font_size'] ?? 8 }}px;
                font-family: {!! BarcodeFonts::elementStack($settings, $dateKey) !!};
                font-weight: {{ BarcodeFonts::elementWeight($settings, $dateKey, 500) }};
            }
        @endforeach

        .price-arabic {
            font-size: {{ $settings['price_arabic']['font_size'] ?? 14 }}px;
            font-family: {!! BarcodeFonts::elementStack($settings, 'price_arabic') !!};
            font-weight: {{ BarcodeFonts::elementWeight($settings, 'price_arabic', 700) }};
            direction: rtl;
            unicode-bidi: plaintext;
        }

        .price-arabic:before {
            content: {!! json_encode(\App\Support\BarcodeLabel::currencyArabic(), JSON_UNESCAPED_UNICODE) !!};
            font-size: 90%;
            margin-inline-end: 0.3em;
        }

        .element-handle {
            position: absolute;
            width: 10px;
            height: 10px;
            background: #007bff;
            border-radius: 50%;
            cursor: pointer;
            display: none;
        }

        .barcode-element:hover .element-handle {
            display: block;
        }
    </style>
</head>

<body style="margin:0;padding:0;">
    {{-- label-stack: printing to a TSC printer puts each sticker on its own whole-pixel row (RendersTsplLabels). --}}
    <div class="barcode-grid label-stack">
        @foreach ($cartItems as $item)
            @php
                $itemType = $item['item_type'] ?? 'inventory';
                $product = null;
                $inventory = null;
                $barcode = '';
                $conversionFactor = 1;
                $row = \App\Support\BarcodeLabel::rowValues($settings, $item);

                if ($itemType === 'product_unit') {
                    $productUnit = \App\Models\ProductUnit::with('product', 'subUnit')->find(
                        $item['product_unit_id'] ?? null,
                    );
                    if ($productUnit) {
                        $product = $productUnit->product;
                        $barcode = $productUnit->barcode;
                        $conversionFactor = $productUnit->conversion_factor;
                    }
                } else {
                    $inventory = \App\Models\Inventory::with('product')->find($item['inventory_id'] ?? null);
                    if ($inventory) {
                        $product = $inventory->product;
                        $barcode = $inventory->barcode;
                        $conversionFactor = 1;
                    }
                }
                // Weight mode: the label carries the barcode minted for its product + weight + MRP.
                $barcode = $item['weighed_barcode'] ?? $barcode;
            @endphp
            @if ($product)
                @for ($i = 1; $i <= $item['quantity']; $i++)
                    <div class="barcode-container">
                        @if ($settings['product_name']['visible'] ?? true)
                            <div id="product-name" class="barcode-element product-name"
                                style="{{ getElementStyle('product_name', $settings) }}">
                                <bdi
                                    dir="ltr">{{ mb_substr(BarcodeLabel::itemName($product), 0, (int) $settings['product_name']['char_limit']) }}</bdi>
                            </div>
                        @endif

                        @if ($settings['product_name_arabic']['visible'] ?? true)
                            <div id="product-name-arabic" class="barcode-element product-name-arabic"
                                style="{{ getElementStyle('product_name_arabic', $settings) }}">
                                <bdi
                                    dir="rtl">{{ mb_substr(BarcodeLabel::itemNameArabic($product), 0, (int) $settings['product_name_arabic']['char_limit']) }}</bdi>
                            </div>
                        @endif

                        @if ($settings['barcode']['visible'] ?? true)
                            <div class="barcode-element barcode-image"
                                style="{{ getElementStyle('barcode', $settings) }}">
                                @php
                                    $barcodeType = $settings['barcode']['type'] ?? 'C128';
                                    $scale = $settings['barcode']['scale'];
                                    $height = $settings['elements']['barcode']['height'] ?? 40;
                                    $showCode = $settings['barcode']['show_value'] ?? true;
                                    $barsHeight = $showCode ? max(10, $height - (int) ($settings['barcode']['font_size'] ?? 12) - 2) : $height;
                                @endphp
                                {{-- Vector bars print solid; the number is HTML text so it prints in the label's typeface. --}}
                                <div class="barcode-stack">
                                    {!! BarcodeLabel::barsSvg($barcode, $barcodeType, $scale, $barsHeight) !!}
                                    @if ($showCode)
                                        <div class="barcode-value">{{ $barcode }}</div>
                                    @endif
                                </div>
                            </div>
                        @endif

                        @if ($settings['size']['visible'] ?? true && !empty($product->size))
                            <div class="barcode-element product-size" style="{{ getElementStyle('size', $settings) }}">
                                <span>{{ $product->size }}</span>
                            </div>
                        @endif

                        @if ($settings['company_name']['visible'] ?? true)
                            <div class="barcode-element company-name"
                                style="{{ getElementStyle('company_name', $settings) }}">
                                <span>{{ $company_name }}</span>
                            </div>
                        @endif

                        @if (($settings['logo']['visible'] ?? false) && !empty($company_logo))
                            <div class="barcode-element company-logo" style="{{ getElementStyle('logo', $settings) }}">
                                <img src="{{ $company_logo }}" alt="Company Logo">
                            </div>
                        @endif

                        @if ($settings['price']['visible'] ?? true)
                            <div class="barcode-element price" style="{{ getElementStyle('price', $settings) }}">
                                <span>{{ number_format(\App\Support\BarcodeLabel::price($product, $conversionFactor, $row), 2) }}</span>
                            </div>
                        @endif

                        @if ($settings['price_arabic']['visible'] ?? true)
                            <div class="barcode-element price-arabic"
                                style="{{ getElementStyle('price_arabic', $settings) }}">
                                <span>{{ arabicNumber(\App\Support\BarcodeLabel::price($product, $conversionFactor, $row)) }}</span>
                            </div>
                        @endif

                        @php
                            $qtyText = ($settings['qty']['visible'] ?? false)
                                ? \App\Support\BarcodeLabel::fieldValue('qty', $settings['qty'], $product, (float) $conversionFactor, $inventory ?? null, $row)
                                : '';
                        @endphp
                        @if ($qtyText !== '')
                            <div class="barcode-element qty" style="{{ getElementStyle('qty', $settings) }}">
                                <span>{{ $qtyText }}</span>
                            </div>
                        @endif

                        @foreach (array_keys(BarcodeLabel::DATE_FIELDS) as $dateKey)
                            @php
                                $dateText = ($settings[$dateKey]['visible'] ?? false)
                                    ? BarcodeLabel::fieldValue($dateKey, $settings[$dateKey], $product, (float) $conversionFactor, $inventory ?? null, $row)
                                    : '';
                            @endphp
                            @if ($dateText !== '')
                                <div class="barcode-element {{ str_replace('_', '-', $dateKey) }}" style="{{ getElementStyle($dateKey, $settings) }}">
                                    <span>{{ $dateText }}</span>
                                </div>
                            @endif
                        @endforeach
                    </div>
                @endfor
            @endif
        @endforeach
    </div>
</body>

</html>
