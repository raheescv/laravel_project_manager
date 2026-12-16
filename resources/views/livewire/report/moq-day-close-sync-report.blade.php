<div>
    <div class="card shadow-sm">
        <div class="card-header py-3">
            <div class="row g-3 align-items-end">
                <div class="col-6 col-lg">
                    <label for="from_date" class="form-label small text-body-secondary mb-1">Business date from</label>
                    <input type="date" id="from_date" wire:model.live="from_date" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-lg">
                    <label for="to_date" class="form-label small text-body-secondary mb-1">Business date to</label>
                    <input type="date" id="to_date" wire:model.live="to_date" class="form-control form-control-sm">
                </div>
                <div class="col-6 col-lg">
                    <label for="branch_id" class="form-label small text-body-secondary mb-1">Branch</label>
                    <select id="branch_id" wire:model.live="branch_id" class="form-select form-select-sm">
                        <option value="">All branches</option>
                        @foreach ($branches as $branch)
                            <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-lg">
                    <label for="status" class="form-label small text-body-secondary mb-1">Status</label>
                    <select id="status" wire:model.live="status" class="form-select form-select-sm">
                        <option value="">All statuses</option>
                        @foreach ($statuses as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-lg-auto">
                    <label for="limit" class="form-label small text-body-secondary mb-1">Rows</label>
                    <select id="limit" wire:model.live="limit" class="form-select form-select-sm">
                        @foreach ($perPageOptions as $option)
                            <option value="{{ $option }}">{{ $option }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                <span class="me-2">Total posted <b>{{ currency($summary['success']->revenue ?? 0, 0) }}</b></span>
                <span class="badge bg-success-subtle text-success-emphasis">{{ $summary['success']->syncs ?? 0 }} posted</span>
                <span class="badge bg-danger-subtle text-danger-emphasis">{{ $summary['failed']->syncs ?? 0 }} failed</span>
                @if ($summary->has('pending'))
                    <span class="badge bg-warning-subtle text-warning-emphasis">{{ $summary['pending']->syncs }} pending</span>
                @endif
            </div>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr class="text-nowrap">
                            <th class="ps-3"><x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="id" label="Log #" /></th>
                            <th><x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="business_date" label="Business date" /></th>
                            <th><x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="outlet" label="Branch" /></th>
                            <th class="text-end"><x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="revenue" label="Revenue" /></th>
                            <th class="ps-4"><x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="status" label="Status" /></th>
                            <th>MOQ Response</th>
                            <th><x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="user_name" label="Synced by" /></th>
                            <th class="pe-3"><x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="created_at" label="Synced at" /></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data as $item)
                            <tr wire:key="moq-sync-{{ $item->id }}">
                                <td class="ps-3 text-body-secondary">{{ $item->id }}</td>
                                <td class="text-nowrap fw-semibold">{{ $item->business_date ? systemDate($item->business_date) : '-' }}</td>
                                <td>
                                    {{ ($outletBranches[$item->outlet] ?? null)?->name ?? '-' }}
                                    <div class="small text-body-secondary">{{ $item->outlet }}</div>
                                </td>
                                <td class="text-end fw-semibold">{{ currency($item->revenue, 0) }}</td>
                                <td class="ps-4">
                                    <span @class([
                                        'badge',
                                        'bg-success-subtle text-success-emphasis' => $item->status === 'success',
                                        'bg-danger-subtle text-danger-emphasis' => $item->status === 'failed',
                                        'bg-warning-subtle text-warning-emphasis' => $item->status === 'pending',
                                    ])>{{ $statuses[$item->status] ?? $item->status }}</span>
                                </td>
                                <td class="small text-break" title="{{ $item->description }}">{{ Str::limit($item->description ?: ($item->moq_status ?: '-'), 90) }}</td>
                                <td>{{ $item->user_name ?? '-' }}</td>
                                <td class="pe-3 text-nowrap text-body-secondary">{{ systemDateTime($item->created_at) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-body-secondary py-5">
                                    <i class="fa fa-inbox fa-2x d-block mb-2"></i>
                                    No MOQ syncs found for the selected filters
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if ($data->hasPages())
            <div class="card-footer">{{ $data->links() }}</div>
        @endif
    </div>
</div>
