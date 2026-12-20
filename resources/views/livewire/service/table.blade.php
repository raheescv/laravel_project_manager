<div>
    <div class="card shadow-sm">
        <div class="card-header bg-light py-3">
            <div class="row mt-3 g-3 align-items-center">
                <div class="col-12 col-xl-auto d-flex flex-wrap gap-2 align-items-center">
                    @can('service.create')
                        <a class="btn btn-primary d-flex align-items-center shadow-sm" href="{{ route('service::create') }}">
                            <i class="fa fa-plus me-2"></i>
                            Add New Service
                        </a>
                    @endcan
                    <div class="btn-group shadow-sm">
                        @can('service.export')
                            <button class="btn btn-success btn-sm d-flex align-items-center" title="Export to Excel" data-bs-toggle="tooltip" wire:click="export()">
                                <i class="fa fa-file-excel-o me-md-1 fs-5"></i>
                                <span class="d-none d-md-inline">Export</span>
                            </button>
                        @endcan
                        @can('service.import')
                            <a class="btn btn-info btn-sm d-flex align-items-center text-white shadow-sm" title="Import Services" href="{{ route('service::import') }}">
                                <i class="fa fa-cloud-download me-md-1 fs-5"></i>
                                <span class="d-none d-md-inline">Import</span>
                            </a>
                        @endcan
                        @can('product offer.view')
                            <a class="btn btn-warning btn-sm d-flex align-items-center shadow-sm" title="Offer prices" data-bs-toggle="tooltip" href="{{ route('product::offer::index', ['type' => 'service']) }}">
                                <i class="fa fa-tags me-md-1 fs-5"></i>
                                <span class="d-none d-md-inline">Offers</span>
                            </a>
                        @endcan
                    </div>
                </div>

                <div class="col-12 col-xl">
                    <div class="svc-toolbar d-flex flex-wrap align-items-center justify-content-xl-end gap-2">
                        <div class="d-flex align-items-center gap-2">
                            <label class="form-label mb-0 text-muted small fw-semibold">Show:</label>
                            <select wire:model.live="limit" class="form-select form-select-sm border-secondary-subtle shadow-sm w-auto">
                                <option value="10">10</option>
                                <option value="20">20</option>
                                <option value="50">50</option>
                                <option value="100">100</option>
                                <option value="200">200</option>
                                <option value="500">500</option>
                                <option value="1000">1000</option>
                            </select>
                        </div>
                        <div>
                            <div class="svc-seg" role="group" aria-label="Variant grouping">
                                <button type="button" class="{{ $groupVariants ? 'on' : '' }}" wire:click="$set('groupVariants', true)" title="One row per service family">
                                    <i class="fa fa-th-large me-1"></i><span class="d-none d-sm-inline">Grouped</span>
                                </button>
                                <button type="button" class="{{ $groupVariants ? '' : 'on' }}" wire:click="$set('groupVariants', false)" title="Every variant on its own row">
                                    <i class="fa fa-list me-1"></i><span class="d-none d-sm-inline">Every variant</span>
                                </button>
                            </div>
                        </div>
                        <div>
                            <div class="dropdown">
                                <button class="btn btn-sm btn-outline-secondary d-flex align-items-center shadow-sm" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Visible columns">
                                    <i class="fa fa-columns"></i><span class="d-none d-sm-inline ms-1">Columns</span>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3">
                                    <li class="dropdown-header small text-uppercase" style="font-size: .65rem; letter-spacing: .04em;">Visible Columns</li>
                                    @foreach ($columnLabels as $column => $label)
                                        <li>
                                            <div class="form-check px-3 py-1 ms-2" onclick="event.stopPropagation()">
                                                <input class="form-check-input" type="checkbox" wire:model.live="columns.{{ $column }}" id="service_col_{{ $column }}">
                                                <label class="form-check-label small" for="service_col_{{ $column }}">{{ $label }}</label>
                                            </div>
                                        </li>
                                    @endforeach
                                    <li><hr class="dropdown-divider"></li>
                                    <li>
                                        <button class="dropdown-item small text-muted d-inline-flex align-items-center gap-2" wire:click="resetColumns">
                                            <i class="fa fa-undo"></i> Reset columns
                                        </button>
                                    </li>
                                </ul>
                            </div>
                        </div>
                        <div class="svc-search">
                            <div class="input-group input-group-sm">
                                <span class="input-group-text bg-white border-secondary-subtle">
                                    <i class="fa fa-search"></i>
                                </span>
                                <input type="text" wire:model.live="search" autofocus placeholder="Search services..." class="form-control form-control-sm border-secondary-subtle shadow-sm"
                                    autocomplete="off">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <hr class="my-3">
            <div class="col-lg-12">
                <div class="row g-3">
                    <div class="col-12 col-sm-6 col-lg-3" wire:ignore>
                        <label for="department_id" class="form-label fw-medium">
                            <i class="fa fa-building text-primary me-1 small"></i>
                            Department
                        </label>
                        {{ html()->select('department_id', [])->value('')->class('select-department_id-list border-secondary-subtle shadow-sm')->id('department_id')->placeholder('All Departments') }}
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3" wire:ignore>
                        <label for="main_category_id" class="form-label fw-medium">
                            <i class="fa fa-folder text-primary me-1 small"></i>
                            Main Category
                        </label>
                        {{ html()->select('main_category_id', [])->value('')->class('select-category_id-list border-secondary-subtle shadow-sm')->id('main_category_id')->placeholder('All Categories') }}
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3" wire:ignore>
                        <label for="sub_category_id" class="form-label fw-medium">
                            <i class="fa fa-folder-open text-primary me-1 small"></i>
                            Sub Category
                        </label>
                        {{ html()->select('sub_category_id', [])->value('')->class('select-category_id-list border-secondary-subtle shadow-sm')->id('sub_category_id')->placeholder('All Sub Categories') }}
                    </div>
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label for="status" class="form-label fw-medium">
                            <i class="fa fa-toggle-on text-primary me-1 small"></i>
                            Status
                        </label>
                        {{ html()->select('status', activeOrDisabled())->value('')->class('form-select border-secondary-subtle shadow-sm')->placeholder('All Status')->id('status')->attribute('wire:model.live', 'status') }}
                    </div>
                </div>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle border-bottom mb-0">
                    <thead class="bg-light text-muted">
                        <tr class="text-capitalize small">
                            <th class="fw-semibold py-2">
                                <div class="form-check ms-1">
                                    <input type="checkbox" wire:model.live="selectAll" class="form-check-input shadow-sm" id="selectAllCheckbox" />
                                    <label class="form-check-label" for="selectAllCheckbox">
                                        <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="id" label="#" />
                                    </label>
                                </div>
                            </th>
                            @if ($columns['department'] ?? true)
                                <th class="fw-semibold"> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="department_id" label="Department" /> </th>
                            @endif
                            @if ($columns['main_category'] ?? true)
                                <th class="fw-semibold"> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="main_category_id" label="Main Category" /> </th>
                            @endif
                            @if ($columns['sub_category'] ?? true)
                                <th class="fw-semibold"> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="sub_category_id" label="Sub Category" /> </th>
                            @endif
                            @if ($columns['code'] ?? true)
                                <th class="fw-semibold"> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="code" label="Code" /> </th>
                            @endif
                            @if ($columns['name'] ?? true)
                                <th class="fw-semibold"> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="name" label="Name" /> </th>
                            @endif
                            @if ($hasVariantData && ($columns['variants'] ?? true))
                                <th class="fw-semibold">Variants</th>
                            @endif
                            @if ($columns['name_arabic'] ?? true)
                                <th class="fw-semibold"> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="name_arabic" label="Arabic Name" /> </th>
                            @endif
                            @if ($columns['priority'] ?? true)
                                <th class="fw-semibold text-end"> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="priority" label="Priority" /> </th>
                            @endif
                            @if ($columns['mrp'] ?? true)
                                <th class="fw-semibold text-end"> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="mrp" label="Price" /> </th>
                            @endif
                            @if ($columns['time'] ?? true)
                                <th class="fw-semibold text-end"> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="time" label="Duration" /> </th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @php
                            $columnCount = 1 + collect(array_keys($columnLabels))->filter(fn ($column) => ($columns[$column] ?? true) && ($column !== 'variants' || $hasVariantData))->count();
                        @endphp
                        @foreach ($data as $item)
                            @php
                                $hasFamily = $groupVariants && ($item->variants_count ?? 0) > 0;
                                $isOpen = $hasFamily && in_array($item->id, $openFamilies, true);
                            @endphp
                            <tr wire:key="service-{{ $item->id }}">
                                <td>
                                    <div class="form-check ms-1">
                                        <input type="checkbox" value="{{ $item->id }}" wire:model.live="selected" class="form-check-input shadow-sm" id="checkbox{{ $item->id }}" />
                                        <label class="form-check-label" for="checkbox{{ $item->id }}">{{ $item->id }}</label>
                                    </div>
                                </td>
                                @if ($columns['department'] ?? true)
                                    <td><span class="badge bg-light text-dark"><i class="fa fa-building-o me-1 opacity-50"></i>{{ $item->department?->name ?: '-' }}</span></td>
                                @endif
                                @if ($columns['main_category'] ?? true)
                                    <td>
                                        @if ($item->mainCategory?->name)
                                            <i class="fa fa-folder me-1 text-warning opacity-75"></i>{{ $item->mainCategory->name }}
                                        @else
                                            -
                                        @endif
                                    </td>
                                @endif
                                @if ($columns['sub_category'] ?? true)
                                    <td>
                                        @if ($item->subCategory?->name)
                                            <i class="fa fa-folder-open-o me-1 text-muted opacity-75"></i>{{ $item->subCategory->name }}
                                        @else
                                            -
                                        @endif
                                    </td>
                                @endif
                                @if ($columns['code'] ?? true)
                                    <td><span class="badge bg-light text-dark border"><i class="fa fa-barcode me-1 opacity-50"></i>{{ $item->code }}</span></td>
                                @endif
                                @if ($columns['name'] ?? true)
                                    <td>
                                        <a href="{{ route('service::edit', $item->id) }}" class="text-decoration-none fw-medium text-primary">
                                            <i class="fa fa-wrench me-1"></i>{{ $groupVariants ? $item->name : $item->displayName() }}
                                        </a>
                                        @if ($hasFamily)
                                            <div class="mt-1">
                                                <button type="button" class="svc-fam-toggle" wire:click="toggleFamily({{ $item->id }})" aria-expanded="{{ $isOpen ? 'true' : 'false' }}" title="Show / hide the variants">
                                                    <i class="fa {{ $isOpen ? 'fa-chevron-down' : 'fa-chevron-right' }} me-1"></i>{{ $item->variants_count + 1 }} variants
                                                </button>
                                            </div>
                                        @endif
                                    </td>
                                @endif
                                @if ($hasVariantData && ($columns['variants'] ?? true))
                                    <td class="svc-variants">
                                        @php
                                            $variantValues = $rowVariants[$item->id];
                                        @endphp
                                        @if ($variantValues['designs'] || $variantValues['sizes'] || $variantValues['colours'])
                                            <div class="d-flex flex-wrap align-items-center gap-1">
                                                @foreach ($variantValues['designs'] as $design)
                                                    <span class="svc-chip" title="Design">{{ $design }}</span>
                                                @endforeach
                                                @foreach ($variantValues['sizes'] as $size)
                                                    <span class="svc-chip" title="Size">{{ $size }}</span>
                                                @endforeach
                                                @foreach ($variantValues['colours'] as $colour)
                                                    <span class="svc-chip" title="Colour">
                                                        <span class="svc-sw" style="background: {{ \App\Support\ProductColours::hexFor($colour, $colourPalette) }}"></span>{{ \App\Support\ProductColours::displayName($colour) }}
                                                    </span>
                                                @endforeach
                                            </div>
                                        @else
                                            <span class="text-muted">-</span>
                                        @endif
                                    </td>
                                @endif
                                @if ($columns['name_arabic'] ?? true)
                                    <td dir="rtl" class="text-muted">{{ $item->name_arabic }}</td>
                                @endif
                                @if ($columns['priority'] ?? true)
                                    <td class="text-end"><span class="badge bg-light text-dark border"><i class="fa fa-sort-numeric-asc me-1 opacity-50"></i>{{ $item->priority ?? 0 }}</span></td>
                                @endif
                                @if ($columns['mrp'] ?? true)
                                    <td class="text-end fw-medium"><i class="fa fa-dollar text-success me-1"></i>{{ currency($item->mrp) }}</td>
                                @endif
                                @if ($columns['time'] ?? true)
                                    <td class="text-end">
                                        <span class="badge bg-info text-white"><i class="fa fa-clock-o me-1"></i>{{ $item->time }} min</span>
                                    </td>
                                @endif
                            </tr>
                            @if ($isOpen)
                                <tr class="svc-fam-row" wire:key="service-family-{{ $item->id }}">
                                    <td colspan="{{ $columnCount }}">
                                        <div class="svc-fam-inner">
                                            <table class="table table-sm mb-0">
                                                <thead>
                                                    <tr>
                                                        <th>Variant</th>
                                                        <th>Code</th>
                                                        <th class="text-end">Duration</th>
                                                        <th class="text-end">Price</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach (collect([$item])->merge($item->variants) as $member)
                                                        <tr wire:key="service-family-{{ $item->id }}-{{ $member->id }}">
                                                            <td>
                                                                <a href="{{ route('service::edit', $member->id) }}" class="fw-semibold text-decoration-none">{{ $member->variantName() ?: $member->name }}</a>
                                                                @if ($member->id === $item->id)
                                                                    <span class="badge bg-primary-subtle text-primary-emphasis ms-1">Original</span>
                                                                @endif
                                                            </td>
                                                            <td>{{ $member->code ?: '—' }}</td>
                                                            <td class="text-end">{{ $member->time }} min</td>
                                                            <td class="text-end fw-semibold">{{ currency($member->mrp) }}</td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3 border-top">
                {{ $data->links() }}
            </div>
        </div>

        @if (count($selected))
            <div class="service-bulk-bar" role="toolbar" aria-label="Bulk actions for selected services">
                <div class="d-flex align-items-center gap-2 bg-dark text-white rounded-pill shadow-lg px-3 py-2">
                    <span class="badge bg-primary rounded-pill">{{ count($selected) }}</span>
                    <span class="small fw-semibold text-nowrap me-1 d-none d-sm-inline">selected</span>
                    <span class="vr opacity-25"></span>
                    @can('service.delete')
                        <button type="button" class="btn btn-sm btn-danger rounded-pill d-flex align-items-center" wire:click="delete()"
                            wire:confirm="Are you sure you want to delete the {{ count($selected) }} selected items?" wire:loading.attr="disabled">
                            <i class="fa fa-trash me-1"></i>
                            Delete
                        </button>
                    @endcan
                    @can('service.edit')
                        <div class="dropup">
                            <button type="button" class="btn btn-sm btn-light rounded-pill d-flex align-items-center dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"
                                wire:loading.attr="disabled">
                                <i class="fa fa-shopping-cart me-1"></i>
                                Sellable
                            </button>
                            <ul class="dropdown-menu shadow-lg">
                                <li>
                                    <a class="dropdown-item d-flex align-items-center" href="#" wire:click.prevent="updateSelling(true)">
                                        <i class="fa fa-check-circle me-2 text-success"></i>
                                        Mark as selling
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item d-flex align-items-center" href="#" wire:click.prevent="updateSelling(false)">
                                        <i class="fa fa-ban me-2 text-danger"></i>
                                        Mark as not selling
                                    </a>
                                </li>
                            </ul>
                        </div>
                        <div class="dropup">
                            <button type="button" class="btn btn-sm btn-light rounded-pill d-flex align-items-center dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false"
                                wire:loading.attr="disabled">
                                <i class="fa fa-star me-1"></i>
                                Favorite
                            </button>
                            <ul class="dropdown-menu shadow-lg">
                                <li>
                                    <a class="dropdown-item d-flex align-items-center" href="#" wire:click.prevent="updateFavorite(true)">
                                        <i class="fa fa-star me-2 text-warning"></i>
                                        Mark as favorite
                                    </a>
                                </li>
                                <li>
                                    <a class="dropdown-item d-flex align-items-center" href="#" wire:click.prevent="updateFavorite(false)">
                                        <i class="fa fa-star-o me-2 text-muted"></i>
                                        Remove from favorites
                                    </a>
                                </li>
                            </ul>
                        </div>
                    @endcan
                    <button type="button" class="btn btn-sm btn-link text-white-50 p-1 ms-1" title="Clear selection" aria-label="Clear selection" wire:click="clearSelection()">
                        <i class="fa fa-times"></i>
                    </button>
                </div>
            </div>
        @endif

        @push('styles')
            <style>
                .svc-search { flex: 1 1 220px; min-width: 200px; }
                @media (min-width: 1200px) { .svc-search { max-width: 340px; } }
                @media (max-width: 575.98px) { .svc-search { flex-basis: 100%; order: -1; } }
                .svc-seg { display: inline-flex; padding: 3px; border-radius: 10px; background: var(--bs-tertiary-bg); border: 1px solid var(--bs-border-color); }
                .svc-seg button { border: 0; background: transparent; padding: 3px 10px; border-radius: 7px; font-size: .76rem; font-weight: 500; color: var(--bs-secondary-color); white-space: nowrap; }
                .svc-seg button.on { background: var(--bs-body-bg); color: var(--bs-body-color); box-shadow: 0 1px 2px rgba(0, 0, 0, .12); }
                .svc-chip { display: inline-flex; align-items: center; gap: 4px; padding: 1px 8px; border-radius: 99px; font-size: .72rem; font-weight: 600; background: var(--bs-tertiary-bg); border: 1px solid var(--bs-border-color); color: var(--bs-body-color); white-space: nowrap; }
                .svc-sw { display: inline-block; width: 10px; height: 10px; border-radius: 50%; box-shadow: inset 0 0 0 1px rgba(0, 0, 0, .18); }
                [data-bs-theme="dark"] .svc-sw { box-shadow: inset 0 0 0 1px rgba(255, 255, 255, .35); }
                .svc-fam-toggle { border: 0; font-size: .68rem; font-weight: 600; padding: 2px 8px; border-radius: 99px; background: var(--bs-primary); color: #fff; }
                .svc-fam-row > td { background: var(--bs-tertiary-bg) !important; padding: 0; }
                .svc-fam-inner { border-inline-start: 3px solid var(--bs-primary); margin-inline-start: 12px; padding: 6px 12px 8px; }
                .svc-fam-inner th, .svc-fam-inner td { background: transparent !important; font-size: .78rem; }
                .svc-fam-inner th { font-size: .62rem; letter-spacing: .06em; text-transform: uppercase; color: var(--bs-secondary-color); font-weight: 600; }

                .service-bulk-bar {
                    position: fixed;
                    bottom: 1.5rem;
                    left: 50%;
                    transform: translateX(-50%);
                    z-index: 1060;
                    max-width: calc(100vw - 2rem);
                }

                @media (max-width: 767.98px) {
                    .service-bulk-bar {
                        left: 1rem;
                        right: 5.5rem;
                        transform: none;
                    }
                }
            </style>
        @endpush

        <!-- Floating action button for mobile -->
        <div class="position-fixed bottom-0 end-0 mb-4 me-4 d-md-none">
            <a href="{{ route('service::create') }}" class="btn btn-primary rounded-circle shadow btn-lg">
                <i class="fa fa-plus"></i>
            </a>
        </div>

        @push('scripts')
            <script>
                $(document).ready(function() {
                    // Initialize tooltips
                    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
                    tooltipTriggerList.map(function(tooltipTriggerEl) {
                        return new bootstrap.Tooltip(tooltipTriggerEl, {
                            boundary: document.body
                        });
                    });

                    $('#department_id').on('change', function(e) {
                        const value = $(this).val() || null;
                        @this.set('department_id', value);
                    });
                    $('#main_category_id').on('change', function(e) {
                        const value = $(this).val() || null;
                        @this.set('main_category_id', value);
                    });
                    $('#sub_category_id').on('change', function(e) {
                        const value = $(this).val() || null;
                        @this.set('sub_category_id', value);
                    });
                });
            </script>
        @endpush
    </div>
