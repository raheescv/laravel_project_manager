<?php

namespace App\Http\Controllers;

use App\Models\Configuration;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Support\BarcodeFonts;
use App\Support\BarcodeLabel;
use App\Support\BarcodeTemplateConfiguration;
use App\Traits\RendersTsplLabels;
use App\Traits\UsesBrowsershot;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BarcodeController extends Controller
{
    use RendersTsplLabels;
    use UsesBrowsershot;

    public function index()
    {
        return view('inventory.cart');
    }

    public function printOld($id = null)
    {
        if ($id) {
            $inventory = Inventory::with('product')->find($id);
        } else {
            $inventory = Inventory::with('product')->first();
        }

        $settings = BarcodeTemplateConfiguration::resolveSettings(request('template'))['settings'];
        $company_name = Configuration::where('key', 'company_name')->value('value') ?? config('app.name');
        $company_logo = tenant_cache('logo', asset('assets/img/logo.svg'));

        $html = view('inventory.barcode', compact('settings', 'inventory', 'company_name', 'company_logo'))->render();

        // Configure PDF with custom size from settings (50mm x 30mm)
        $pdf = Pdf::loadHTML($html);
        $pdf->setPaper([0, 0, 142, 85], 'portrait');
        $pdf->setOption('margin-top', 0);
        $pdf->setOption('margin-right', 0);
        $pdf->setOption('margin-bottom', 0);
        $pdf->setOption('margin-left', 0);
        $pdf->setOption('page-size', 'custom');

        return $pdf->stream('barcode-'.time().'.pdf');
    }

    public function print($type = 'inventory', $id = null)
    {
        $inventory = null;

        if ($type == 'inventory') {
            if ($id) {
                $inventory = Inventory::with('product.unit')->find($id);
            } else {
                $inventory = Inventory::with('product.unit')->first();
            }
            $product = $inventory->product;
            $conversionFactor = 1;
            $barcode = $inventory->barcode;
        } elseif ($type == 'product_unit') {
            $productUnit = ProductUnit::with('product.unit')->find($id);
            $product = $productUnit->product;
            $conversionFactor = $productUnit->conversion_factor;
            $barcode = $productUnit->barcode;
        } else {
            abort(404);
        }

        $settings = BarcodeTemplateConfiguration::resolveSettings(request('template'))['settings'];
        // Without an id this is the designer's test print, so it carries the
        // proof's sample values; a real item's label has no dates to print.
        $row = $id ? [] : $this->proofRow(request(), $settings);
        $company_name = Configuration::where('key', 'company_name')->value('value') ?? config('app.name');
        $company_logo = tenant_cache('logo', asset('assets/img/logo.svg'));

        $html = view('inventory.barcode', compact('settings', 'product', 'inventory', 'conversionFactor', 'barcode', 'row', 'company_name', 'company_logo'))->render();
        // TSC printers take the label as TSPL; see RendersTsplLabels.
        if ($this->wantsTspl()) {
            return $this->tsplResponse($html, $settings);
        }
        putenv('HOME=/tmp');
        $pdf = $this->makeBrowsershot($html)
            ->paperSize($settings['width'], $settings['height'])
            ->pdf();

        return response($pdf)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="barcode-'.time().'.pdf"')
            // Label size in mm, so QZ Tray can print straight onto the label stock.
            ->header('X-Label-Width', $settings['width'])
            ->header('X-Label-Height', $settings['height']);

    }

    public function cartPrint(Request $request)
    {
        $cartItems = session('print_cart_items', []);

        if (empty($cartItems)) {
            return redirect()->route('inventory::barcode::cart::index')->with('error', 'No items to print. Please add products to cart first.');
        }
        $settings = BarcodeTemplateConfiguration::resolveSettings($request->query('template'))['settings'];
        $company_name = Configuration::where('key', 'company_name')->value('value') ?? config('app.name');
        $company_logo = tenant_cache('logo', asset('assets/img/logo.svg'));

        // Generate HTML using Blade view
        $html = view('inventory.barcode-cart-print', compact('cartItems', 'settings', 'company_name', 'company_logo'))->render();
        if ($this->wantsTspl()) {
            return $this->tsplResponse($html, $settings);
        }
        putenv('HOME=/tmp');
        $pdf = $this->makeBrowsershot($html)
            ->paperSize($settings['width'], $settings['height'])
            ->pdf();

        return response($pdf)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'inline; filename="cart-barcode-'.time().'.pdf"')
            ->header('X-Label-Width', $settings['width'])
            ->header('X-Label-Height', $settings['height']);
    }

    public function configuration()
    {
        return view('inventory.barcode-template-list');
    }

    public function configurationEdit(string $templateKey)
    {
        return view('inventory.barcode-configuration', compact('templateKey'));
    }

    public function configurationData(string $templateKey): JsonResponse
    {
        $configuration = BarcodeTemplateConfiguration::getConfiguration();

        abort_unless(isset($configuration['templates'][$templateKey]), 404);

        $sampleProduct = Product::orderBy('name')->select(['id', 'name', 'name_arabic', 'barcode', 'size', 'mrp'])->first();
        $settings = $configuration['templates'][$templateKey]['settings'];

        return response()->json([
            'templateKey' => $templateKey,
            'templateName' => $configuration['templates'][$templateKey]['name'],
            'defaultTemplateKey' => $configuration['default_template'],
            'type' => BarcodeTemplateConfiguration::resolveType($settings),
            'types' => BarcodeTemplateConfiguration::types(),
            'barcodeTypes' => $this->barcodeTypes(),
            'qtySources' => $this->qtySources(),
            'dateFormats' => BarcodeLabel::dateFormats(),
            // "Qty" or "Weight", from the sale setting Quantity Label In Print.
            'quantityCaption' => BarcodeLabel::quantityCaption(),
            'fonts' => BarcodeFonts::options(),
            'currency' => BarcodeLabel::currency(),
            'fontWeights' => BarcodeFonts::weights(),
            // Lets the designer render each font option in its own face.
            'fontFaceCss' => BarcodeFonts::faceCss(null, false),
            'settings' => $settings,
            'version' => BarcodeTemplateConfiguration::templateVersion($configuration['templates'][$templateKey]),
            'previewUrl' => route('inventory::barcode::preview').'?template='.$templateKey,
            'printUrl' => route('inventory::barcode::print').'?template='.$templateKey,
            'productSearchUrl' => route('product::list'),
            'sampleProduct' => $sampleProduct,
        ]);
    }

    /**
     * One label as it will print. The print cart previews a row by passing its
     * `unit_id` (product unit rows), `price`, `weight` and dates; the designer
     * passes none, and then shows a sample weight (in weight mode) and sample
     * dates so the Qty and date lines can be placed.
     */
    public function preview(Request $request, $id = null)
    {
        $inventory = $id ? Inventory::with('product')->find($id) : null;
        $productUnit = $request->integer('unit_id') ? ProductUnit::with('product.unit')->find($request->integer('unit_id')) : null;

        $productId = $request->integer('product_id');
        $product = $productId ? Product::with('unit')->find($productId) : null;
        $product ??= $productUnit->product ?? $inventory?->product;

        if (! $product && ! $id) {
            $inventory = Inventory::with('product')->first();
            $product = $inventory?->product;
        }

        $product ??= Product::with('unit')->orderBy('name')->first();
        abort_unless($product !== null, 404);

        $barcode = $productUnit->barcode ?? ($inventory?->barcode ?: ($product->barcode ?: ''));
        $conversionFactor = $productUnit ? (float) $productUnit->conversion_factor : 1;
        $settings = BarcodeTemplateConfiguration::resolveSettings($request->query('template'))['settings'];
        $row = $this->proofRow($request, $settings);
        $company_name = Configuration::where('key', 'company_name')->value('value') ?? config('app.name');
        $company_logo = tenant_cache('logo', asset('assets/img/logo.svg'));
        $isPreview = true;

        return view('inventory.barcode', compact('settings', 'product', 'inventory', 'conversionFactor', 'barcode', 'row', 'company_name', 'company_logo', 'isPreview'));
    }

    /**
     * The row values a designer proof or test print renders with: whatever the
     * query passes, else a sample weight (in weight mode) and sample dates, so
     * the Qty and date lines show where they will print.
     *
     * @return array{price: ?float, weight: ?float, tax: ?float, mfg_date: ?string, exp_date: ?string}
     */
    private function proofRow(Request $request, array $settings): array
    {
        return BarcodeLabel::rowValues($settings, [
            'price' => $request->query('price'),
            'tax' => $request->query('tax'),
            'weight' => $request->has('weight') ? $request->query('weight') : (BarcodeLabel::usesWeight() ? 4.25 : null),
            'mfg_date' => $request->has('mfg_date') ? $request->query('mfg_date') : now()->toDateString(),
            'exp_date' => $request->has('exp_date') ? $request->query('exp_date') : now()->addDays(3)->toDateString(),
        ]);
    }

    public function saveConfigurationTemplate(Request $request, string $templateKey): JsonResponse
    {
        $configuration = BarcodeTemplateConfiguration::getConfiguration();
        abort_unless(isset($configuration['templates'][$templateKey]), 404);

        $validated = $request->validate([
            'templateName' => ['required', 'string', 'max:255'],
            'settings' => ['required', 'array'],
            'version' => ['nullable', 'string'],
        ]);

        // The type is fixed when the template is created: switching it would
        // leave the settings block describing a shape nothing can render.
        $type = BarcodeTemplateConfiguration::resolveType($configuration['templates'][$templateKey]['settings']);

        // A designer left open elsewhere (another tab, another PC, or loaded before a
        // Reset) holds an older copy. Refuse it and hand back the current template for
        // the page to show, instead of letting it undo newer settings.
        $current = $configuration['templates'][$templateKey];
        if (($validated['version'] ?? null) !== BarcodeTemplateConfiguration::templateVersion($current)) {
            return response()->json([
                'message' => 'This template was changed somewhere else, so the latest version is shown. Make your change again.',
                'type' => $type,
                'templateName' => $current['name'],
                'settings' => $current['settings'],
                'version' => BarcodeTemplateConfiguration::templateVersion($current),
            ], 409);
        }

        $configuration['templates'][$templateKey] = [
            'name' => trim($validated['templateName']),
            'type' => $type,
            'settings' => BarcodeTemplateConfiguration::normalizeSettings($validated['settings'], $type),
        ];

        BarcodeTemplateConfiguration::saveConfiguration($configuration);
        $saved = BarcodeTemplateConfiguration::getConfiguration()['templates'][$templateKey];

        return response()->json([
            'message' => 'Barcode template saved successfully',
            'type' => $type,
            'settings' => $saved['settings'],
            'version' => BarcodeTemplateConfiguration::templateVersion($saved),
        ]);
    }

    public function resetConfigurationTemplate(string $templateKey): JsonResponse
    {
        $configuration = BarcodeTemplateConfiguration::getConfiguration();
        abort_unless(isset($configuration['templates'][$templateKey]), 404);

        $type = BarcodeTemplateConfiguration::resolveType($configuration['templates'][$templateKey]['settings']);

        $configuration['templates'][$templateKey]['settings'] = BarcodeTemplateConfiguration::defaultSettings($type);
        BarcodeTemplateConfiguration::saveConfiguration($configuration);
        $saved = BarcodeTemplateConfiguration::getConfiguration()['templates'][$templateKey];

        return response()->json([
            'message' => 'Barcode template reset successfully',
            'type' => $type,
            'settings' => $saved['settings'],
            'version' => BarcodeTemplateConfiguration::templateVersion($saved),
        ]);
    }

    /**
     * Where the jewellery tag "Qty" line pulls its value from.
     */
    protected function qtySources(): array
    {
        return [
            'unit' => 'Unit quantity (1 Nos)',
            'stock' => 'Stock on hand',
            'custom' => 'Fixed text',
        ];
    }

    protected function barcodeTypes(): array
    {
        return [
            'C128' => 'Code 128',
            'C128A' => 'Code 128 A',
            'C128B' => 'Code 128 B',
            'C39' => 'Code 39',
            'C39+' => 'Code 39+',
            'C39E' => 'Code 39 Extended',
            'C39E+' => 'Code 39 Extended +',
            'C93' => 'Code 93',
            'PHARMA2T' => 'Pharmacode Two-Track',
            'CODABAR' => 'Codabar',
        ];
    }
}
