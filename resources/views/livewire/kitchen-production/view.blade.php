<div>
    @php
        $statusClass = match ($model->status) {
            'completed' => 'bg-success',
            'cancelled' => 'bg-secondary',
            default => 'bg-light text-dark',
        };
    @endphp
    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
                <div>
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <h4 class="mb-0">{{ $model->reference }}</h4>
                        <span class="badge {{ $statusClass }}">{{ $model->statusLabel() }}</span>
                    </div>
                    <div class="fs-5 fw-semibold">{{ $model->title }}</div>
                    <div class="text-muted small">
                        <i class="fa fa-calendar me-1"></i>{{ systemDate($model->date) }}
                        <span class="mx-2">·</span>
                        <i class="fa fa-building-o me-1"></i>{{ $model->branch?->name }}
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    @if ($model->isDraft())
                        @can('kitchen production.edit')
                            <a href="{{ route('kitchen-production::edit', $model->id) }}" class="btn btn-primary"><i class="fa fa-pencil me-1"></i> Edit / Complete</a>
                        @endcan
                    @elseif ($model->isCompleted())
                        @can('kitchen production.edit completed')
                            <a href="{{ route('kitchen-production::edit', $model->id) }}" class="btn btn-outline-primary"><i class="fa fa-pencil me-1"></i> Edit</a>
                        @endcan
                    @endif
                    @can('kitchen production.print')
                        <a href="{{ route('kitchen-production::print', $model->id) }}" target="_blank" class="btn btn-outline-secondary"><i class="fa fa-print me-1"></i> Print</a>
                    @endcan
                    @if (! $model->isCancelled())
                        @can('kitchen production.cancel')
                            <button type="button" wire:click="cancel"
                                wire:confirm="{{ $model->isCompleted() ? 'Cancel this production? The produced quantities will be taken back out of stock.' : 'Cancel this draft?' }}"
                                class="btn btn-outline-danger"><i class="fa fa-ban me-1"></i> Cancel</button>
                        @endcan
                    @endif
                    @if (! $model->isCompleted())
                        @can('kitchen production.delete')
                            <button type="button" wire:click="delete" wire:confirm="Delete this entry permanently?" class="btn btn-outline-danger"><i class="fa fa-trash-o"></i></button>
                        @endcan
                    @endif
                </div>
            </div>
            @if ($model->remarks)
                <div class="bg-body-tertiary rounded p-2 mt-3">
                    <div class="text-muted small">Remarks</div>
                    <div style="white-space: pre-line">{{ $model->remarks }}</div>
                </div>
            @endif
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-3 col-6">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted small">Products</div>
                    <div class="fs-4 fw-semibold">{{ $model->items->count() }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted small">Total Quantity</div>
                    <div class="fs-4 fw-semibold">{{ round((float) $model->total_quantity, 3) }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="card h-100">
                <div class="card-body">
                    <div class="text-muted small">Stock Value (at cost)</div>
                    <div class="fs-4 fw-semibold">{{ currency($model->total_cost) }}</div>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-6">
            <div class="card h-100">
                <div class="card-body small">
                    <div><span class="text-muted">Created:</span> {{ $model->createdBy?->name }} <span class="text-muted">{{ $model->created_at?->format('d M Y h:i A') }}</span></div>
                    @if ($model->completed_at)
                        <div><span class="text-muted">Completed:</span> {{ $model->completedBy?->name }} <span class="text-muted">{{ $model->completed_at->format('d M Y h:i A') }}</span></div>
                    @endif
                    @if ($model->cancelled_at)
                        <div><span class="text-muted">Cancelled:</span> {{ $model->cancelledBy?->name }} <span class="text-muted">{{ $model->cancelled_at->format('d M Y h:i A') }}</span></div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-body">
            <h5 class="card-title">Produced Items</h5>
            <div class="table-responsive">
                <table class="table table-striped align-middle table-sm table-bordered mb-0">
                    <thead class="bg-body-tertiary">
                        <tr>
                            <th width="4%">#</th>
                            <th>Product</th>
                            <th>Barcode</th>
                            <th class="text-end">Produced Qty</th>
                            <th class="text-end">Unit Cost</th>
                            <th class="text-end">Value</th>
                            <th class="text-end">Stock Now</th>
                            <th>Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($model->items as $item)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td>{{ $item->product?->name }}</td>
                                <td>{{ $item->inventory?->barcode }}</td>
                                <td class="text-end fw-semibold">{{ round((float) $item->quantity, 3) }}</td>
                                <td class="text-end">{{ currency($item->unit_cost) }}</td>
                                <td class="text-end">{{ currency($item->total_cost) }}</td>
                                <td class="text-end">{{ round((float) $item->inventory?->quantity, 3) }}</td>
                                <td>{{ $item->remarks }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="3" class="text-end">Total</th>
                            <th class="text-end">{{ round((float) $model->total_quantity, 3) }}</th>
                            <th></th>
                            <th class="text-end">{{ currency($model->total_cost) }}</th>
                            <th colspan="2"></th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>
