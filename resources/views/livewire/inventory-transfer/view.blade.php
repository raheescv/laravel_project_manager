<div>
    <div class="inventory-transfer-container">
        <!-- Hero Section -->
        <div class="transfer-hero mb-4">
            <div class="glass-card p-4">
                <div class="transfer-flow position-relative">
                    <div class="row g-4">
                        <div class="col-md-5">
                            <div class="neo-card">
                                <div class="card-icon">
                                    <i class="fa fa-building"></i>
                                </div>
                                <div class="card-content">
                                    <h6 class="text-muted mb-1">From Branch</h6>
                                    <h4 class="mb-0">{{ $model->fromBranch?->name }}</h4>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-2 d-flex align-items-center justify-content-center">
                            <div class="transfer-arrow">
                                <div class="pulse-ring"></div>
                                <i class="fa fa-exchange"></i>
                            </div>
                        </div>
                        <div class="col-md-5">
                            <div class="neo-card">
                                <div class="card-icon">
                                    <i class="fa fa-building"></i>
                                </div>
                                <div class="card-content">
                                    <h6 class="text-muted mb-1">To Branch</h6>
                                    <h4 class="mb-0">{{ $model->toBranch?->name }}</h4>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @php
            $approvingBranchName = $model->isStockRequest() ? $model->fromBranch?->name : $model->toBranch?->name;
            $initiatingBranchName = $model->isStockRequest() ? $model->toBranch?->name : $model->fromBranch?->name;
            $canRespond = $this->canRespond();
            $canConfirm = $this->canConfirmReceipt();
            $canEditQty = $canRespond || $canConfirm;
            $hasRequestedColumn = $model->items->contains(fn ($item) => $item->requested_quantity !== null);
            $hasApprovedColumn = (! $model->isAwaitingReceipt() || $canConfirm) && $model->items->contains(fn ($item) => $item->approved_quantity !== null);
            $rejectedAtReceipt = $model->status === 'rejected' && $model->isStockRequest() && $model->approved_by;
            $quantityHeading = match (true) {
                $canRespond => $model->isStockRequest() ? 'Qty To Deliver' : 'Qty Received',
                $canConfirm => 'Qty Received',
                $model->isAwaitingReceipt() => 'Approved To Deliver',
                $hasApprovedColumn => 'Received',
                $hasRequestedColumn => 'Approved',
                default => 'Quantity',
            };
        @endphp

        @if ($model->isAwaitingApproval())
            <div class="alert {{ $canRespond ? 'alert-warning' : 'alert-info' }} d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
                <div>
                    <i class="fa fa-clock-o me-1"></i>
                    @if ($canRespond)
                        <strong>{{ $initiatingBranchName }}</strong>
                        {{ $model->isStockRequest() ? 'requested this stock from your branch.' : 'sent this stock to your branch.' }}
                        {{ $model->isStockRequest() ? 'Set the quantity you will deliver' : 'Verify the quantity received' }} below, then approve or reject it.
                    @else
                        Waiting for <strong>{{ $approvingBranchName }}</strong> to approve this {{ $model->isStockRequest() ? 'stock request' : 'transfer' }}.
                        {{ $model->isStockRequest() ? 'After that, ' . $initiatingBranchName . ' confirms the quantity received, and only then stock moves.' : 'Stock moves only after approval.' }}
                        @if ($model->approvingBranchId() === (int) session('branch_id'))
                            <div class="mt-1 text-danger">
                                <i class="fa fa-lock me-1"></i>
                                You are in {{ $approvingBranchName }}, but your role does not have the <strong>Inventory Transfer &rarr; approve</strong> permission.
                            </div>
                        @endif
                        @php $approverNames = $this->approverNames(); @endphp
                        <div class="mt-1 small">
                            @if (count($approverNames))
                                <i class="fa fa-user me-1"></i> Can approve: <strong>{{ implode(', ', $approverNames) }}</strong>
                            @else
                                <i class="fa fa-exclamation-triangle me-1"></i>
                                No one in {{ $approvingBranchName }} can approve it yet. Give the <strong>Inventory Transfer &rarr; approve</strong> permission to a role in
                                Settings &rarr; Roles (press <em>Sync Permissions</em> first if it is not listed).
                            @endif
                        </div>
                    @endif
                </div>
                @if ($this->canCancelRequest())
                    <button type="button" class="btn btn-sm btn-outline-danger" wire:click="cancelRequest" wire:confirm="Cancel this request?">
                        <i class="fa fa-times me-1"></i> Cancel Request
                    </button>
                @endif
            </div>
        @elseif ($model->isAwaitingReceipt())
            <div class="alert {{ $canConfirm ? 'alert-warning' : 'alert-info' }} mb-4">
                <i class="fa fa-truck me-1"></i>
                <strong>{{ $model->fromBranch?->name }}</strong> approved this stock request{{ $model->approvedBy ? ' (' . $model->approvedBy->name . ')' : '' }}.
                @if ($canConfirm)
                    Check what actually arrived, enter the <strong>quantity received</strong> below and confirm. Stock moves only after you confirm.
                @else
                    Waiting for <strong>{{ $model->toBranch?->name }}</strong> to confirm the quantity received. Stock moves only after that.
                    @if ((int) $model->to_branch_id === (int) session('branch_id'))
                        <div class="mt-1 text-danger">
                            <i class="fa fa-lock me-1"></i>
                            You are in {{ $model->toBranch?->name }}, but your role does not have the <strong>Inventory Transfer &rarr; approve</strong> permission.
                        </div>
                    @endif
                    @php $receiverNames = $this->approverNames(); @endphp
                    <div class="mt-1 small">
                        @if (count($receiverNames))
                            <i class="fa fa-user me-1"></i> Can confirm: <strong>{{ implode(', ', $receiverNames) }}</strong>
                        @else
                            <i class="fa fa-exclamation-triangle me-1"></i>
                            No one in {{ $model->toBranch?->name }} can confirm it yet. Give the <strong>Inventory Transfer &rarr; approve</strong> permission to a role in Settings &rarr; Roles.
                        @endif
                    </div>
                @endif
                @if ($model->response_note)
                    <div class="mt-1">Note from {{ $model->fromBranch?->name }}: {{ $model->response_note }}</div>
                @endif
            </div>
        @elseif ($model->status === 'rejected')
            <div class="alert alert-danger mb-4">
                <i class="fa fa-ban me-1"></i>
                {{ $rejectedAtReceipt ? 'Receipt rejected' : 'Rejected' }} by <strong>{{ $model->rejectedBy?->name }}</strong> ({{ $rejectedAtReceipt ? $model->toBranch?->name : $approvingBranchName }}){{ $model->rejected_at ? ' on ' . systemDateTime($model->rejected_at) : '' }}.
                @if ($rejectedAtReceipt ? $model->received_note : $model->response_note)
                    <div class="mt-1">Reason: {{ $rejectedAtReceipt ? $model->received_note : $model->response_note }}</div>
                @endif
            </div>
        @elseif ($model->status === 'completed' && ($model->response_note || $model->received_by))
            <div class="alert alert-success mb-4">
                @if ($model->received_by)
                    <div><i class="fa fa-check me-1"></i> Receipt confirmed by <strong>{{ $model->receivedBy?->name }}</strong> ({{ $model->toBranch?->name }}){{ $model->received_at ? ' on ' . systemDateTime($model->received_at) : '' }}.</div>
                @endif
                @if ($model->response_note)
                    <div><i class="fa fa-comment-o me-1"></i> Approval note: {{ $model->response_note }}</div>
                @endif
                @if ($model->received_note)
                    <div><i class="fa fa-comment-o me-1"></i> Receipt note: {{ $model->received_note }}</div>
                @endif
            </div>
        @endif

        <!-- Info Cards Grid -->
        <div class="info-grid mb-5">
            <div class="row g-4">
                <div class="col-md-4">
                    <div class="neo-card">
                        <div class="card-icon">
                            <i class="fa fa-tachometer"></i>
                        </div>
                        <div class="card-content">
                            <h6 class="text-muted mb-1">Transfer No.</h6>
                            <h4 class="mb-0">#{{ $model->id }}</h4>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="neo-card">
                        <div class="card-icon">
                            <i class="fa fa-calendar"></i>
                        </div>
                        <div class="card-content">
                            <h6 class="text-muted mb-1">Date</h6>
                            <h4 class="mb-0">{{ systemDate($model->date) }}</h4>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="neo-card">
                        <div class="card-icon">
                            <i class="fa fa-check-circle"></i>
                        </div>
                        <div class="card-content">
                            <h6 class="text-muted mb-1">Status</h6>
                            <div class="status-badge">
                                <span class="status-dot"></span>
                                {{ $model->statusLabel() }}
                            </div>
                            <small class="text-muted">{{ $model->isStockRequest() ? 'Stock Request' : 'Stock Transfer' }}</small>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="neo-card">
                        <div class="card-icon">
                            <i class="fa fa-user"></i>
                        </div>
                        <div class="card-content">
                            <h6 class="text-muted mb-1">Created By</h6>
                            <h4 class="mb-0">{{ $model->createdBy?->name }}</h4>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="neo-card">
                        <div class="card-icon">
                            <i class="fa fa-shield"></i>
                        </div>
                        <div class="card-content">
                            @if ($model->status === 'rejected')
                                <h6 class="text-muted mb-1">Rejected By</h6>
                                <h4 class="mb-0">{{ $model->rejectedBy?->name }}</h4>
                            @else
                                <h6 class="text-muted mb-1">Approved By</h6>
                                <h4 class="mb-0">{{ $model->approvedBy?->name ?? ($model->isAwaitingApproval() ? 'Pending · ' . $approvingBranchName : '') }}</h4>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Items Table Section -->
        <div class="items-section mb-5">
            <div class="section-header d-flex justify-content-between align-items-center mb-4">
                <h4 class="mb-0">
                    <i class="bi bi-box-seam me-2"></i>
                    Transfer Items
                </h4>
                <div class="actions d-flex gap-3">
                    @if (! in_array($model['status'], ['cancelled', 'rejected']))
                        <button class="btn btn-light btn-with-icon" onclick="window.open('{{ route('inventory::transfer::print', $model['id']) }}', '_blank')">
                            <i class="fa fa-print"></i>
                            <span>Print</span>
                        </button>
                    @endif
                    @if (in_array($model['status'], ['pending', 'completed']))
                        @can('inventory transfer.edit completed')
                            <a href="{{ route('inventory::transfer::edit', $model['id']) }}" class="btn btn-primary btn-with-icon">
                                <i class="fa fa-pencil"></i>
                                <span>Edit</span>
                            </a>
                        @endcan
                    @endif
                </div>
            </div>

            <div class="table-container">
                <table class="table table-striped modern-table">
                    <thead>
                        <tr>
                            <th>SL No</th>
                            <th width="30%">Product</th>
                            <th>Batch</th>
                            <th>Barcode</th>
                            @if ($hasRequestedColumn)
                                <th class="text-end">Requested</th>
                            @endif
                            @if ($hasApprovedColumn)
                                <th class="text-end">Approved</th>
                            @endif
                            @if ($canEditQty)
                                <th class="text-end">{{ $model->fromBranch?->name }} Stock</th>
                            @endif
                            <th class="text-end">{{ $quantityHeading }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($model->items as $item)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td> <a href="{{ route('inventory::product::view', $item->product_id) }}">{{ $item['name'] }}</a> </td>
                                <td>{{ $item->inventory->batch }}</td>
                                <td>{{ $item->inventory->barcode }}</td>
                                @if ($hasRequestedColumn)
                                    <td class="text-end">{{ $item->requested_quantity !== null ? round($item->requested_quantity, 3) : '-' }}</td>
                                @endif
                                @if ($hasApprovedColumn)
                                    <td class="text-end">{{ $item->approved_quantity !== null ? round($item->approved_quantity, 3) : '-' }}</td>
                                @endif
                                @if ($canEditQty)
                                    <td class="text-end">{{ round((float) $item->inventory?->quantity, 3) }}</td>
                                    <td class="text-end" style="width: 160px">
                                        <input type="number" min="0" max="{{ $item['quantity'] }}" step="any" class="form-control form-control-sm text-end select_on_focus"
                                            wire:model="approvedQuantities.{{ $item->id }}">
                                    </td>
                                @else
                                    <td class="text-end">{{ $item['quantity'] }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="{{ 4 + ($hasRequestedColumn ? 1 : 0) + ($hasApprovedColumn ? 1 : 0) + ($canEditQty ? 1 : 0) }}" class="text-end fw-bold">{{ $canRespond ? 'Requested Total' : ($canConfirm ? 'Approved Total' : 'Total') }}</td>
                            <td class="text-end fw-bold">{{ currency(collect($model->items)->sum('quantity')) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            @if ($canConfirm)
                <div class="card border mt-3">
                    <div class="card-body">
                        <label for="responseNote" class="form-label fw-medium">Note to {{ $model->fromBranch?->name }} <span class="text-muted small">(optional)</span></label>
                        <textarea id="responseNote" rows="2" class="form-control mb-3" wire:model="responseNote" maxlength="255" placeholder="e.g. 1 carton short"></textarea>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-success flex-fill" wire:click="confirmReceipt" wire:loading.attr="disabled"
                                wire:confirm="Confirm the quantities received? Stock will move from {{ $model->fromBranch?->name }} to {{ $model->toBranch?->name }}.">
                                <i class="fa fa-check-square-o me-1"></i> Confirm Receipt
                            </button>
                            <button type="button" class="btn btn-outline-danger flex-fill" wire:click="reject" wire:loading.attr="disabled" wire:confirm="Reject this delivery? No stock will move.">
                                <i class="fa fa-ban me-1"></i> Reject
                            </button>
                        </div>
                    </div>
                </div>
            @endif

            @if ($canRespond)
                <div class="card border mt-3">
                    <div class="card-body">
                        <label for="responseNote" class="form-label fw-medium">Note to {{ $initiatingBranchName }} <span class="text-muted small">(optional, shown with the approval or rejection)</span></label>
                        <textarea id="responseNote" rows="2" class="form-control mb-3" wire:model="responseNote" maxlength="255"
                            placeholder="{{ $model->isStockRequest() ? 'e.g. Only 5 available, rest next week' : 'e.g. 2 pieces arrived damaged' }}"></textarea>
                        <div class="d-flex gap-2">
                            <button type="button" class="btn btn-success flex-fill" wire:click="approve" wire:loading.attr="disabled"
                                wire:confirm="{{ $model->isStockRequest() ? 'Approve these quantities? ' . $model->toBranch?->name . ' will confirm receipt before stock moves.' : 'Approve with the quantities entered? Stock will move from ' . $model->fromBranch?->name . ' to ' . $model->toBranch?->name . '.' }}">
                                <i class="fa fa-check me-1"></i> Approve
                            </button>
                            <button type="button" class="btn btn-outline-danger flex-fill" wire:click="reject" wire:loading.attr="disabled" wire:confirm="Reject this request? No stock will move.">
                                <i class="fa fa-ban me-1"></i> Reject
                            </button>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        <!-- Description Section -->
        @if ($model['description'])
            <div class="description-section mb-5">
                <div class="neo-card">
                    <div class="card-icon">
                        <i class="fa fa-paragraph"></i>
                    </div>
                    <div class="card-content">
                        <h6 class="text-muted mb-3">Description</h6>
                        <p class="mb-0">{{ $model['description'] }}</p>
                    </div>
                </div>
            </div>
        @endif

        <!-- Journal Entries Section -->
        @if ($model->journals->count())
            <div class="journal-entries-section mb-5">
                <div class="section-header mb-4">
                    <h4 class="d-flex align-items-center">
                        <i class="fa fa-book me-2"></i>
                        Journal Entries
                    </h4>
                </div>

                @foreach ($model->journals as $journal)
                    <div class="table-container mb-3">
                        <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                            <div>
                                <span class="fw-semibold">{{ $journal->description }}</span>
                                @if ($journal->reference_number)
                                    <span class="badge bg-light text-muted ms-2">Ref: {{ $journal->reference_number }}</span>
                                @endif
                            </div>
                            <span class="text-muted small">{{ systemDate($journal->date) }}</span>
                        </div>
                        <table class="table table-striped modern-table mb-0">
                            <thead>
                                <tr>
                                    <th>Branch</th>
                                    <th>Account</th>
                                    <th>Remarks</th>
                                    <th class="text-end">Debit</th>
                                    <th class="text-end">Credit</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($journal->entries as $entry)
                                    <tr>
                                        <td>{{ $entry->branch?->name ?? '-' }}</td>
                                        <td>{{ $entry->account?->name ?? '-' }}</td>
                                        <td>{{ $entry->remarks ?? '-' }}</td>
                                        <td class="text-end">{{ $entry->debit > 0 ? currency($entry->debit) : '-' }}</td>
                                        <td class="text-end">{{ $entry->credit > 0 ? currency($entry->credit) : '-' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="3" class="text-end fw-bold">Total</td>
                                    <td class="text-end fw-bold">{{ currency($journal->entries->sum('debit')) }}</td>
                                    <td class="text-end fw-bold">{{ currency($journal->entries->sum('credit')) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @endforeach
            </div>
        @endif

        <!-- Inventory Logs Section -->
        <div class="inventory-logs-section">
            <div class="section-header mb-4">
                <h4 class="d-flex align-items-center">
                    <i class="bi bi-clock-history me-2"></i>
                    Inventory Logs
                </h4>
            </div>

            <div class="table-container">
                <table class="table table-striped modern-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Date</th>
                            <th>Branch</th>
                            <th>Department</th>
                            <th>Category</th>
                            <th>Product</th>
                            <th>Barcode</th>
                            <th>Batch</th>
                            <th class="text-end">In</th>
                            <th class="text-end">Out</th>
                            <th class="text-end">Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($logs as $item)
                            <tr>
                                <td>{{ $item->id }}</td>
                                <td>{{ systemDateTime($item->created_at) }}</td>
                                <td>{{ $item->branch?->name }}</td>
                                <td>{{ $item->product?->department?->name }}</td>
                                <td>{{ $item->product?->mainCategory?->name }}</td>
                                <td>
                                    <a href="{{ route('inventory::product::view', $item->product_id) }}" class="product-link">
                                        {{ $item->product?->name }}
                                    </a>
                                </td>
                                <td>{{ $item->barcode }}</td>
                                <td>{{ $item->batch }}</td>
                                <td class="text-end">{{ $item->quantity_in ?: '' }}</td>
                                <td class="text-end">{{ $item->quantity_out ?: '' }}</td>
                                <td class="text-end">{{ $item->balance }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @push('styles')
        <style>
            /* Base Styles */
            .inventory-transfer-container {
                --primary-color: #4f46e5;
                --success-color: #10b981;
                --card-bg: #ffffff;
                --border-radius: 1rem;
                --transition: all 0.3s ease;
            }

            /* Glass Card Effect */
            .glass-card {
                background: rgba(255, 255, 255, 0.9);
                backdrop-filter: blur(10px);
                border-radius: var(--border-radius);
                border: 1px solid rgba(255, 255, 255, 0.2);
                box-shadow: 0 8px 32px rgba(31, 38, 135, 0.15);
            }

            /* Branch Cards */
            .branch-card {
                background: var(--card-bg);
                padding: 0.1rem;
                border-radius: var(--border-radius);
                text-align: center;
                transition: var(--transition);
                box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1),
                    0 2px 4px -1px rgba(0, 0, 0, 0.06);
            }

            .branch-card:hover {
                transform: translateY(-5px);
                box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1),
                    0 4px 6px -2px rgba(0, 0, 0, 0.05);
            }

            .branch-icon {
                font-size: 2.5rem;
                margin-bottom: 1rem;
            }

            .tracking-wide {
                letter-spacing: 0.05em;
            }

            /* Transfer Arrow Animation */
            .transfer-arrow {
                position: relative;
                width: 60px;
                height: 60px;
                background: var(--card-bg);
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 1.5rem;
                color: var(--primary-color);
                box-shadow: 0 0 15px rgba(0, 0, 0, 0.1);
            }

            .pulse-ring {
                position: absolute;
                width: 100%;
                height: 100%;
                border-radius: 50%;
                animation: pulse 2s infinite;
                border: 3px solid var(--primary-color);
            }

            @keyframes pulse {
                0% {
                    transform: scale(0.95);
                    opacity: 0.5;
                }

                70% {
                    transform: scale(1.1);
                    opacity: 0.2;
                }

                100% {
                    transform: scale(0.95);
                    opacity: 0.5;
                }
            }

            /* Neo Cards */
            .neo-card {
                background: var(--card-bg);
                padding: 1.5rem;
                border-radius: var(--border-radius);
                display: flex;
                align-items: center;
                gap: 1rem;
                transition: var(--transition);

            }

            .neo-card:hover {
                transform: translateY(-2px);
                box-shadow: 8px 8px 20px rgba(0, 0, 0, 0.08),
                    -8px -8px 20px rgba(255, 255, 255, 0.9);
            }

            .card-icon {
                width: 48px;
                height: 48px;
                border-radius: 12px;
                background: #f3f4f6;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 1.5rem;
                color: var(--primary-color);
            }

            /* Status Badge */
            .status-badge {
                display: inline-flex;
                align-items: center;
                gap: 0.5rem;
                padding: 0.5rem 1rem;
                border-radius: 2rem;
                background: #ecfdf5;
                color: var(--success-color);
                font-weight: 600;
            }

            .status-dot {
                width: 8px;
                height: 8px;
                border-radius: 50%;
                background: var(--success-color);
            }

            /* Modern Table */
            .table-container {
                background: var(--card-bg);
                border-radius: var(--border-radius);
                box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
                overflow: hidden;
            }

            .modern-table {
                margin: 0;
            }

            .modern-table thead {
                background: #f8fafc;
            }

            .modern-table th {
                text-transform: capitalize;
                font-size: 0.875rem;
                font-weight: 600;
                letter-spacing: 0.05em;
                padding: 1rem;
                border-bottom: 2px solid #e2e8f0;
            }

            .modern-table td {
                padding: 0.5rem;
                vertical-align: middle;
                border-bottom: 1px solid #f1f5f9;
            }

            .modern-table tbody tr:hover {
                background: #f8fafc;
            }

            /* Buttons */
            .btn-with-icon {
                display: flex;
                align-items: center;
                gap: 0.5rem;
                padding: 0.625rem 1.25rem;
                font-weight: 500;
                border-radius: 0.75rem;
                transition: var(--transition);
            }

            .btn-with-icon i {
                font-size: 1.25rem;
            }

            /* Product Links */
            .product-link {
                color: var(--primary-color);
                text-decoration: none;
                font-weight: 500;
                transition: var(--transition);
            }

            .product-link:hover {
                color: #4338ca;
                text-decoration: underline;
            }

            /* Section Headers */
            .section-header h4 {
                font-weight: 600;
                color: #1f2937;
            }
        </style>
    @endpush
</div>
