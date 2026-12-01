<div>
    <div class="card-header -4 mb-3">
        <div class="row">
            <div class="col-md-6 d-flex gap-1 align-items-center mb-3">
                @can('category.create')
                    <button class="btn btn-primary hstack gap-2 align-self-center" id="CategoryAdd">
                        <i class="demo-psi-add fs-5"></i>
                        <span class="vr"></span>
                        Add New
                    </button>
                @endcan
                <div class="btn-group">
                    @can('category.export')
                        <button class="btn btn-icon btn-outline-light" wire:click="export()"><i class="demo-pli-file-excel fs-5"></i></button>
                    @endcan
                    @can('category.delete')
                        <button class="btn btn-icon btn-outline-light" wire:click="delete()" wire:confirm="Are you sure you want to delete the selected items?">
                            <i class="demo-pli-recycling fs-5"></i>
                        </button>
                    @endcan
                </div>
            </div>
            <div class="col-md-6 d-flex gap-1 align-items-center justify-content-md-end mb-3">
                <div class="form-group">
                    <select wire:model.live="limit" class="form-control">
                        <option value="10">10</option>
                        <option value="20">20</option>
                        <option value="50">50</option>
                        <option value="100">100</option>
                        <option value="200">200</option>
                        <option value="500">500</option>
                        <option value="1000">1000</option>
                    </select>
                </div>
                <div class="form-group">
                    <input type="text" wire:model.live="search" autofocus placeholder="Search..." class="form-control" autocomplete="off">
                </div>
                <div class="btn-group">
                    @can('category.import')
                        <button class="btn btn-icon btn-outline-light" data-bs-toggle="modal" data-bs-target="#CategoryImportModal">
                            <i class="demo-pli-download-from-cloud fs-5"></i>
                        </button>
                    @endcan
                </div>
            </div>
        </div>
    </div>
    <div class="card-header">
        <div class="row">
            <div class="col-md-4" wire:ignore>
                <h4> <label for="parent_id">Parent</label> </h4>
                {{ html()->select('parent_id', [])->value('')->class('select-category_id-list')->id('parent_id')->placeholder('All') }}
            </div>
        </div>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped">
                <thead>
                    <tr>
                        <th>
                            <input type="checkbox" wire:model.live="selectAll" />
                            <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="id" label="ID" />
                        </th>
                        <th width="60">Image</th>
                        <th width='25%'> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="parent_id" label="parent" /> </th>
                        <th width='25%'> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="name" label="name" /> </th>
                        <th> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="sale_visibility_flag" label="Sale Visibility" /> </th>
                        <th> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="online_visibility_flag" label="Online Visibility" /> </th>
                        <th width="10%">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($data as $item)
                        <tr>
                            <td>
                                <input type="checkbox" value="{{ $item->id }}" wire:model.live="selected" />
                                {{ $item->id }}
                            </td>
                            <td>
                                <div class="border rounded-3 bg-body-tertiary d-flex align-items-center justify-content-center overflow-hidden" style="width: 42px; height: 42px;">
                                    @if ($item->image_path)
                                        <img src="{{ asset('storage/' . $item->image_path) }}" alt="{{ $item->name }}" class="w-100 h-100" style="object-fit: cover;">
                                    @else
                                        <i class="fa fa-picture-o text-muted"></i>
                                    @endif
                                </div>
                            </td>
                            <td>{{ $item->parent?->name }}</td>
                            <td>{{ $item->name }}</td>
                            <td>
                                @if($item->sale_visibility_flag ?? true)
                                    <span class="badge bg-success">
                                        <i class="fa fa-eye me-1"></i>
                                        Visible
                                    </span>
                                @else
                                    <span class="badge bg-secondary">
                                        <i class="fa fa-eye-slash me-1"></i>
                                        Hidden
                                    </span>
                                @endif
                            </td>
                            <td>
                                @if($item->online_visibility_flag ?? true)
                                    <span class="badge bg-info">
                                        <i class="fa fa-globe me-1"></i>
                                        Visible
                                    </span>
                                @else
                                    <span class="badge bg-secondary">
                                        <i class="fa fa-globe me-1"></i>
                                        Hidden
                                    </span>
                                @endif
                            </td>
                            <td>
                                @can('category.edit')
                                    <i table_id="{{ $item->id }}" class="demo-psi-pencil fs-5 me-2 pointer edit"></i>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        {{ $data->links() }}
    </div>
    @push('scripts')
        <script>
            $(document).ready(function() {
                $(document).on('click', '.edit', function() {
                    Livewire.dispatch("Category-Page-Update-Component", {
                        id: $(this).attr('table_id')
                    });
                });
                $('#CategoryAdd').click(function() {
                    Livewire.dispatch("Category-Page-Create-Component");
                });
                window.addEventListener('RefreshCategoryTable', event => {
                    Livewire.dispatch("Category-Refresh-Component");
                });
                $('#parent_id').on('change', function(e) {
                    @this.set('parent_id', $(this).val());
                });
            });
        </script>
    @endpush
</div>
