<div class="py-3">
    <style>
        .image-gallery-item {
            transition: all 0.3s ease;
            cursor: pointer;
            overflow: hidden;
            border-radius: 8px;
            position: relative;
        }

        .image-gallery-item:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
        }

        .image-gallery-item .overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.4);
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0;
            transition: opacity 0.3s ease;
            z-index: 1;
        }

        .image-gallery-item:hover .overlay {
            opacity: 1;
        }

        .image-gallery-item .btn-actions {
            position: absolute;
            top: 10px;
            right: 10px;
            z-index: 2;
            display: flex;
            gap: 5px;
        }

        .image-gallery-item .badge-main {
            position: absolute;
            top: 10px;
            left: 10px;
            z-index: 2;
        }

        .ratio-1x1 {
            aspect-ratio: 1 / 1;
        }

        .object-fit-cover {
            object-fit: cover;
        }
    </style>

    @php
        $isProduct = $type === 'product';
        $isService = $type === 'service';
        $isFixedAsset = $type === 'asset';
        $entityTitle = $isFixedAsset ? 'Asset' : ucFirst($type);
        $entityNameLabel = $isService ? 'Service Name' : ($isFixedAsset ? 'Asset Name' : 'Product Name');
        $categoryLabel = $isFixedAsset ? 'Asset Group' : 'Main Category';
        $imageLabel = $isFixedAsset ? 'Asset Images' : 'Product Images';
    @endphp

    <form wire:submit="save">
        @if ($variantParent)
            <div class="alert alert-info d-flex flex-wrap align-items-center gap-2 mb-3">
                <i class="fa fa-sitemap"></i>
                <span>
                    This is <b>{{ \App\Models\Product::variantLabel($products['size'] ?? '', $products['color'] ?? '', $products['variant_value'] ?? '') }}</b>, a variant of
                    <a href="{{ route($type === 'service' ? 'service::edit' : 'product::edit', $variantParent['id']) }}" class="alert-link">{{ $variantParent['name'] }}</a>.
                    Name, category, brand, unit, tax and accounts come from {{ $variantParent['name'] }} and are changed there.
                </span>
            </div>
        @endif
        <div class="row mb-2">
            <div class="col-md-6">
                <div class="card h-100 shadow-sm">
                    <div class="card-header bg-white py-3">
                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <h5 class="card-title fw-bold mb-3">
                                    <i class="fa fa-tag fs-5 me-2 text-primary"></i>
                                    {{ $entityTitle }} Details
                                </h5>
                            </div>
                            @if ($isProduct)
                                <div>
                                    <div class="form-check form-switch">
                                        {{ html()->checkbox('is_selling')->value('')->class('form-check-input')->checked($products['is_selling'])->attribute('wire:model', 'products.is_selling') }}
                                        <label class="form-check-label ms-2 fw-medium" for="is_selling">Selling Product</label>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>

                    <div class="card-body p-4">
                        <div class="row g-3">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label for="name" class="form-label fw-medium">
                                        <i class="fa fa-tag text-primary me-1 small"></i>
                                        {{ $entityNameLabel }} <span class="text-danger">*</span>
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light border-primary-subtle">
                                            <i class="fa fa-pencil"></i>
                                        </span>
                                        {{ html()->input('name')->value('')->class('form-control border-primary-subtle shadow-sm')->required(true)->placeholder('Enter ' . strtolower($entityNameLabel))->id('name')->autofocus()->attribute('wire:model', 'products.name') }}
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label for="name_arabic" class="form-label fw-medium">
                                        <i class="fa fa-language text-primary me-1 small"></i>
                                        Arabic Name
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light border-secondary-subtle">
                                            <i class="fa fa-flag"></i>
                                        </span>
                                        {{ html()->input('name_arabic')->value('')->class('form-control shadow-sm')->attribute('dir', 'rtl')->placeholder('Enter arabic name')->id('name_arabic')->attribute('wire:model', 'products.name_arabic') }}
                                    </div>
                                </div>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-8">
                                    <label for="code" class="form-label fw-medium">
                                        <i class="fa fa-code text-primary me-1 small"></i>
                                        {{ $isFixedAsset ? 'Asset Code / Tag' : 'Code/UPC/EAN/ISBN/SKU' }}
                                    </label>
                                    <div class="input-group">
                                        <span class="input-group-text bg-light border-primary-subtle">
                                            <i class="fa fa-barcode"></i>
                                        </span>
                                        {{ html()->input('code')->value('')->class('form-control border-primary-subtle shadow-sm')->placeholder($isFixedAsset ? 'Enter asset code or tag number' : 'Enter product or service code')->id('code')->attribute('wire:model', 'products.code') }}
                                    </div>
                                    <div class="form-text">
                                        {{ $isFixedAsset ? 'Internal asset number, tag, or identification code.' : 'Internal item code, SKU, barcode-linked code, or another unique reference.' }}
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <label for="status" class="form-label fw-medium">
                                        <i class="fa fa-toggle-on text-primary me-1 small"></i>
                                        Status <span class="text-danger">*</span>
                                    </label>
                                    {{ html()->select('status', activeOrDisabled())->value('')->class('form-select border-primary-subtle shadow-sm')->placeholder('Select Status')->id('status')->attribute('wire:model', 'products.status') }}
                                </div>
                            </div>

                            <div class="row g-2">
                                <div class="col-md-4" wire:ignore>
                                    <label for="department_id" class="form-label fw-medium">
                                        <i class="fa fa-building text-primary me-1 small"></i>
                                        Department <span class="text-danger">*</span>
                                    </label>
                                    {{ html()->select('department_id', $departments)->value('')->class('select-department_id border-primary-subtle shadow-sm')->placeholder('Select department')->id('department_id') }}
                                </div>

                                <div class="col-md-4" wire:ignore>
                                    <label for="main_category_id" class="form-label fw-medium">
                                        <i class="fa fa-folder text-primary me-1 small"></i>
                                        {{ $categoryLabel }} <span class="text-danger">*</span>
                                    </label>
                                    {{ html()->select('main_category_id', [])->value('')->class('select-category_id-parent border-primary-subtle shadow-sm')->placeholder('Select ' . $categoryLabel)->id('main_category_id') }}
                                </div>

                                <div class="col-md-4" wire:ignore>
                                    <label for="sub_category_id" class="form-label fw-medium">
                                        <i class="fa fa-folder-open text-primary me-1 small"></i>
                                        Sub Category
                                    </label>
                                    {{ html()->select('sub_category_id', [])->value('')->class('select-category_id border-secondary-subtle shadow-sm')->placeholder('Select Sub Category')->id('sub_category_id') }}
                                </div>

                                <div class="col-md-4" wire:ignore @if ($isService) hidden @endif>
                                    <label for="unit_id" class="form-label fw-medium">
                                        <i class="fa fa-cube text-primary me-1 small"></i>
                                        {{ $isFixedAsset ? 'Unit' : 'Base Unit' }} <span class="text-danger">*</span>
                                    </label>
                                    {{ html()->select('unit_id', $units)->value('')->class('tomSelect border-primary-subtle shadow-sm')->placeholder('Select your unit')->id('unit_id')->attribute('wire:model', 'products.unit_id') }}
                                </div>
                                @if ($isProduct || $isService)
                                    <div class="col-md-4">
                                        <label for="priority" class="form-label fw-medium">
                                            <i class="fa fa-sort-numeric-desc text-primary me-1 small"></i>
                                            POS Priority
                                        </label>
                                        {{ html()->number('priority')->value('')->attribute('min', 0)->attribute('step', 1)->class('form-control border-secondary-subtle shadow-sm')->placeholder('0')->id('priority')->attribute('wire:model', 'products.priority')->attribute('title', 'POS listing order — see Settings → Sale → POS Product Order') }}
                                    </div>
                                @endif
                                @if ($isProduct || $isFixedAsset)
                                    <div class="col-md-4" wire:ignore>
                                        <label for="unit_id" class="form-label fw-medium">
                                            <i class="fa fa-cube text-primary me-1 small"></i>
                                            Brand
                                        </label>
                                        {{ html()->select('brand_id', $brands)->value('')->class('select-brand_id border-secondary-subtle shadow-sm')->placeholder('Select Brand')->id('brand_id') }}
                                    </div>
                                @endif
                                @if ($isProduct)
                                    <div class="col-md-4">
                                        <label for="unit_id" class="form-label fw-medium">
                                            <i class="fa fa-cube text-primary me-1 small"></i>
                                            Size
                                        </label>
                                        {{ html()->input('size')->value('')->class('form-control')->placeholder('Enter your size')->attribute('wire:model', 'products.size')->id('size') }}
                                    </div>
                                    <div class="col-md-4">
                                        <label for="size_category" class="form-label fw-medium">
                                            <i class="fa fa-child text-primary me-1 small"></i>
                                            Size Category
                                        </label>
                                        {{ html()->input('size_category')->value('')->class('form-control shadow-sm')->attribute('dir', 'rtl')->placeholder('Enter size category name')->id('size_category')->attribute('wire:model', 'products.size_category') }}
                                    </div>
                                    <div class="col-md-4">
                                        <label for="color" class="form-label fw-medium">
                                            <i class="fa fa-tint text-primary me-1 small"></i>
                                            Color
                                        </label>
                                        {{ html()->input('color')->value('')->class('form-control shadow-sm')->placeholder('Enter your color')->id('color')->attribute('wire:model', 'products.color') }}
                                    </div>
                                @endif
                                @if ($isProduct)
                                    <div class="col-12">
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label for="hsn_code" class="form-label fw-medium">
                                                    <i class="fa fa-file-code-o text-primary me-1 small"></i>
                                                    HSN Code
                                                </label>
                                                <div class="input-group">
                                                    <span class="input-group-text bg-light border-secondary-subtle">
                                                        <i class="fa fa-file-text-o"></i>
                                                    </span>
                                                    {{ html()->input('hsn_code')->value('')->class('form-control border-secondary-subtle shadow-sm')->placeholder('Enter your hsn code')->id('hsn_code')->attribute('wire:model', 'products.hsn_code') }}
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <label for="tax" class="form-label fw-medium">
                                                    <i class="fa fa-file-text text-primary me-1 small"></i>
                                                    Tax Rate
                                                </label>
                                                <div class="input-group">
                                                    {{ html()->number('tax')->value('')->attribute('step', 'any')->class('form-control border-secondary-subtle shadow-sm')->placeholder('Enter tax percentage')->id('tax')->attribute('wire:model', 'products.tax') }}
                                                    <span class="input-group-text bg-light border-secondary-subtle">
                                                        <i class="fa fa-calculator"></i>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @endif

                                @if ($isProduct)
                                    @if ($barcode_type == 'product_wise')
                                        <div class="col-12">
                                            <label for="barcode" class="form-label fw-medium">
                                                <i class="fa fa-barcode text-primary me-1 small"></i>
                                                Barcode <span class="text-danger">*</span>
                                            </label>
                                            <div class="input-group">
                                                <span class="input-group-text bg-light border-primary-subtle">
                                                    <i class="fa fa-qrcode"></i>
                                                </span>
                                                {{ html()->input('barcode_number')->value('')->class('form-control border-primary-subtle shadow-sm')->placeholder('Enter a unique barcode here')->attribute('wire:model', 'products.barcode_number') }}
                                            </div>
                                            <small class="text-muted mt-1 d-block">Enter a unique barcode identifier for this product</small>
                                        </div>
                                    @endif
                                @endif

                                <div class="col-12 mt-2">
                                    <label for="description" class="form-label fw-medium">
                                        <i class="fa fa-file-text-o text-primary me-1 small"></i>
                                        Description
                                    </label>
                                    {{ html()->textarea('description')->value('')->class('form-control border-secondary-subtle shadow-sm')->rows(3)->placeholder($isFixedAsset ? 'Enter asset description, usage notes, or identification details' : 'Enter product description')->id('description')->attribute('wire:model', 'products.description') }}
                                    <small class="text-muted mt-1 d-block">
                                        {{ $isFixedAsset ? 'Add any useful asset notes such as model details, condition, assignment context, or maintenance remarks.' : 'Add details about the product specifications, features, or any other relevant information.' }}
                                    </small>
                                </div>

                                <div class="col-12 mt-2">
                                    <label for="document_file" class="form-label fw-medium">
                                        <i class="fa fa-paperclip text-primary me-1 small"></i>
                                        {{ $isFixedAsset ? 'Asset Document' : 'Document File' }}
                                    </label>
                                    @if (isset($products['document_file']) && $products['document_file'])
                                        <div class="d-flex align-items-center gap-2 mb-2 p-2 bg-light rounded border">
                                            <i class="fa fa-file-o text-primary fs-5"></i>
                                            <div class="flex-grow-1 text-truncate">
                                                <span class="fw-medium small">{{ $products['document_file_name'] ?? 'Document' }}</span>
                                            </div>
                                            <a href="{{ $products['document_file'] }}" target="_blank" class="btn btn-sm btn-outline-primary"
                                                title="View">
                                                <i class="fa fa-eye"></i>
                                            </a>
                                            <a href="{{ $products['document_file'] }}" download class="btn btn-sm btn-outline-success"
                                                title="Download">
                                                <i class="fa fa-download"></i>
                                            </a>
                                            <button type="button" wire:click="removeDocument"
                                                wire:confirm="Are you sure you want to remove this document?" class="btn btn-sm btn-outline-danger"
                                                title="Remove">
                                                <i class="fa fa-trash"></i>
                                            </button>
                                        </div>
                                    @endif
                                    <input type="file" wire:model="document_file" id="document_file"
                                        class="form-control form-control-sm border-secondary-subtle shadow-sm"
                                        accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.zip,.rar">
                                    <small class="text-muted mt-1 d-block">
                                        <i class="fa fa-info-circle me-1"></i>
                                        Upload {{ $isFixedAsset ? 'an asset document' : 'a document file' }} (PDF, Word, Excel, PowerPoint, TXT, CSV,
                                        ZIP - Max 10MB)
                                    </small>
                                    @error('document_file')
                                        <span class="text-danger small">{{ $message }}</span>
                                    @enderror
                                    <div wire:loading wire:target="document_file" class="text-primary small mt-1">
                                        <i class="fa fa-spinner fa-spin me-1"></i> Uploading...
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card h-100 shadow-sm">
                    <div class="card-header bg-white py-3 border-bottom" id="second_header_area">
                        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                            <div class="d-flex align-items-center">
                                <div class="form-check form-switch">
                                    {{ html()->checkbox('is_favorite')->value('')->class('form-check-input')->checked($products['is_favorite'])->attribute('wire:model', 'products.is_favorite') }}
                                    <label class="form-check-label ms-2 fw-medium" for="is_favorite">
                                        <span class="text-primary">
                                            <i class="fa fa-star-o me-1"></i>Favorite
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="action-buttons">
                                <div class="d-flex flex-wrap gap-2 justify-content-end">
                                    @if (!isset($table_id))
                                        <button type="submit" class="btn btn-sm btn-success d-flex align-items-center gap-2 shadow-sm">
                                            <i class="fa fa-plus fs-5"></i> Save & Create New
                                        </button>
                                        <button type="button" wire:click="save(1)"
                                            class="btn btn-sm btn-primary d-flex align-items-center gap-2 shadow-sm">
                                            <i class="fa fa-save fs-5"></i> Save & Edit
                                        </button>
                                    @else
                                        @can('inventory.view')
                                            <a class="btn btn-sm btn-outline-primary d-flex align-items-center gap-2 shadow-sm"
                                                href="{{ route('inventory::product::view', $table_id) }}" target="_blank" rel="noopener">
                                                <i class="fa fa-eye fs-5"></i> View Product
                                            </a>
                                        @endcan
                                        @if ($isProduct)
                                            @can('product.create')
                                                <a class="btn btn-sm btn-info text-white d-flex align-items-center gap-2 shadow-sm"
                                                    href="{{ route('product::create') }}">
                                                    <i class="fa fa-file-o fs-5"></i> Create New
                                                </a>
                                            @endcan
                                            @can('product.edit')
                                                <button type="submit" class="btn btn-sm btn-success d-flex align-items-center gap-2 shadow-sm">
                                                    <i class="fa fa-save fs-5"></i> Save Changes
                                                </button>
                                            @endcan
                                        @elseif ($isFixedAsset)
                                            @can('asset.create')
                                                <a class="btn btn-sm btn-info text-white d-flex align-items-center gap-2 shadow-sm"
                                                    href="{{ route('asset::create') }}">
                                                    <i class="fa fa-file-o fs-5"></i> Create New
                                                </a>
                                            @endcan
                                            @can('asset.edit')
                                                <button type="submit" class="btn btn-sm btn-success d-flex align-items-center gap-2 shadow-sm">
                                                    <i class="fa fa-save fs-5"></i> Save Changes
                                                </button>
                                            @endcan
                                        @else
                                            @can('service.create')
                                                <a class="btn btn-sm btn-info text-white d-flex align-items-center gap-2 shadow-sm"
                                                    href="{{ route('service::create') }}">
                                                    <i class="fa fa-file-o fs-5"></i> Create New
                                                </a>
                                            @endcan
                                            @can('service.edit')
                                                <button type="submit" class="btn btn-sm btn-success d-flex align-items-center gap-2 shadow-sm">
                                                    <i class="fa fa-save fs-5"></i> Save Changes
                                                </button>
                                            @endcan
                                        @endif
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="card-body p-4">
                        @if (count($this->getErrorBag()->toArray()))
                            <div class="alert alert-danger d-flex align-items-center" role="alert"
                                @if (!$this->getErrorBag()->count()) hidden @endif>
                                <i class="fa fa-exclamation-circle fs-5 me-2"></i>
                                <div>
                                    <ol class="list-unstyled mb-0 ps-0">
                                        @foreach ($this->getErrorBag()->toArray() as $value)
                                            <li><i class="bi bi-exclamation-triangle me-1"></i>{{ $value[0] }}</li>
                                        @endforeach
                                    </ol>
                                </div>
                            </div>
                        @endif
                        <div class="row g-4">
                            @if ($isProduct)
                                <div class="col-md-6">
                                    <div class="card h-100 bg-light border-0 rounded-3">
                                        <div class="card-body p-3">
                                            <h6 class="card-subtitle mb-3 d-flex align-items-center">
                                                <span class="badge bg-primary p-2 me-2">
                                                    <i class="fa fa-cart-plus"></i>
                                                </span>
                                                Purchase Information
                                            </h6>
                                            <div class="mb-3">
                                                <label for="cost" class="form-label fw-medium">
                                                    <i class="fa fa-file-text-o text-primary me-1 small"></i>
                                                    Buying Price <span class="text-danger">*</span>
                                                </label>
                                                <div class="input-group">
                                                    <span class="input-group-text bg-white border-primary-subtle">
                                                        <i class="fa fa-dollar"></i>
                                                    </span>
                                                    {{ html()->number('cost')->value('')->attribute('step', 'any')->class('form-control border-primary-subtle shadow-sm')->required(true)->placeholder('Enter buying price')->attribute('wire:model', 'products.cost') }}
                                                </div>
                                            </div>
                                            <div class="row g-2 opacity-50" hidden>
                                                <div class="col-md-4">
                                                    <label for="name" class="form-label small">Without Tax</label>
                                                    <input id="_dm-inputCity" type="text" class="form-control form-control-sm">
                                                </div>
                                                <div class="col-md-3">
                                                    <label for="name" class="form-label small">Cost</label>
                                                    <input id="_dm-inputCity" type="text" class="form-control form-control-sm">
                                                </div>
                                                <div class="col-md-5">
                                                    <label for="name" class="form-label small">Tax Amount</label>
                                                    <input id="_dm-inputCity" type="text" class="form-control form-control-sm">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="card h-100 bg-light border-0 rounded-3">
                                        <div class="card-body p-3">
                                            <h6 class="card-subtitle mb-3 d-flex align-items-center">
                                                <span class="badge bg-success p-2 me-2">
                                                    <i class="fa fa-tags"></i>
                                                </span>
                                                Sales Information
                                            </h6>
                                            <div class="mb-3">
                                                <label for="mrp" class="form-label fw-medium">
                                                    <i class="fa fa-tag text-primary me-1 small"></i>
                                                    Selling Price <span class="text-danger">*</span>
                                                </label>
                                                <div class="input-group">
                                                    <span class="input-group-text bg-white border-primary-subtle">
                                                        <i class="fa fa-dollar"></i>
                                                    </span>
                                                    {{ html()->number('mrp')->value('')->attribute('step', 'any')->class('form-control border-primary-subtle shadow-sm')->required(true)->placeholder('Enter selling price')->attribute('wire:model', 'products.mrp') }}
                                                </div>
                                            </div>
                                            <div class="row g-2 opacity-50" hidden>
                                                <div class="col-md-4">
                                                    <label for="name" class="form-label small">Without Tax</label>
                                                    <input id="_dm-inputCity" type="text" class="form-control form-control-sm">
                                                </div>
                                                <div class="col-md-3">
                                                    <label for="name" class="form-label small">Profit </label>
                                                    <input id="_dm-inputCity" type="text" class="form-control form-control-sm">
                                                </div>
                                                <div class="col-md-5">
                                                    <label for="name" class="form-label small">Tax Amount</label>
                                                    <input id="_dm-inputCity" type="text" class="form-control form-control-sm">
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endif
                            @if ($isService)
                                <div class="col-md-6">
                                    <div class="card h-100 bg-light border-0 rounded-3">
                                        <div class="card-body p-3">
                                            <h6 class="card-subtitle mb-3 d-flex align-items-center">
                                                <span class="badge bg-primary p-2 me-2">
                                                    <i class="fa fa-money"></i>
                                                </span>
                                                Service Pricing
                                            </h6>
                                            <div class="mb-3">
                                                <label for="mrp" class="form-label fw-medium">
                                                    <i class="fa fa-tag text-primary me-1 small"></i>
                                                    Service Price <span class="text-danger">*</span>
                                                </label>
                                                <div class="input-group">
                                                    <span class="input-group-text bg-white border-primary-subtle">
                                                        <i class="fa fa-dollar"></i>
                                                    </span>
                                                    {{ html()->number('mrp')->value('')->attribute('step', 'any')->class('form-control border-primary-subtle shadow-sm')->required(true)->placeholder('Enter service price')->attribute('wire:model', 'products.mrp') }}
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <div class="card h-100 bg-light border-0 rounded-3">
                                        <div class="card-body p-3">
                                            <h6 class="card-subtitle mb-3 d-flex align-items-center">
                                                <span class="badge bg-info p-2 me-2 text-white">
                                                    <i class="fa fa-clock-o"></i>
                                                </span>
                                                Service Duration
                                            </h6>
                                            <div class="mb-3">
                                                <label for="time" class="form-label fw-medium">
                                                    <i class="fa fa-hourglass text-primary me-1 small"></i>
                                                    Time in Minutes
                                                </label>
                                                <div class="input-group">
                                                    {{ html()->number('time')->value('')->attribute('step', 'any')->class('form-control border-primary-subtle shadow-sm')->placeholder('Enter duration in minutes')->attribute('wire:model', 'products.time') }}
                                                    <span class="input-group-text bg-white border-primary-subtle">
                                                        <i class="fa fa-clock-o"></i>
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endif
                            @if ($isFixedAsset)
                                <div class="col-md-12">
                                    <div class="card h-100 bg-light border-0 rounded-3">
                                        <div class="card-body p-3">
                                            <h6 class="card-subtitle mb-3 d-flex align-items-center">
                                                <span class="badge bg-primary p-2 me-2">
                                                    <i class="fa fa-building-o"></i>
                                                </span>
                                                Asset Pricing
                                            </h6>
                                            <div class="row g-3">
                                                <div class="col-md-6">

                                                    <div class="mb-3">
                                                        <label for="cost" class="form-label fw-medium">
                                                            <i class="fa fa-file-text-o text-primary me-1 small"></i>
                                                            Purchase Cost <span class="text-danger">*</span>
                                                        </label>
                                                        <div class="input-group">
                                                            <span class="input-group-text bg-white border-primary-subtle">
                                                                <i class="fa fa-dollar"></i>
                                                            </span>
                                                            {{ html()->number('cost')->value('')->attribute('step', 'any')->class('form-control border-primary-subtle shadow-sm')->required(true)->placeholder('Enter purchase cost')->attribute('wire:model.live', 'products.cost') }}
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="mb-3">
                                                        <label for="mrp" class="form-label fw-medium">
                                                            <i class="fa fa-tag text-primary me-1 small"></i>
                                                            Selling Price
                                                        </label>
                                                        <div class="input-group">
                                                            <span class="input-group-text bg-white border-primary-subtle">
                                                                <i class="fa fa-dollar"></i>
                                                            </span>
                                                            {{ html()->number('mrp')->value('')->attribute('step', 'any')->class('form-control border-primary-subtle shadow-sm')->placeholder('Optional resale or disposal value')->attribute('wire:model', 'products.mrp') }}
                                                        </div>
                                                        <small class="text-muted mt-1 d-block">Optional. Use this if the asset may later be sold,
                                                            transferred, or disposed with a known value.</small>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endif
                            @if (!$isFixedAsset)
                                <div class="col-12">
                                    <div class="card bg-light border-0 rounded-3">
                                        <div class="card-body p-3">
                                            <h6 class="card-subtitle mb-3 d-flex align-items-center">
                                                <span class="badge bg-warning p-2 me-2 text-dark">
                                                    <i class="fa fa-book"></i>
                                                </span>
                                                Account Settings
                                            </h6>
                                            <div class="row g-3">
                                                <div class="col-md-6" wire:ignore>
                                                    <label for="expense_account_id" class="form-label fw-medium">
                                                        <i class="fa fa-credit-card text-primary me-1 small"></i>
                                                        Expense Account
                                                    </label>
                                                    {{ html()->select('expense_account_id', [])->value('')->class('select-account_id-list border-primary-subtle shadow-sm')->placeholder('Select expense account')->id('expense_account_id')->attribute('account_type', 'expense') }}
                                                </div>
                                                <div class="col-md-6" wire:ignore>
                                                    <label for="income_account_id" class="form-label fw-medium">
                                                        <i class="fa fa-bank text-success me-1 small"></i>
                                                        Income Account
                                                    </label>
                                                    {{ html()->select('income_account_id', [])->value('')->class('select-account_id-list border-primary-subtle shadow-sm')->placeholder('Select income account')->id('income_account_id')->attribute('account_type', 'income') }}
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endif
                            <div class="col-12">
                                <div class="card bg-light border-0 rounded-3 mt-2">
                                    <div class="card-body p-3">
                                        <h6 class="card-subtitle mb-3 d-flex align-items-center">
                                            <span class="badge bg-secondary p-2 me-2">
                                                <i class="fa fa-camera"></i>
                                            </span>
                                            {{ $imageLabel }}
                                        </h6>
                                        <div class="mb-2">
                                            <x-filepond::upload wire:model="images" multiple max-files="5"
                                                max-file-size="20MB"
                                                image-resize-target-width="1600"
                                                image-resize-mode="contain"
                                                image-resize-upscale="false"
                                                image-transform-output-quality="82"
                                                class="border border-dashed rounded-3" />
                                            <div class="text-muted small text-center mt-2">
                                                <i class="fa fa-info-circle me-1"></i>
                                                Upload up to 5 {{ strtolower($isFixedAsset ? 'asset' : 'product') }} images (JPG, PNG or GIF)
                                            </div>
                                        </div>
                                        @if (isset($table_id) && auth()->user()->can('product.ai image generation'))
                                            <div class="d-flex justify-content-end mt-2">
                                                <button type="button" class="btn btn-sm btn-outline-primary" wire:click="downloadImageWithAi"
                                                    wire:loading.attr="disabled" wire:target="downloadImageWithAi">
                                                    <span wire:loading.remove wire:target="downloadImageWithAi">
                                                        <i class="fa fa-magic me-1"></i>
                                                        Download Image With AI
                                                    </span>
                                                    <span wire:loading wire:target="downloadImageWithAi">
                                                        <i class="fa fa-spinner fa-spin me-1"></i>
                                                        Downloading...
                                                    </span>
                                                </button>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>
                            @if (!$isFixedAsset)
                                <div class="col-12">
                                    <div class="card bg-light border-0 rounded-3 mt-2">
                                        <div class="card-body p-3">
                                            <h6 class="card-subtitle mb-3 d-flex align-items-center">
                                                <span class="badge bg-primary p-2 me-2">
                                                    <i class="fa fa-globe"></i>
                                                </span>
                                                360° Product View
                                            </h6>
                                            <div class="mb-2">
                                                <x-filepond::upload wire:model="angles_360" multiple max-files="36"
                                                    max-file-size="20MB"
                                                    image-resize-target-width="1600"
                                                    image-resize-mode="contain"
                                                    image-resize-upscale="false"
                                                    image-transform-output-quality="82"
                                                    class="border border-dashed rounded-3" />
                                                <div class="text-muted small text-center mt-2">
                                                    <i class="fa fa-info-circle me-1"></i>
                                                    Upload multiple images for 360° view (up to 36 images, JPG, PNG, GIF, BMP, WEBP, SVG - Max 10MB
                                                    each)
                                                </div>
                                            </div>

                                            @if (count($angles_360) > 0)
                                                <div class="mt-3">
                                                    <h6 class="mb-2">Image Angles:</h6>
                                                    <div class="row">
                                                        @foreach ($angles_360 as $index => $image)
                                                            <div class="col-md-4 mb-2">
                                                                <div class="input-group input-group-sm">
                                                                    <span class="input-group-text">Image {{ $index + 1 }}</span>
                                                                    <input type="number" wire:model="degree.{{ $index }}"
                                                                        class="form-control" placeholder="Angle (0-359)" min="0"
                                                                        max="359">
                                                                    <span class="input-group-text">°</span>
                                                                </div>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            @endif

                                            @if ($product && $product->angleImages()->count() > 0)
                                                <div class="mt-3">
                                                    <div class="alert alert-info">
                                                        <h6 class="mb-2">
                                                            <i class="fa fa-check-circle me-2"></i>
                                                            Current 360° Images ({{ $product->angleImages()->count() }})
                                                        </h6>
                                                        <div class="row">
                                                            @foreach ($product->angleImages()->orderedByAngle()->get() as $image)
                                                                <div class="col-md-2 mb-2">
                                                                    <div class="text-center">
                                                                        <img src="{{ $image->path }}"
                                                                            alt="{{ $image->alt_text ?? '360° Image' }}" class="img-thumbnail"
                                                                            style="width: 60px; height: 60px; object-fit: cover;">
                                                                        <div class="small text-muted">{{ $image->degree }}°</div>
                                                                    </div>
                                                                </div>
                                                            @endforeach
                                                        </div>
                                                    </div>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="row g-4">
            <div class="col-12 mt-4">
                <div class="card shadow-sm">
                    <div class="accordion" id="_dm-openAccordion">
                        <div class="accordion-item border-0">
                            <div class="accordion-header bg-light rounded-top" id="_dm-openAccHeadingTwo">
                                <button class="accordion-button fw-bold text-primary" type="button" data-bs-toggle="collapse"
                                    data-bs-target="#_dm-openAccCollapseTwo" aria-expanded="false" aria-controls="_dm-openAccCollapseTwo">
                                    <i class="fa fa-edit fs-5 me-2"></i>
                                    Additional {{ $entityTitle }} Details
                                </button>
                            </div>
                            <div id="_dm-openAccCollapseTwo" class="accordion-collapse collapse show" aria-labelledby="_dm-openAccHeadingTwo">
                                <div class="accordion-body p-4">
                                    <div class="col-12">
                                        <div class="tab-base">
                                            <ul class="nav nav-tabs nav-tabs-bordered mb-3" role="tablist">
                                                @if (isset($table_id) && !$isFixedAsset)
                                                    <li class="nav-item" role="presentation">
                                                        <a
                                                            class="nav-link @if ($selectedTab == 'Prices') active show @endif d-flex align-items-center gap-2"
                                                            data-bs-toggle="tab" href="?tab=Prices" wire:click.prevent="tabSelect('Prices')" data-bs-target="#tabPrices"
                                                            role="tab" aria-controls="profile" aria-selected="false"
                                                            tabindex="-1">
                                                            <i class="fa fa-money text-success"></i>
                                                            Prices
                                                        </a>
                                                    </li>
                                                @endif
                                                @if ($isProduct || $isFixedAsset)
                                                    <li class="nav-item" role="presentation">
                                                        <a
                                                            class="nav-link @if ($selectedTab == 'Attributes') active @endif d-flex align-items-center gap-2"
                                                            data-bs-toggle="tab" href="?tab=Attributes" wire:click.prevent="tabSelect('Attributes')"
                                                            data-bs-target="#tabAttributes" role="tab" aria-controls="home"
                                                            aria-selected="true">
                                                            <i class="fa fa-table text-primary"></i>
                                                            {{ $isFixedAsset ? 'Asset Info' : 'Attributes' }}
                                                        </a>
                                                    </li>
                                                @endif
                                                @if ($isFixedAsset)
                                                    <li class="nav-item" role="presentation">
                                                        <a
                                                            class="nav-link @if ($selectedTab == 'Depreciation') active show @endif d-flex align-items-center gap-2"
                                                            data-bs-toggle="tab" href="?tab=Depreciation" wire:click.prevent="tabSelect('Depreciation')"
                                                            data-bs-target="#tabDepreciation" role="tab"
                                                            aria-controls="profile" aria-selected="false" tabindex="-1">
                                                            <i class="fa fa-line-chart text-success"></i>
                                                            Depreciation Settings
                                                        </a>
                                                    </li>
                                                    <li class="nav-item" role="presentation">
                                                        <a
                                                            class="nav-link @if ($selectedTab == 'Accounting') active show @endif d-flex align-items-center gap-2"
                                                            data-bs-toggle="tab" href="?tab=Accounting" wire:click.prevent="tabSelect('Accounting')"
                                                            data-bs-target="#tabAccounting" role="tab" aria-controls="profile"
                                                            aria-selected="false" tabindex="-1">
                                                            <i class="fa fa-book text-warning"></i>
                                                            Accounting
                                                        </a>
                                                    </li>
                                                @endif
                                                @if (isset($table_id) && in_array($type, ['product', 'service'], true))
                                                    <li class="nav-item" role="presentation">
                                                        <a
                                                            class="nav-link @if ($selectedTab == 'Variants') active show @endif d-flex align-items-center gap-2"
                                                            data-bs-toggle="tab" href="?tab=Variants" wire:click.prevent="tabSelect('Variants')" data-bs-target="#tabVariants"
                                                            role="tab" aria-selected="false" tabindex="-1">
                                                            <i class="fa fa-th text-primary"></i>
                                                            Variants
                                                            @if (($variantCount ?? 0) > 0)
                                                                <span class="badge rounded-pill bg-primary">{{ $variantCount }}</span>
                                                            @endif
                                                        </a>
                                                    </li>
                                                @endif
                                                @if (isset($table_id) && ! $isFixedAsset)
                                                    <li class="nav-item" role="presentation">
                                                        <a
                                                            class="nav-link @if ($selectedTab == 'Options') active show @endif d-flex align-items-center gap-2"
                                                            data-bs-toggle="tab" href="?tab=Options" wire:click.prevent="tabSelect('Options')" data-bs-target="#tabOptions"
                                                            role="tab" aria-selected="false" tabindex="-1">
                                                            <i class="fa fa-list-ul text-success"></i>
                                                            Options
                                                        </a>
                                                    </li>
                                                @endif
                                                @if ($type == 'product')
                                                    <li class="nav-item" role="presentation">
                                                        <a
                                                            class="nav-link @if ($selectedTab == 'Stock') active show @endif d-flex align-items-center gap-2"
                                                            data-bs-toggle="tab" href="?tab=Stock" wire:click.prevent="tabSelect('Stock')" data-bs-target="#tabStock"
                                                            role="tab" aria-controls="profile" aria-selected="false"
                                                            tabindex="-1">
                                                            <i class="fa fa-archive text-warning"></i>
                                                            Stock Details
                                                        </a>
                                                    </li>
                                                @endif
                                                @if ($type == 'product')
                                                    @if (isset($table_id))
                                                        <li class="nav-item" role="presentation">
                                                            <a
                                                                class="nav-link @if ($selectedTab == 'Uom') active show @endif d-flex align-items-center gap-2"
                                                                data-bs-toggle="tab" href="?tab=Uom" wire:click.prevent="tabSelect('Uom')" data-bs-target="#tabUom"
                                                                role="tab" aria-controls="profile" aria-selected="false"
                                                                tabindex="-1">
                                                                <i class="fa fa-cubes text-info"></i>
                                                                Unit of Measures
                                                            </a>
                                                        </li>
                                                    @endif
                                                @endif
                                                <li class="nav-item" role="presentation">
                                                    <a
                                                        class="nav-link @if ($selectedTab == 'Images') active show @endif d-flex align-items-center gap-2"
                                                        data-bs-toggle="tab" href="?tab=Images" wire:click.prevent="tabSelect('Images')" data-bs-target="#tabImages"
                                                        role="tab" aria-controls="profile" aria-selected="false"
                                                        tabindex="-1">
                                                        <i class="fa fa-picture-o text-danger"></i>
                                                        {{ $isFixedAsset ? 'Asset Photos' : 'Images' }}
                                                    </a>
                                                </li>
                                                @if (isset($table_id) && $type == 'product')
                                                    <li class="nav-item" role="presentation">
                                                        <a
                                                            class="nav-link @if ($selectedTab == 'Related') active show @endif d-flex align-items-center gap-2"
                                                            data-bs-toggle="tab" href="?tab=Related" wire:click.prevent="tabSelect('Related')" data-bs-target="#tabRelated"
                                                            role="tab" aria-controls="profile" aria-selected="false"
                                                            tabindex="-1">
                                                            <i class="fa fa-link text-info"></i>
                                                            Related Products
                                                        </a>
                                                    </li>
                                                    <li class="nav-item" role="presentation">
                                                        <a
                                                            class="nav-link @if ($selectedTab == 'RawMaterials') active show @endif d-flex align-items-center gap-2"
                                                            data-bs-toggle="tab" href="?tab=RawMaterials" wire:click.prevent="tabSelect('RawMaterials')" data-bs-target="#tabRawMaterials"
                                                            role="tab" aria-selected="false" tabindex="-1">
                                                            <i class="fa fa-cubes text-warning"></i>
                                                            Raw Materials
                                                        </a>
                                                    </li>
                                                @endif
                                                @if (isset($table_id) && auth()->user()->can('product.audit view'))
                                                    <li class="nav-item" role="presentation">
                                                        <a
                                                            class="nav-link @if ($selectedTab == 'Audit') active show @endif d-flex align-items-center gap-2"
                                                            data-bs-toggle="tab" href="?tab=Audit" wire:click.prevent="tabSelect('Audit')" data-bs-target="#tabAudit"
                                                            role="tab" aria-selected="false" tabindex="-1">
                                                            <i class="fa fa-history text-secondary"></i>
                                                            Audit
                                                        </a>
                                                    </li>
                                                @endif
                                            </ul>
                                            <div class="tab-content">
                                                @if (isset($table_id))
                                                    <div id="tabPrices" class="tab-pane fade @if ($selectedTab == 'Prices') active show @endif"
                                                        role="tabpanel">
                                                        <div class="row g-2">
                                                            <h5 class="card-title ">Prices </h5>
                                                            <div class="col-md-1">
                                                                <div class="d-flex flex-wrap justify-content-center">
                                                                    <button type="button" id="ProductPriceAdd"
                                                                        class="btn btn-primary hstack gap-2 align-self-center">
                                                                        <i class="fa fa-plus fs-5"></i>
                                                                        <span class="vr"></span>
                                                                        Add
                                                                    </button>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        <div class="card mb-3">
                                                            <div class="card-body">
                                                                <div class="table-responsive">
                                                                    <table class="table table-striped">
                                                                        <thead>
                                                                            <tr>
                                                                                <th>Type</th>
                                                                                <th>Start Date</th>
                                                                                <th>End Date</th>
                                                                                <th class="text-end">Amount</th>
                                                                                <th>Status</th>
                                                                                <th>Action</th>
                                                                            </tr>
                                                                        </thead>
                                                                        <tbody>
                                                                            @foreach ($products['prices'] as $item)
                                                                                <tr>
                                                                                    <td>{{ priceTypes()[$item['price_type']] }}</td>
                                                                                    <td>{{ systemDate($item['start_date']) }}</td>
                                                                                    <td>{{ systemDate($item['end_date']) }}</td>
                                                                                    <td class="text-end">{{ currency($item['amount']) }}</td>
                                                                                    <td>{{ ucFirst($item['status']) }}</td>
                                                                                    <td>
                                                                                        <i table_id="{{ $item['id'] }}"
                                                                                            class="fa fa-pencil fs-5 me-2 pointer product_price_edit"></i>
                                                                                        <i wire:confirm="Are You sure?"
                                                                                            wire:click="priceDelete({{ $item['id'] }})"
                                                                                            class="fa fa-trash fs-5 me-2 pointer delete"></i>
                                                                                    </td>
                                                                                </tr>
                                                                            @endforeach
                                                                        </tbody>
                                                                    </table>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endif
                                                @if ($isProduct)
                                                    <div id="tabAttributes"
                                                        class="tab-pane fade @if ($selectedTab == 'Attributes') active show @endif"
                                                        role="tabpanel">
                                                        <div class="row g-3 ">
                                                            <h5 class="card-title ">Attributes</h5>
                                                            <div class="col-md-4">
                                                                <label for="pattern" class="form-label">Pattern</label>
                                                                {{ html()->input('pattern')->value('')->class('form-control')->placeholder('Enter your pattern')->attribute('wire:model', 'products.pattern') }}
                                                            </div>
                                                            <div class="col-md-4">
                                                                <label for="model" class="form-label">Model</label>
                                                                {{ html()->input('model')->value('')->class('form-control')->placeholder('Enter your model')->attribute('wire:model', 'products.model') }}
                                                            </div>
                                                            <div class="col-md-4">
                                                                <label for="part_no" class="form-label">Part No</label>
                                                                {{ html()->input('part_no')->value('')->class('form-control')->placeholder('Enter your part no')->attribute('wire:model', 'products.part_no') }}
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endif
                                                @if ($isFixedAsset)
                                                    <div id="tabAttributes"
                                                        class="tab-pane fade @if ($selectedTab == 'Attributes') active show @endif"
                                                        role="tabpanel">
                                                        <div class="row g-3">
                                                            <div class="col-12">
                                                                <div class="alert alert-light border">
                                                                    <div class="fw-semibold text-dark">Asset Info</div>
                                                                    <div class="small text-muted">Keep these identification and purchase details
                                                                        complete so the asset register, import flow, and future audit history stay
                                                                        easy to follow.</div>
                                                                </div>
                                                            </div>
                                                            <div class="col-md-4">
                                                                <label for="item_no" class="form-label fw-medium">Item No</label>
                                                                {{ html()->input('item_no')->value('')->class('form-control')->placeholder('Enter item number')->attribute('wire:model', 'products.item_no') }}
                                                                <small class="text-muted mt-1 d-block">Use the manufacturer item number, plate
                                                                    number, or internal reference if available.</small>
                                                            </div>
                                                            <div class="col-md-4">
                                                                <label for="color" class="form-label fw-medium">Color</label>
                                                                {{ html()->input('color')->value('')->class('form-control')->placeholder('Enter color')->attribute('wire:model', 'products.color') }}
                                                                <small class="text-muted mt-1 d-block">Helpful for quickly identifying vehicles,
                                                                    equipment, furniture, or devices.</small>
                                                            </div>
                                                            <div class="col-md-4">
                                                                <label for="supplier_name" class="form-label fw-medium">Supplier Name</label>
                                                                {{ html()->input('supplier_name')->value('')->class('form-control')->placeholder('Enter supplier name')->attribute('wire:model', 'products.supplier_name') }}
                                                                <small class="text-muted mt-1 d-block">Enter the vendor or supplier the asset was
                                                                    purchased from.</small>
                                                            </div>
                                                            <div class="col-md-4">
                                                                <label for="location" class="form-label fw-medium">Location</label>
                                                                {{ html()->input('location')->value('')->class('form-control')->placeholder('Enter location')->attribute('wire:model', 'products.location') }}
                                                                <small class="text-muted mt-1 d-block">Example: Head Office, Site A, Warehouse Rack
                                                                    2, Room 304.</small>
                                                            </div>
                                                            <div class="col-md-4">
                                                                <label for="purchase_date" class="form-label fw-medium">Purchase Date <span
                                                                        class="text-danger">*</span></label>
                                                                {{ html()->date('purchase_date')->value('')->class('form-control')->attribute('wire:model', 'products.purchase_date') }}
                                                                <small class="text-muted mt-1 d-block">This starts the asset timeline and is used for
                                                                    depreciation scheduling.</small>
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endif
                                                @if ($isFixedAsset)
                                                    <div id="tabDepreciation"
                                                        class="tab-pane fade @if ($selectedTab == 'Depreciation') active show @endif"
                                                        role="tabpanel">
                                                        @php($depreciationPreview = $this->depreciationPreview)
                                                        <div class="row g-3">
                                                            <div class="col-12">
                                                                <div class="alert alert-light border">
                                                                    <div class="fw-semibold text-dark">Depreciation Settings</div>
                                                                    <div class="small text-muted">The amount below is auto-calculated from purchase
                                                                        cost, useful life, and depreciation method. Saving the asset will regenerate
                                                                        the future depreciation schedule.</div>
                                                                </div>
                                                            </div>
                                                            <div class="col-md-4">
                                                                <label for="duration" class="form-label fw-medium">Duration <span
                                                                        class="text-danger">*</span></label>
                                                                {{ html()->number('duration')->value('')->attribute('step', 'any')->class('form-control')->placeholder('Enter duration')->attribute('wire:model.live', 'products.duration') }}
                                                                <small class="text-muted mt-1 d-block">Enter how long the asset should be depreciated
                                                                    for.</small>
                                                            </div>
                                                            <div class="col-md-4">
                                                                <label for="duration_period" class="form-label fw-medium">Duration Period <span
                                                                        class="text-danger">*</span></label>
                                                                {{ html()->select('duration_period', ['days' => 'Days', 'months' => 'Months', 'years' => 'Years'])->value('')->class('form-select')->attribute('wire:model.live', 'products.duration_period') }}
                                                                <small class="text-muted mt-1 d-block">Choose whether the duration is counted in
                                                                    days, months, or years.</small>
                                                            </div>
                                                            <div class="col-md-4">
                                                                <label for="depreciation_method" class="form-label fw-medium">Method <span
                                                                        class="text-danger">*</span></label>
                                                                {{ html()->select('depreciation_method', ['straight_line' => 'Straight Line', 'declining_balance' => 'Declining Balance'])->value('')->class('form-select')->attribute('wire:model.live', 'products.depreciation_method') }}
                                                                <small class="text-muted mt-1 d-block">Straight line gives a fixed amount. Declining
                                                                    balance starts higher and reduces over time.</small>
                                                            </div>
                                                            @if (($products['depreciation_method'] ?? 'straight_line') === 'declining_balance')
                                                                <div class="col-md-4">
                                                                    <label for="declining_factor" class="form-label fw-medium">Declining
                                                                        Factor</label>
                                                                    {{ html()->number('declining_factor')->value('')->attribute('step', 'any')->class('form-control')->placeholder('2.00')->attribute('wire:model.live', 'products.declining_factor') }}
                                                                    <small class="text-muted mt-1 d-block">2.00 means double declining
                                                                        balance.</small>
                                                                </div>
                                                            @endif
                                                            <div class="col-md-4">
                                                                <label for="prorata_date" class="form-label fw-medium">Prorata Date</label>
                                                                {{ html()->date('prorata_date')->value('')->class('form-control')->attribute('wire:model', 'products.prorata_date') }}
                                                                <small class="text-muted mt-1 d-block">Optional. Use this when depreciation should
                                                                    start from a date different from the purchase date.</small>
                                                            </div>
                                                            <div class="col-md-4">
                                                                <label for="depreciation_amount"
                                                                    class="form-label fw-medium">{{ $depreciationPreview['amount_label'] }}</label>
                                                                {{ html()->number('depreciation_amount')->value('')->attribute('step', 'any')->class('form-control bg-light')->attribute('wire:model', 'products.depreciation_amount')->attribute('readonly', true) }}
                                                                <small
                                                                    class="text-muted mt-1 d-block">{{ $depreciationPreview['detail'] ?? 'Auto-calculated from purchase cost, duration, and method.' }}</small>
                                                            </div>
                                                            <div class="col-12">
                                                                <div class="alert alert-light border mb-0">
                                                                    <div class="fw-semibold text-dark">{{ $depreciationPreview['title'] }}</div>
                                                                    @if ($depreciationPreview['formula'])
                                                                        <div class="small text-primary mt-1">{{ $depreciationPreview['formula'] }}
                                                                        </div>
                                                                    @endif
                                                                    @if ($depreciationPreview['detail'])
                                                                        <div class="small text-muted mt-1">{{ $depreciationPreview['detail'] }}
                                                                        </div>
                                                                    @endif
                                                                </div>
                                                            </div>
                                                            @php($depreciationTimeline = $this->depreciationTimeline)
                                                            @if (count($depreciationTimeline))
                                                                <div class="col-12">
                                                                    <div class="card border shadow-sm">
                                                                        <div
                                                                            class="card-header bg-light d-flex justify-content-between align-items-center">
                                                                            <div>
                                                                                <div class="fw-semibold text-dark">Depreciation Timeline Preview</div>
                                                                                <div class="small text-muted">Projected schedule based on the current
                                                                                    settings. Saving the asset will regenerate the actual schedule.</div>
                                                                            </div>
                                                                            <span
                                                                                class="badge bg-primary-subtle text-primary border border-primary-subtle">{{ count($depreciationTimeline) }}
                                                                                periods</span>
                                                                        </div>
                                                                        <div class="table-responsive" style="max-height: 320px;">
                                                                            <table class="table table-sm table-striped mb-0 align-middle">
                                                                                <thead class="table-light sticky-top">
                                                                                    <tr>
                                                                                        <th class="text-center">#</th>
                                                                                        <th>Date</th>
                                                                                        <th class="text-end">Opening</th>
                                                                                        <th class="text-end">Depreciation</th>
                                                                                        <th class="text-end">Accumulated</th>
                                                                                        <th class="text-end">Closing</th>
                                                                                    </tr>
                                                                                </thead>
                                                                                <tbody>
                                                                                    @foreach ($depreciationTimeline as $row)
                                                                                        <tr>
                                                                                            <td class="text-center">{{ $row['period_no'] }}</td>
                                                                                            <td>{{ systemDate($row['schedule_date']) }}</td>
                                                                                            <td class="text-end">{{ currency($row['opening_book_value']) }}
                                                                                            </td>
                                                                                            <td class="text-end text-success">
                                                                                                {{ currency($row['depreciation_amount']) }}</td>
                                                                                            <td class="text-end">
                                                                                                {{ currency($row['accumulated_depreciation']) }}</td>
                                                                                            <td class="text-end fw-semibold">
                                                                                                {{ currency($row['closing_book_value']) }}</td>
                                                                                        </tr>
                                                                                    @endforeach
                                                                                </tbody>
                                                                            </table>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            @else
                                                                <div class="col-12">
                                                                    <div class="alert alert-warning small mb-0">
                                                                        Enter purchase cost, duration, and purchase/prorata date to preview the
                                                                        depreciation timeline.
                                                                    </div>
                                                                </div>
                                                            @endif
                                                        </div>
                                                    </div>
                                                @endif
                                                @if ($isFixedAsset)
                                                    <div id="tabAccounting"
                                                        class="tab-pane fade @if ($selectedTab == 'Accounting') active show @endif"
                                                        role="tabpanel">
                                                        <div class="row g-3">
                                                            <div class="col-12">
                                                                <div class="alert alert-light border">
                                                                    <div class="fw-semibold text-dark">Accounting Mapping</div>
                                                                    <div class="small text-muted">These accounts are required so asset capitalization
                                                                        and periodic depreciation can post to the correct general ledger accounts
                                                                        automatically.</div>
                                                                </div>
                                                            </div>
                                                            <div class="col-md-4" wire:ignore>
                                                                <label for="asset_account_id" class="form-label fw-medium">Asset Account <span
                                                                        class="text-danger">*</span></label>
                                                                {{ html()->select('asset_account_id', [])->value('')->class('select-account_id-list border-primary-subtle shadow-sm')->placeholder('Select fixed asset account')->id('asset_account_id') }}
                                                                <small class="text-muted mt-1 d-block">This is the balance sheet account that holds
                                                                    the capitalized asset cost.</small>
                                                            </div>
                                                            <div class="col-md-4" wire:ignore>
                                                                <label for="accumulated_depreciation_account_id"
                                                                    class="form-label fw-medium">Accumulated Depreciation Account <span
                                                                        class="text-danger">*</span></label>
                                                                {{ html()->select('accumulated_depreciation_account_id', [])->value('')->class('select-account_id-list border-primary-subtle shadow-sm')->placeholder('Select accumulated depreciation account')->id('accumulated_depreciation_account_id')->attribute('account_type', 'asset') }}
                                                                <small class="text-muted mt-1 d-block">This contra asset account stores the total
                                                                    depreciation posted over the asset life.</small>
                                                            </div>
                                                            <div class="col-md-4" wire:ignore>
                                                                <label for="depreciation_expense_account_id"
                                                                    class="form-label fw-medium">Depreciation Expense Account <span
                                                                        class="text-danger">*</span></label>
                                                                {{ html()->select('depreciation_expense_account_id', [])->value('')->class('select-account_id-list border-primary-subtle shadow-sm')->placeholder('Select depreciation expense account')->id('depreciation_expense_account_id')->attribute('account_type', 'expense') }}
                                                                <small class="text-muted mt-1 d-block">Each posted depreciation entry will debit this
                                                                    expense account.</small>
                                                            </div>
                                                            <div class="col-12">
                                                                <div class="alert alert-warning mb-0">
                                                                    <div class="fw-semibold">Important</div>
                                                                    <div class="small mb-0">If any of these mappings are missing, automatic
                                                                        depreciation posting cannot complete safely.</div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endif
                                                @if ($type == 'product')
                                                    <div id="tabStock" class="tab-pane fade @if ($selectedTab == 'Stock') active show @endif"
                                                        role="tabpanel">
                                                        <div class="row g-3 ">
                                                            <h5 class="card-title ">Stock details</h5>
                                                            <div class="col-md-4">
                                                                <label for="min_stock" class="form-label">Min Stock</label>
                                                                {{ html()->number('min_stock')->value('')->attribute('step', 'any')->class('form-control number')->placeholder('Enter your min stock')->attribute('wire:model', 'products.min_stock') }}
                                                            </div>
                                                            <div class="col-md-4">
                                                                <label for="max_stock" class="form-label">Max Stock</label>
                                                                {{ html()->number('max_stock')->value('')->attribute('step', 'any')->class('form-control number')->placeholder('Enter your max stock')->attribute('wire:model', 'products.max_stock') }}
                                                            </div>
                                                            <div class="col-md-4">
                                                                <label for="location" class="form-label">Location</label>
                                                                {{ html()->input('location')->value('')->class('form-control')->placeholder('Enter location')->attribute('wire:model', 'products.location') }}
                                                            </div>
                                                            <div class="col-md-4">
                                                                <label for="reorder_level" class="form-label">Reorder Level</label>
                                                                {{ html()->input('reorder_level')->value('')->class('form-control')->placeholder('Enter reorder level')->attribute('wire:model', 'products.reorder_level') }}
                                                            </div>
                                                            <div class="col-md-4">
                                                                <label for="plu" class="form-label">PLU</label>
                                                                {{ html()->input('plu')->value('')->class('form-control')->placeholder('Enter plu')->attribute('wire:model', 'products.plu') }}
                                                            </div>
                                                            <div class="col-md-4">
                                                                @if (!isset($table_id))
                                                                    <label for="opening_stock" class="form-label">Opening Stock (Optional)</label>
                                                                    {{ html()->number('opening_stock')->value('')->attribute('step', 'any')->class('form-control number')->placeholder('Enter opening stock')->attribute('wire:model', 'products.opening_stock') }}
                                                                    <small class="text-muted">Applied once when creating this product.</small>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endif
                                                @if ($type == 'product')
                                                    @if (isset($table_id))
                                                        <div id="tabUom"
                                                            class="tab-pane fade @if ($selectedTab == 'Uom') active show @endif"
                                                            role="tabpanel">
                                                            <div class="row g-2">
                                                                <h5 class="card-title ">Unit of Measures </h5>
                                                                <div class="col-md-1">
                                                                    <div class="mt-4 d-flex flex-wrap justify-content-center">
                                                                        <button type="button" id="ProductUnitAdd"
                                                                            class="btn btn-primary hstack gap-2 align-self-center">
                                                                            <i class="fa fa-plus fs-5"></i>
                                                                            <span class="vr"></span>
                                                                            Add
                                                                        </button>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                            <div class="card mb-3">
                                                                <div class="card-body">
                                                                    <div class="table-responsive">
                                                                        <table class="table table-striped">
                                                                            <thead>
                                                                                <tr>
                                                                                    <th>Convert To (1 ({{ $products['unit']['name'] }}) base unit = ?
                                                                                        Sub unit)</th>
                                                                                    <th class="text-end">Conversion Factor</th>
                                                                                    <th class="text-end">Buying Price</th>
                                                                                    <th class="text-end">Selling Price</th>
                                                                                    <th>Barcode </th>
                                                                                    <th>Action</th>
                                                                                </tr>
                                                                            </thead>
                                                                            <tbody>
                                                                                @foreach ($products['units'] as $item)
                                                                                    <tr>
                                                                                        <td>{{ $item['sub_unit']['name'] }}</td>
                                                                                        <td class="text-end">{{ $item['conversion_factor'] }}</td>
                                                                                        <td class="text-end">
                                                                                            {{ currency($products['cost'] * $item['conversion_factor']) }}
                                                                                        </td>
                                                                                        <td class="text-end">
                                                                                            {{ currency($products['mrp'] * $item['conversion_factor']) }}
                                                                                        </td>
                                                                                        <td>{{ $item['barcode'] }}</td>
                                                                                        <td>
                                                                                            <i table_id="{{ $item['id'] }}"
                                                                                                class="fa fa-pencil fs-5 me-2 pointer product_unit_edit"></i>
                                                                                            <i wire:confirm="Are You sure?"
                                                                                                wire:click="unitDelete({{ $item['id'] }})"
                                                                                                class="fa fa-trash fs-5 me-2 pointer delete"></i>
                                                                                        </td>
                                                                                    </tr>
                                                                                @endforeach
                                                                            </tbody>
                                                                        </table>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    @endif
                                                @endif
                                                <div id="tabImages" class="tab-pane fade @if ($selectedTab == 'Images') active show @endif"
                                                    role="tabpanel">
                                                    <div class="p-3">
                                                        <div class="row g-3">
                                                            @foreach ($products['images'] as $index => $item)
                                                                <div class="col-6 col-md-4 col-xl-3" wire:key="image-{{ $item['id'] ?? $index }}">
                                                                    <div class="image-gallery-item card border-0 shadow-sm h-100">
                                                                        @if (($products['thumbnail'] ?? null) == $item['path'])
                                                                            <div class="badge-main">
                                                                                <span class="badge bg-success shadow-sm">
                                                                                    <i class="fa fa-check-circle me-1"></i>Default
                                                                                </span>
                                                                            </div>
                                                                        @endif

                                                                        <div class="btn-actions">
                                                                            @if (($products['thumbnail'] ?? null) != $item['path'])
                                                                                <button type="button"
                                                                                    wire:click="defaultImage('{{ $item['path'] }}')"
                                                                                    class="btn btn-sm btn-light border shadow-sm text-warning"
                                                                                    title="Set as Default">
                                                                                    <i class="fa fa-star"></i>
                                                                                </button>
                                                                            @endif
                                                                            <button type="button" wire:click="deleteImage('{{ $item['id'] }}')"
                                                                                wire:confirm="Are you sure you want to delete this image?"
                                                                                class="btn btn-sm btn-light border shadow-sm text-danger"
                                                                                title="Delete Image">
                                                                                <i class="fa fa-trash"></i>
                                                                            </button>
                                                                        </div>

                                                                        <div class="ratio ratio-1x1 bg-light rounded"
                                                                            wire:click="setPreview('{{ $item['path'] }}')">
                                                                            <img class="object-fit-cover w-100 h-100 rounded"
                                                                                src="{{ $item['path'] }}"
                                                                                alt="{{ $isFixedAsset ? 'Asset Photo' : 'Product Image' }}"
                                                                                loading="lazy">
                                                                            <div class="overlay rounded">
                                                                                <i class="fa fa-search-plus text-white fs-3"></i>
                                                                                <span class="text-white ms-2 fw-medium">Preview</span>
                                                                            </div>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            @endforeach
                                                        </div>

                                                        @if (empty($products['images']))
                                                            <div class="text-center py-5">
                                                                <i class="fa fa-image fs-1 text-muted opacity-25 mb-3"></i>
                                                                <p class="text-muted">No
                                                                    {{ strtolower($isFixedAsset ? 'asset photos' : 'images') }} found yet.</p>
                                                            </div>
                                                        @endif
                                                    </div>
                                                </div>
                                                @if (isset($table_id) && $type == 'product')
                                                    <div id="tabRelated"
                                                        class="tab-pane fade @if ($selectedTab == 'Related') active show @endif"
                                                        role="tabpanel">
                                                        <div class="row g-2">
                                                            <h5 class="card-title">Related Products (Same Code:
                                                                <code>{{ $products['code'] ?? '-' }}</code>)
                                                            </h5>
                                                        </div>
                                                        @if (count($relatedProducts) > 0)
                                                            <div class="card mb-3">
                                                                <div class="card-body">
                                                                    <div class="table-responsive">
                                                                        <table class="table table-striped">
                                                                            <thead>
                                                                                <tr>
                                                                                    <th>ID</th>
                                                                                    <th>Name</th>
                                                                                    <th>Department</th>
                                                                                    <th>Category</th>
                                                                                    <th>Brand</th>
                                                                                    <th>Size</th>
                                                                                    <th>Barcode</th>
                                                                                    <th class="text-end">Cost</th>
                                                                                    <th class="text-end">Price</th>
                                                                                    <th>Status</th>
                                                                                </tr>
                                                                            </thead>
                                                                            <tbody>
                                                                                @foreach ($relatedProducts as $item)
                                                                                    <tr>
                                                                                        <td>
                                                                                            <span
                                                                                                class="badge bg-secondary rounded-pill">{{ $item['id'] }}</span>
                                                                                        </td>
                                                                                        <td>
                                                                                            <a href="{{ route('product::edit', $item['id']) }}"
                                                                                                class="text-decoration-none fw-semibold link-primary">
                                                                                                {{ $item['name'] }}
                                                                                            </a>
                                                                                        </td>
                                                                                        <td>
                                                                                            <span
                                                                                                class="fw-medium text-primary">{{ $item['department']['name'] ?? '-' }}</span>
                                                                                        </td>
                                                                                        <td>
                                                                                            <span
                                                                                                class="text-secondary">{{ $item['main_category']['name'] ?? '-' }}</span>
                                                                                        </td>
                                                                                        <td>
                                                                                            @if (isset($item['brand']['name']))
                                                                                                <span
                                                                                                    class="badge bg-info bg-opacity-10 text-info border border-info-subtle">{{ $item['brand']['name'] }}</span>
                                                                                            @else
                                                                                                <span class="text-muted">-</span>
                                                                                            @endif
                                                                                        </td>
                                                                                        <td>
                                                                                            <span
                                                                                                class="badge bg-light text-dark border border-secondary-subtle">{{ $item['size'] ?? '-' }}</span>
                                                                                        </td>
                                                                                        <td>
                                                                                            @if (isset($item['barcode']) && $item['barcode'])
                                                                                                <code
                                                                                                    class="bg-light rounded px-2 py-1 small">{{ $item['barcode'] }}</code>
                                                                                            @else
                                                                                                <span class="text-muted">-</span>
                                                                                            @endif
                                                                                        </td>
                                                                                        <td class="text-end fw-semibold">
                                                                                            <span
                                                                                                class="text-success">{{ currency($item['cost'] ?? 0) }}</span>
                                                                                        </td>
                                                                                        <td class="text-end fw-bold">
                                                                                            <span
                                                                                                class="text-dark">{{ currency($item['mrp'] ?? 0) }}</span>
                                                                                        </td>
                                                                                        <td>
                                                                                            <span
                                                                                                class="badge bg-{{ $item['status'] == 'active' ? 'success' : 'secondary' }}">{{ ucFirst($item['status'] ?? 'active') }}</span>
                                                                                        </td>
                                                                                    </tr>
                                                                                @endforeach
                                                                            </tbody>
                                                                        </table>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        @else
                                                            <div class="alert alert-info">
                                                                <i class="fa fa-info-circle me-2"></i>
                                                                No related products found with the same code.
                                                            </div>
                                                        @endif
                                                    </div>
                                                @endif
                                                @if (isset($table_id) && $type == 'product')
                                                    <div id="tabRawMaterials"
                                                        class="tab-pane fade @if ($selectedTab == 'RawMaterials') active show @endif"
                                                        role="tabpanel">
                                                        @livewire('product.raw-materials', ['product_id' => $table_id], key('raw-materials-' . $table_id))
                                                    </div>
                                                @endif
                                                @if (isset($table_id) && in_array($type, ['product', 'service'], true))
                                                    <div id="tabVariants"
                                                        class="tab-pane fade @if ($selectedTab == 'Variants') active show @endif"
                                                        role="tabpanel">
                                                        @livewire('product.variants', ['product_id' => $table_id], key('variants-' . $table_id))
                                                    </div>
                                                @endif
                                                @if (isset($table_id) && ! $isFixedAsset)
                                                    <div id="tabOptions"
                                                        class="tab-pane fade @if ($selectedTab == 'Options') active show @endif"
                                                        role="tabpanel">
                                                        @livewire('product.options', ['product_id' => $table_id], key('options-' . $table_id))
                                                    </div>
                                                @endif
                                                @if (isset($table_id) && auth()->user()->can('product.audit view'))
                                                    <div id="tabAudit"
                                                        class="tab-pane fade @if ($selectedTab == 'Audit') active show @endif"
                                                        role="tabpanel">
                                                        @livewire('product.audit', ['product_id' => $table_id], key('product-audit-' . $table_id))
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>

    @if ($previewImage)
        <div class="modal fade show d-block" style="background: rgba(0,0,0,0.85); z-index: 9999;" tabindex="-1" role="dialog">
            <div class="modal-dialog modal-dialog-centered modal-xl" role="document">
                <div class="modal-content bg-transparent border-0 shadow-none">
                    <div class="position-absolute top-0 end-0 m-2 m-md-4" style="z-index: 10000;">
                        <button type="button" class="btn btn-light rounded-circle p-2 shadow" wire:click="closePreview" aria-label="Close">
                            <i class="fa fa-times fs-4"></i>
                        </button>
                    </div>
                    <div class="modal-body p-0 text-center" wire:click="closePreview">
                        <img src="{{ $previewImage }}" class="img-fluid rounded shadow-lg mx-auto d-block"
                            style="max-height: 92vh; width: auto; transition: transform 0.3s;" alt="Preview" onclick="event.stopPropagation()">
                    </div>
                </div>
            </div>
        </div>
    @endif
    @push('scripts')
        @filepondScripts
        <script>
            $(document).ready(function() {
                $('#unit_id').on('change', function(e) {
                    const value = $(this).val() || null;
                    @this.set('products.unit_id', value);
                    document.querySelector('#brand_id')?.tomselect?.open();
                });
                $('#department_id').on('change', function(e) {
                    const value = $(this).val() || null;
                    @this.set('products.department_id', value);
                    document.querySelector('#main_category_id').tomselect.open();
                });
                $('#brand_id').on('change', function(e) {
                    const value = $(this).val() || null;
                    @this.set('products.brand_id', value);
                    $("#size").select();
                });

                $('#expense_account_id').on('change', function() {
                    @this.set('products.expense_account_id', $(this).val() || null);
                });
                $('#income_account_id').on('change', function() {
                    @this.set('products.income_account_id', $(this).val() || null);
                });
                $('#asset_account_id').on('change', function() {
                    @this.set('products.asset_account_id', $(this).val() || null);
                });
                $('#accumulated_depreciation_account_id').on('change', function() {
                    @this.set('products.accumulated_depreciation_account_id', $(this).val() || null);
                });
                $('#depreciation_expense_account_id').on('change', function() {
                    @this.set('products.depreciation_expense_account_id', $(this).val() || null);
                });
                $('#main_category_id').on('change', function(e) {
                    const value = $(this).val() || null;
                    @this.set('products.main_category_id', value);
                    document.querySelector('#sub_category_id').tomselect.open();
                });
                $('#sub_category_id').on('change', function(e) {
                    const value = $(this).val() || null;
                    @this.set('products.sub_category_id', value);
                    $("#hsn_code").select();
                });
            });
            window.addEventListener('SelectDropDownValues', event => {
                var product = event.detail[0];

                var unitElement = document.querySelector('#unit_id');
                if (unitElement && unitElement.tomselect) {
                    try {
                        var tomSelectInstance = unitElement.tomselect;
                        if (product['unit_id']) {
                            tomSelectInstance.addItem(product['unit_id']);
                        } else {
                            tomSelectInstance.clear();
                        }
                    } catch (error) {
                        console.warn('Error handling unit_id:', error);
                    }
                }

                var brandElement = document.querySelector('#brand_id');
                if (brandElement && brandElement.tomselect) {
                    try {
                        var tomSelectInstance = brandElement.tomselect;
                        if (product['brand_id']) {
                            if (product['brand']) {
                                var preselectedData = {
                                    id: product['brand']['id'],
                                    name: product['brand']['name'],
                                };
                                tomSelectInstance.addOption(preselectedData);
                            }
                            tomSelectInstance.addItem(product['brand_id']);
                        } else {
                            tomSelectInstance.clear();
                        }
                    } catch (error) {
                        console.warn('Error handling brand_id:', error);
                    }
                }
                var departmentElement = document.querySelector('#department_id');
                if (departmentElement && departmentElement.tomselect) {
                    try {
                        var tomSelectInstance = departmentElement.tomselect;
                        if (product['department_id']) {
                            if (product['department']) {
                                var preselectedData = {
                                    id: product['department']['id'],
                                    name: product['department']['name'],
                                };
                                tomSelectInstance.addOption(preselectedData);
                            }
                            tomSelectInstance.addItem(product['department_id']);
                        } else {
                            tomSelectInstance.clear();
                        }
                    } catch (error) {
                        console.warn('Error handling department_id:', error);
                    }
                }

                var mainCategoryElement = document.querySelector('#main_category_id');
                if (mainCategoryElement && mainCategoryElement.tomselect) {
                    try {
                        var tomSelectInstance = mainCategoryElement.tomselect;
                        if (product['main_category_id']) {
                            if (product['main_category']) {
                                var preselectedData = {
                                    id: product['main_category']['id'],
                                    name: product['main_category']['name'],
                                };
                                tomSelectInstance.addOption(preselectedData);
                            }
                            tomSelectInstance.addItem(product['main_category_id']);
                        } else {
                            tomSelectInstance.clear();
                        }
                    } catch (error) {
                        console.warn('Error handling main_category_id:', error);
                    }
                }

                var subCategoryElement = document.querySelector('#sub_category_id');
                if (subCategoryElement && subCategoryElement.tomselect) {
                    try {
                        var tomSelectInstance = subCategoryElement.tomselect;
                        if (product['sub_category_id']) {
                            if (product['sub_category']) {
                                var preselectedData = {
                                    id: product['sub_category']['id'],
                                    name: product['sub_category']['name'],
                                };
                                tomSelectInstance.addOption(preselectedData);
                            }
                            tomSelectInstance.addItem(product['sub_category_id']);
                        } else {
                            tomSelectInstance.clear();
                        }
                    } catch (error) {
                        console.warn('Error handling sub_category_id:', error);
                    }
                }
                var expenseAccountEl = document.querySelector('#expense_account_id');
                if (expenseAccountEl && expenseAccountEl.tomselect) {
                    try {
                        var ts = expenseAccountEl.tomselect;
                        if (product['expense_account_id'] && product['expense_account']) {
                            ts.addOption({
                                id: product['expense_account']['id'],
                                name: product['expense_account']['name']
                            });
                            ts.addItem(product['expense_account_id']);
                        } else {
                            ts.clear();
                        }
                    } catch (error) {
                        console.warn('Error handling expense_account_id:', error);
                    }
                }

                var incomeAccountEl = document.querySelector('#income_account_id');
                if (incomeAccountEl && incomeAccountEl.tomselect) {
                    try {
                        var ts = incomeAccountEl.tomselect;
                        if (product['income_account_id'] && product['income_account']) {
                            ts.addOption({
                                id: product['income_account']['id'],
                                name: product['income_account']['name']
                            });
                            ts.addItem(product['income_account_id']);
                        } else {
                            ts.clear();
                        }
                    } catch (error) {
                        console.warn('Error handling income_account_id:', error);
                    }
                }
                var assetAccountEl = document.querySelector('#asset_account_id');
                if (assetAccountEl && assetAccountEl.tomselect) {
                    try {
                        var ts = assetAccountEl.tomselect;
                        if (product['asset_account_id'] && product['asset_account']) {
                            ts.addOption({
                                id: product['asset_account']['id'],
                                name: product['asset_account']['name']
                            });
                            ts.addItem(product['asset_account_id']);
                        } else {
                            ts.clear();
                        }
                    } catch (error) {
                        console.warn('Error handling asset_account_id:', error);
                    }
                }

                var accumulatedDepreciationEl = document.querySelector('#accumulated_depreciation_account_id');
                if (accumulatedDepreciationEl && accumulatedDepreciationEl.tomselect) {
                    try {
                        var ts = accumulatedDepreciationEl.tomselect;
                        if (product['accumulated_depreciation_account_id'] && product['accumulated_depreciation_account']) {
                            ts.addOption({
                                id: product['accumulated_depreciation_account']['id'],
                                name: product['accumulated_depreciation_account']['name']
                            });
                            ts.addItem(product['accumulated_depreciation_account_id']);
                        } else {
                            ts.clear();
                        }
                    } catch (error) {
                        console.warn('Error handling accumulated_depreciation_account_id:', error);
                    }
                }

                var depreciationExpenseEl = document.querySelector('#depreciation_expense_account_id');
                if (depreciationExpenseEl && depreciationExpenseEl.tomselect) {
                    try {
                        var ts = depreciationExpenseEl.tomselect;
                        if (product['depreciation_expense_account_id'] && product['depreciation_expense_account']) {
                            ts.addOption({
                                id: product['depreciation_expense_account']['id'],
                                name: product['depreciation_expense_account']['name']
                            });
                            ts.addItem(product['depreciation_expense_account_id']);
                        } else {
                            ts.clear();
                        }
                    } catch (error) {
                        console.warn('Error handling depreciation_expense_account_id:', error);
                    }
                }

                $('#name').select();
            });

            $('#ProductUnitAdd').click(function() {
                Livewire.dispatch("Product-Units-Create-Component");
            });
            $(document).on('click', '.product_unit_edit', function() {
                Livewire.dispatch("Product-Units-Update-Component", {
                    id: $(this).attr('table_id')
                });
            });

            $('#ProductPriceAdd').click(function() {
                Livewire.dispatch("Product-Prices-Create-Component");
            });
            $(document).on('click', '.product_price_edit', function() {
                Livewire.dispatch("Product-Prices-Update-Component", {
                    id: $(this).attr('table_id')
                });
            });
        </script>
        <script>
            document.getElementById("name").addEventListener("keyup", function() {
                const text = this.value;

                if (!text) {
                    document.getElementById("name_arabic").value = "";
                    @this.set('products.name_arabic', '');
                    return;
                }
                // Free Google Translate API
                fetch(`https://translate.googleapis.com/translate_a/single?client=gtx&sl=en&tl=ar&dt=t&q=${encodeURI(text)}`)
                    .then(res => res.json())
                    .then(data => {
                        const translated = data[0][0][0];
                        document.getElementById("name_arabic").value = translated;
                        @this.set('products.name_arabic', translated); // Update Livewire
                    })
                    .catch(err => console.error("Translation error:", err));
            });
        </script>
    @endpush
</div>
