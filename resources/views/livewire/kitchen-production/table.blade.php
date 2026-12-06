<div>
    <div class="card-header">
        <div class="row">
            <div class="col-md-6 d-flex gap-1 align-items-center mb-3">
                @can('kitchen production.create')
                    <a class="btn btn-primary hstack gap-2 align-self-center" href="{{ route('kitchen-production::create') }}">
                        <i class="demo-psi-add fs-5"></i>
                        <span class="vr"></span>
                        New Production
                    </a>
                @endcan
                @can('kitchen production.delete')
                    <button class="btn btn-icon btn-outline-light" title="Delete the selected drafts or cancelled entries" wire:click="delete()" wire:confirm="Delete the selected entries? Completed entries must be cancelled first.">
                        <i class="demo-pli-recycling fs-5"></i>
                    </button>
                @endcan
            </div>
            <div class="col-md-6 d-flex gap-1 align-items-center justify-content-md-end mb-3">
                <select wire:model.live="limit" class="form-select w-auto">
                    @foreach ([10, 20, 50, 100, 200, 500] as $size)
                        <option value="{{ $size }}">{{ $size }}</option>
                    @endforeach
                </select>
                <input type="text" wire:model.live.debounce.400ms="search" autofocus placeholder="Search title, product, KP-..." class="form-control w-auto" autocomplete="off">
            </div>
        </div>
        <hr>
        <div class="row g-2">
            <div class="col-md-3">
                <label for="kp_from_date" class="form-label">From Date</label>
                <input type="date" id="kp_from_date" class="form-control" wire:model.live="from_date">
            </div>
            <div class="col-md-3">
                <label for="kp_to_date" class="form-label">To Date</label>
                <input type="date" id="kp_to_date" class="form-control" wire:model.live="to_date">
            </div>
            <div class="col-md-3" wire:ignore>
                <label for="kp_branch_id" class="form-label">Branch</label>
                {{ html()->select('branch_id', [session('branch_id') => session('branch_name')])->value(session('branch_id'))->class('select-branch_id-list')->id('kp_branch_id')->placeholder('All') }}
            </div>
            <div class="col-md-3">
                <label for="kp_status" class="form-label">Status</label>
                <select id="kp_status" class="form-select" wire:model.live="status">
                    <option value="">All</option>
                    @foreach (\App\Models\KitchenProduction::STATUSES as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped align-middle table-sm">
                <thead>
                    <tr class="text-capitalize">
                        <th>
                            <input type="checkbox" wire:model.live="selectAll" />
                            <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="kitchen_productions.id" label="ref" />
                        </th>
                        <th><x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="kitchen_productions.date" label="date" /></th>
                        <th><x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="kitchen_productions.title" label="title" /></th>
                        <th>Branch</th>
                        <th class="text-end">Items</th>
                        <th class="text-end"><x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="kitchen_productions.total_quantity" label="total qty" /></th>
                        <th>Created By</th>
                        <th><x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="kitchen_productions.status" label="status" /></th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($data as $row)
                        @php
                            $statusClass = match ($row->status) {
                                'completed' => 'bg-success',
                                'cancelled' => 'bg-secondary',
                                default => 'bg-light text-dark',
                            };
                        @endphp
                        <tr wire:key="kp-row-{{ $row->id }}">
                            <td>
                                <input type="checkbox" value="{{ $row->id }}" wire:model.live="selected" />
                                <a href="{{ route('kitchen-production::view', $row->id) }}">{{ $row->reference }}</a>
                            </td>
                            <td>{{ systemDate($row->date) }}</td>
                            <td>{{ $row->title }}</td>
                            <td>{{ $row->branch?->name }}</td>
                            <td class="text-end">{{ $row->items_count }}</td>
                            <td class="text-end">{{ round((float) $row->total_quantity, 3) }}</td>
                            <td>{{ $row->createdBy?->name }}</td>
                            <td><span class="badge {{ $statusClass }}">{{ $row->statusLabel() }}</span></td>
                            <td class="text-end text-nowrap">
                                <a href="{{ route('kitchen-production::view', $row->id) }}" class="btn btn-xs btn-outline-secondary" title="View"><i class="fa fa-eye"></i></a>
                                @if ($row->isDraft())
                                    @can('kitchen production.edit')
                                        <a href="{{ route('kitchen-production::edit', $row->id) }}" class="btn btn-xs btn-outline-primary" title="Edit"><i class="fa fa-pencil"></i></a>
                                    @endcan
                                @elseif ($row->isCompleted())
                                    @can('kitchen production.edit completed')
                                        <a href="{{ route('kitchen-production::edit', $row->id) }}" class="btn btn-xs btn-outline-primary" title="Edit"><i class="fa fa-pencil"></i></a>
                                    @endcan
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="text-center text-muted py-4">No kitchen production found for the selected filters.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $data->links() }}
    </div>
    @push('scripts')
        <script>
            $(document).ready(function() {
                $('#kp_branch_id').on('change', function() {
                    @this.set('branch_id', $(this).val() || null);
                });
            });
        </script>
    @endpush
</div>
