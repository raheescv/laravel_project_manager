<?php

namespace App\Livewire\Service;

use App\Exports\Templates\ServiceImportTemplate;
use App\Jobs\Product\ImportServiceJob;
use App\Models\Category;
use App\Models\Department;
use App\Models\Product;
use App\Models\Unit;
use App\Support\VariantSetup;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\HeadingRowImport;

class Import extends Component
{
    use WithFileUploads;

    public $file;

    public $step = 1;

    public $headers = [];

    public $mappings = [];

    public $previewData = [];

    public $filePath;

    public $duplicateStrategy = 'skip'; // skip | update

    // Available fields for mapping
    public $availableFields = [
        'name' => 'Service Name English(*)',
        'name_arabic' => 'Service Name Arabic (*)',
        'code' => 'Service Code (SKU)',
        'cost' => 'Price',
        'price' => 'Price (alternative)',
        'department' => 'Department (Name)',
        'main_category' => 'Main Category (Name)',
        'sub_category' => 'Sub Category (Name)',
        'hsn_code' => 'HSN Code',
        'description' => 'Description',
        'is_favorite' => 'Is Favorite (1/0)',
        'home_service' => 'Home Service Price',
        'time' => 'Time (for home service)',
        'status' => 'Status (active/inactive)',
        'design' => 'Design (first variant layer)',
        'size' => 'Size',
    ];

    /** The variant columns take the layer names of Settings → Variant Setup ("Hair Length"…). */
    public function mount(): void
    {
        $setup = VariantSetup::current();
        $this->availableFields['design'] = $setup['option'].' (first variant layer)';
        $this->availableFields['size'] = $setup['size_option'] === Product::DEFAULT_SIZE_OPTION ? 'Size' : $setup['size_option'].' (size column)';
    }

    /**
     * Allowed Excel header variants per internal field (normalized for comparison).
     * Used for accurate mapping so e.g. "name" does not match "arabic_name".
     */
    private function getHeaderAliases(): array
    {
        $layerColumns = VariantSetup::importColumns();

        return [
            'name' => ['name', 'servicename', 'servicenameenglish', 'service name', 'service name english'],
            'name_arabic' => ['name_arabic', 'namearabic', 'arabicname', 'servicenamearabic', 'service name arabic', 'arabic name', 'name arabic'],
            'code' => ['code', 'sku', 'servicecode', 'service code'],
            'cost' => ['cost', 'price', 'buyingprice', 'buying price'],
            'price' => ['price', 'cost', 'sellingprice', 'selling price'],
            'department' => ['department', 'department_id', 'departmentid'],
            'main_category' => ['main_category', 'maincategory', 'main category', 'main_category_id', 'maincategoryid'],
            'sub_category' => ['sub_category', 'subcategory', 'sub category', 'sub_category_id', 'subcategoryid'],
            'hsn_code' => ['hsn_code', 'hsncode', 'hsn code'],
            'description' => ['description'],
            'is_favorite' => ['is_favorite', 'isfavorite', 'is favorite'],
            'home_service' => ['home_service', 'homeservice', 'home service'],
            'time' => ['time'],
            'status' => ['status', 'active', 'inactive'],
            'design' => array_values(array_unique(['design', 'variant', 'variant_value', ...$layerColumns['design']])),
            'size' => array_values(array_unique(['size', ...$layerColumns['size']])),
        ];
    }

    private function normalizeHeader(string $value): string
    {
        return strtolower(str_replace(['_', ' ', '-'], '', $value));
    }

    public function updatedFile()
    {
        $this->validate([
            'file' => 'required|file|mimes:csv,xlsx,xls|max:10240',
        ]);

        $this->filePath = $this->file->store('temp-imports', 'public');

        // Load headers
        $headings = (new HeadingRowImport())->toArray(Storage::disk('public')->path($this->filePath));
        $this->headers = $headings[0][0] ?? [];

        $aliases = $this->getHeaderAliases();

        // Auto-map only when header exactly matches an allowed alias for that field
        foreach ($this->availableFields as $field => $label) {
            $allowed = $aliases[$field] ?? [$this->normalizeHeader($field)];
            $normalizedAllowed = array_map(fn ($a) => $this->normalizeHeader($a), $allowed);
            foreach ($this->headers as $header) {
                $normalizedHeader = $this->normalizeHeader($header);
                if (in_array($normalizedHeader, $normalizedAllowed, true)) {
                    $this->mappings[$field] = $header;
                    break;
                }
            }
        }

        $this->step = 2;
        $this->loadPreview();
    }

    public function loadPreview()
    {
        $rows = Excel::toArray(new \stdClass(), Storage::disk('public')->path($this->filePath));
        $this->previewData = array_slice($rows[0], 1, 10); // Skip header and get 10 rows
    }

    public function goToStep($step)
    {
        $this->step = $step;
    }

    public function sample()
    {
        return Excel::download(new ServiceImportTemplate(), 'service_import_template.xlsx');
    }

    public function save()
    {
        abort_unless(auth()->user()?->can('service.import'), 403);
        $this->validate([
            'mappings.name' => 'required',
        ], [
            'mappings.name.required' => 'The Service Name field must be mapped.',
        ]);

        $totalRows = count(Excel::toArray(new \stdClass(), Storage::disk('public')->path($this->filePath))[0]) - 1;

        ImportServiceJob::dispatch(Auth::id(), $this->filePath, session('branch_id'), session('tenant_id'), $this->mappings, $this->duplicateStrategy);

        $this->dispatch('success', ['message' => 'Import started in background']);
        $this->step = 4;
    }

    public function render()
    {
        return view('livewire.service.import', [
            'units' => Unit::pluck('name', 'id'),
            'departments' => Department::pluck('name', 'id'),
            'categories' => Category::whereNull('parent_id')->pluck('name', 'id'),
            'entityLabel' => 'Service',
            'progressType' => 'Service',
            'redirectRoute' => route('service::index'),
        ]);
    }
}
