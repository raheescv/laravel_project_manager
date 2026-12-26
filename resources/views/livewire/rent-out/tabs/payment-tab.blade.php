{{-- Column visibility is seeded from (and written back to) this user's saved preference. --}}
<div x-data="{
    columns: @js($this->columns),
    labels: @js($this->columnLabels()),
    async setColumn(key, visible) {
        this.columns[key] = visible;
        this.columns = await $wire.setColumnVisibility(key, visible);
    },
    async resetColumns() {
        this.columns = await $wire.resetColumns();
    }
}">
    <style>
        [x-cloak] {
            display: none !important;
        }

        /* Stacked-card layout on tablet/phone (below lg) */
        @media (max-width: 991.98px) {
            .rentout-payment-table thead {
                display: none;
            }

            .rentout-payment-table,
            .rentout-payment-table tbody,
            .rentout-payment-table tfoot,
            .rentout-payment-table tr,
            .rentout-payment-table td {
                display: block;
                width: 100%;
            }

            .rentout-payment-table tbody tr {
                border: 1px solid #e9ecef;
                border-radius: .6rem;
                margin-bottom: .75rem;
                padding: .35rem .85rem;
                background: #fff;
                box-shadow: 0 1px 3px rgba(0, 0, 0, .04);
            }

            .rentout-payment-table tbody td {
                display: flex;
                justify-content: space-between;
                align-items: center;
                gap: 1rem;
                text-align: right;
                border: none;
                border-bottom: 1px solid #f1f3f5;
                padding: .45rem 0;
                white-space: normal;
            }

            .rentout-payment-table tbody td:last-child {
                border-bottom: none;
            }

            .rentout-payment-table tbody td::before {
                content: attr(data-label);
                font-weight: 600;
                color: #6c757d;
                text-transform: uppercase;
                font-size: .65rem;
                letter-spacing: .3px;
                text-align: left;
                flex-shrink: 0;
            }

            /* Hide empty cells so cards stay compact */
            .rentout-payment-table tbody td.is-empty {
                display: none;
            }

            /* Full-width empty state / total rows */
            .rentout-payment-table td[colspan] {
                text-align: center;
            }

            .rentout-payment-table td[colspan]::before {
                content: none;
            }

            .rentout-payment-table tfoot tr {
                border: none;
                background: transparent;
                padding: .25rem .85rem;
            }

            .rentout-payment-table tfoot td {
                display: flex;
                justify-content: space-between;
                border: none;
                padding: .2rem 0;
            }

            .rentout-payment-table tfoot td.pft-fill {
                display: none;
            }
        }

        /* ── Premium action menu ─────────────────────────────── */
        .pmx-menu {
            --pmx-accent: var(--bs-primary, #4f46e5);
            min-width: 200px;
            max-height: min(70vh, 340px);
            overflow-y: auto;
            padding: .3rem;
            border: 1px solid rgba(0, 0, 0, .06);
            border-radius: .85rem;
            background: #fff;
            box-shadow: 0 12px 34px -8px rgba(15, 23, 42, .22), 0 4px 12px -4px rgba(15, 23, 42, .12);
            transform-origin: top right;
        }

        .pmx-menu__head {
            padding: .3rem .6rem .45rem;
            font-size: .62rem;
            font-weight: 700;
            letter-spacing: .08em;
            text-transform: uppercase;
            color: #94a3b8;
        }

        .pmx-item {
            display: flex;
            align-items: center;
            gap: .6rem;
            width: 100%;
            padding: .42rem .55rem;
            border: 0;
            border-radius: .55rem;
            background: transparent;
            color: #334155;
            font-size: .8rem;
            font-weight: 500;
            text-align: left;
            text-decoration: none;
            transition: background .14s ease, color .14s ease, transform .14s ease;
        }

        .pmx-item:hover,
        .pmx-item:focus {
            background: color-mix(in srgb, var(--pmx-accent) 10%, transparent);
            color: var(--pmx-accent);
        }

        .pmx-item__ic {
            display: grid;
            place-items: center;
            width: 26px;
            height: 26px;
            flex-shrink: 0;
            border-radius: .45rem;
            background: color-mix(in srgb, var(--pmx-accent) 12%, transparent);
            color: var(--pmx-accent);
            font-size: .82rem;
            transition: background .14s ease, color .14s ease;
        }

        .pmx-item:hover .pmx-item__ic,
        .pmx-item:focus .pmx-item__ic {
            background: var(--pmx-accent);
            color: #fff;
        }

        .pmx-item--danger {
            color: #dc2626;
        }

        .pmx-item--danger .pmx-item__ic {
            background: rgba(220, 38, 38, .1);
            color: #dc2626;
        }

        .pmx-item--danger:hover,
        .pmx-item--danger:focus {
            background: rgba(220, 38, 38, .1);
            color: #dc2626;
        }

        .pmx-item--danger:hover .pmx-item__ic,
        .pmx-item--danger:focus .pmx-item__ic {
            background: #dc2626;
            color: #fff;
        }

        .pmx-sep {
            height: 1px;
            margin: .2rem .35rem;
            background: linear-gradient(90deg, transparent, rgba(15, 23, 42, .1), transparent);
        }

        .pmx-trigger {
            width: 30px;
            height: 30px;
            display: inline-grid;
            place-items: center;
            border: 0;
            border-radius: .55rem;
            background: transparent;
            color: #94a3b8;
            transition: background .14s ease, color .14s ease;
        }

        .pmx-trigger:hover,
        .pmx-trigger[aria-expanded="true"] {
            background: rgba(15, 23, 42, .06);
            color: #334155;
        }

        @media (prefers-color-scheme: dark) {
            .pmx-menu {
                background: #1e293b;
                border-color: rgba(255, 255, 255, .08);
            }

            .pmx-item {
                color: #cbd5e1;
            }

            .pmx-sep {
                background: linear-gradient(90deg, transparent, rgba(255, 255, 255, .12), transparent);
            }
        }
    </style>

    {{-- Summary Bar --}}
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div class="small text-muted">
            <i class="fa fa-credit-card me-1"></i>
            @php
                $summaryTransferredOut = (float) $payments->where('source', 'Transfer')->sum('debit');
                $summaryPaidOut = (float) $payments->where('source', 'Payout')->sum('debit');
            @endphp
            <strong>{{ $payments->count() }}</strong> record(s)
            &middot; Total: <strong class="text-success">{{ number_format($payments->sum('credit') - $payments->sum('debit'), 2) }}</strong>
            @if ($payments->sum('debit') > 0)
                <span class="text-muted">({{ number_format($payments->sum('credit'), 2) }} received
                    @if ($summaryTransferredOut > 0)
                        <span class="text-danger">&minus; {{ number_format($summaryTransferredOut, 2) }} transferred out</span>
                    @endif
                    @if ($summaryPaidOut > 0)
                        <span class="text-danger">&minus; {{ number_format($summaryPaidOut, 2) }} paid out</span>
                    @endif)</span>
            @endif
        </div>
        <div class="d-flex gap-1">
            @if ($canEditPayment && count($selectedIds) > 0)
                <button type="button" class="btn btn-outline-danger d-inline-flex align-items-center"
                    style="font-size: .7rem; padding: .2rem .5rem; border-radius: 4px;"
                    wire:click="deleteSelected"
                    wire:confirm="Are you sure you want to delete {{ count($selectedIds) }} selected record(s)?">
                    <i class="fa fa-trash me-1"></i> Delete ({{ count($selectedIds) }})
                </button>
            @endif
            <button type="button" class="btn btn-outline-warning d-inline-flex align-items-center"
                style="font-size: .7rem; padding: .2rem .5rem; border-radius: 4px;"
                wire:click="openPayoutModal">
                <i class="fa fa-share me-1"></i> Payout
            </button>
            @if ($canTransfer)
                <button type="button" class="btn btn-outline-primary d-inline-flex align-items-center"
                    style="font-size: .7rem; padding: .2rem .5rem; border-radius: 4px;"
                    wire:click="openTransferModal">
                    <i class="fa fa-exchange me-1"></i> Transfer
                </button>
            @endif

            @if ($canExport)
                <button type="button" class="btn btn-outline-success d-inline-flex align-items-center"
                    style="font-size: .7rem; padding: .2rem .5rem; border-radius: 4px;"
                    wire:click="export" wire:loading.attr="disabled" wire:target="export">
                    <i class="fa fa-file-excel-o me-1" wire:loading.remove wire:target="export"></i>
                    <i class="fa fa-spinner fa-spin me-1" wire:loading wire:target="export"></i> Export
                </button>
            @endif

            {{-- Column visibility --}}
            <div x-data="{
                open: false,
                x: 0,
                y: 0,
                maxH: 300,
                toggle(e) {
                    const r = e.currentTarget.getBoundingClientRect();
                    this.x = r.right;
                    this.y = r.bottom + 4;
                    this.maxH = window.innerHeight - r.bottom - 20;
                    this.open = !this.open;
                }
            }" @keydown.escape.window="open = false" @scroll.window="open = false">
                <button type="button" class="btn btn-outline-secondary d-inline-flex align-items-center"
                    style="font-size: .7rem; padding: .2rem .5rem; border-radius: 4px;" @click="toggle($event)">
                    <i class="fa fa-columns me-1"></i> Columns
                </button>
                <div x-show="open" x-cloak @click.outside="open = false"
                    class="card shadow-sm py-2"
                    :style="`position: fixed; top: ${y}px; left: ${x}px; transform: translateX(-100%); z-index: 2000; min-width: 190px; max-height: ${maxH}px; overflow-y: auto;`">
                    <template x-for="(label, key) in labels" :key="key">
                        <label class="d-flex align-items-center gap-2 px-3 py-1 small"
                            style="cursor: pointer; white-space: nowrap;">
                            <input type="checkbox" class="form-check-input mt-0" :checked="columns[key]"
                                @change="setColumn(key, $event.target.checked)">
                            <span x-text="label"></span>
                        </label>
                    </template>
                    <div class="border-top mt-2 pt-2 px-3">
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none small"
                            @click="resetColumns()">
                            <i class="fa fa-refresh me-1"></i> Reset to default
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Source Summary Cards --}}
    @if ($sourceSummary->count() > 0)
        <div class="row g-2 mb-3">
            @foreach ($sourceSummary as $summary)
                <div class="col-auto">
                    <div class="card border-0 shadow-sm">
                        <div class="card-body py-2 px-3">
                            <div class="d-flex align-items-center gap-2">
                                <span
                                    class="badge bg-{{ match ($summary->source) {
                                        'PaymentTerm' => 'primary',
                                        'UtilityTerm' => 'info',
                                        'ServiceCharge' => 'success',
                                        'Service' => 'secondary',
                                        'Payout' => 'warning',
                                        default => 'light text-dark',
                                    } }}">{{ $summary->source }}</span>
                                <div class="small">
                                    <span class="text-muted">{{ $summary->count }}x</span>
                                    &middot; <span
                                        class="text-success">{{ number_format($summary->total_credit, 2) }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Filters --}}
    <div class="row g-2 mb-3 align-items-end">
        <div class="col-6 col-md">
            <label class="form-label fw-semibold small mb-1">
                <i class="fa fa-filter me-1 text-muted"></i> Source
            </label>
            <select class="form-select form-select-sm" wire:model.live="filterSource">
                <option value="">All Sources</option>
                @foreach ($sources as $source)
                    <option value="{{ $source }}">{{ $source }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md">
            <label class="form-label fw-semibold small mb-1">
                <i class="fa fa-tag me-1 text-muted"></i> Category
            </label>
            <select class="form-select form-select-sm" wire:model.live="filterCategory">
                <option value="">All Categories</option>
                @foreach ($categories as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md">
            <label class="form-label fw-semibold small mb-1">
                <i class="fa fa-credit-card me-1 text-muted"></i> Payment Mode
            </label>
            <select class="form-select form-select-sm" wire:model.live="filterPaymentMode">
                <option value="">All Modes</option>
                @foreach ($paymentModes as $id => $name)
                    <option value="{{ $id }}">{{ $name }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md">
            <label class="form-label fw-semibold small mb-1">
                <i class="fa fa-calendar me-1 text-muted"></i> From
            </label>
            <input type="date" class="form-control form-control-sm" wire:model.live="filterDateFrom">
        </div>
        <div class="col-6 col-md">
            <label class="form-label fw-semibold small mb-1">
                <i class="fa fa-calendar me-1 text-muted"></i> To
            </label>
            <input type="date" class="form-control form-control-sm" wire:model.live="filterDateTo">
        </div>
        <div class="col-auto">
            <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="resetFilters"
                title="Reset Filters">
                <i class="fa fa-refresh"></i>
            </button>
        </div>
    </div>

    {{-- Table --}}
    <div class="table-responsive" style="overflow-x: auto;">
        <table class="table table-hover align-middle border-bottom mb-0 table-sm rentout-payment-table">
            <thead class="bg-light text-muted">
                <tr class="text-capitalize small">
                    <th class="fw-semibold py-2">
                        <input type="checkbox" class="form-check-input" wire:model.live="selectAll">
                    </th>
                    <th class="fw-semibold py-2">#</th>
                    @php
                        $sortableColumns = [
                            'date' => ['label' => 'Date', 'class' => ''],
                            'due_date' => ['label' => 'Due Date', 'class' => ''],
                            'cheque_date' => ['label' => 'Cheque Date', 'class' => ''],
                            'source' => ['label' => 'Source', 'class' => ''],
                            'group' => ['label' => 'Group', 'class' => ''],
                            'category' => ['label' => 'Category', 'class' => ''],
                            'reason' => ['label' => 'Reason', 'class' => ''],
                            'account_id' => ['label' => 'Payment Mode', 'class' => ''],
                            'cheque_no' => ['label' => 'Cheque No', 'class' => ''],
                            'credit' => ['label' => 'Amount', 'class' => 'text-end'],
                            'remark' => ['label' => 'Remark', 'class' => ''],
                            'created_at' => ['label' => 'Created At', 'class' => 'text-nowrap'],
                        ];
                    @endphp
                    @foreach ($sortableColumns as $field => $col)
                        <th class="fw-semibold py-2 {{ $col['class'] }}" style="cursor: pointer; user-select: none;"
                            x-show="columns['{{ $field }}']" wire:click="sortBy('{{ $field }}')">
                            {{ $col['label'] }}
                            @if ($sortField === $field)
                                <i class="fa fa-sort-{{ $sortDirection === 'asc' ? 'up' : 'down' }} ms-1"></i>
                            @else
                                <i class="fa fa-sort ms-1 opacity-25"></i>
                            @endif
                        </th>
                    @endforeach
                    <th class="fw-semibold py-2 text-center">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($payments as $index => $payment)
                    <tr wire:key="payment-{{ $payment->id }}">
                        <td data-label="Select">
                            <input type="checkbox" class="form-check-input" wire:model.live="selectedIds"
                                value="{{ $payment->id }}">
                        </td>
                        <td data-label="#" class="small">{{ $index + 1 }}</td>
                        <td data-label="Date" x-show="columns.date"
                            class="small text-nowrap {{ $payment->date ? '' : 'is-empty' }}">{{ $payment->date?->format('d-m-Y') ?? '' }}</td>
                        <td data-label="Due Date" x-show="columns.due_date"
                            class="small text-nowrap {{ $payment->due_date ? '' : 'is-empty' }}">{{ $payment->due_date?->format('d-m-Y') ?? '' }}</td>
                        <td data-label="Cheque Date" x-show="columns.cheque_date"
                            class="small text-nowrap {{ $payment->cheque_date ? '' : 'is-empty' }}">{{ $payment->cheque_date?->format('d-m-Y') ?? '' }}</td>
                        <td data-label="Source" x-show="columns.source">
                            <span
                                class="badge bg-{{ match ($payment->source) {
                                    'PaymentTerm' => 'primary',
                                    'UtilityTerm' => 'info',
                                    'ServiceCharge' => 'success',
                                    'Service' => 'secondary',
                                    'Payout' => 'warning',
                                    default => 'light text-dark',
                                } }} bg-opacity-75 small">{{ $payment->source }}</span>
                        </td>
                        <td data-label="Group" x-show="columns.group"
                            class="small text-nowrap {{ $payment->group ? '' : 'is-empty' }}">{{ $payment->group ?? '' }}</td>
                        @php
                            $categoryName = $payment->source === 'Transfer' && $paymentTermCategoryId && (int) $payment->category === $paymentTermCategoryId
                                ? 'Payment Term'
                                : ($payment->categoryAccount?->name ?? '');
                        @endphp
                        <td data-label="Category" x-show="columns.category"
                            class="small text-nowrap {{ $categoryName !== '' ? '' : 'is-empty' }}">{{ $categoryName }}</td>
                        <td data-label="Reason" x-show="columns.reason"
                            class="small text-nowrap {{ $payment->reason ? '' : 'is-empty' }}">{{ $payment->reason ?? '' }}</td>
                        <td data-label="Payment Mode" x-show="columns.account_id"
                            class="small text-nowrap {{ $payment->account?->name ? '' : 'is-empty' }}">{{ $payment->account?->name ?? '' }}</td>
                        <td data-label="Cheque No" x-show="columns.cheque_no"
                            class="small text-nowrap {{ $payment->cheque_no ? '' : 'is-empty' }}">{{ $payment->cheque_no ?? '' }}</td>
                        <td data-label="Amount" x-show="columns.credit" class="text-end fw-medium small {{ $payment->debit > 0 ? 'text-danger' : 'text-success' }}">
                            @if ($payment->debit > 0)
                                &minus;{{ number_format($payment->debit, 2) }}
                            @else
                                {{ number_format($payment->credit, 2) }}
                            @endif
                        </td>
                        <td data-label="Remark" x-show="columns.remark"
                            class="small text-muted {{ $payment->remark ? '' : 'is-empty' }}">{{ $payment->remark ?? '' }}</td>
                        <td data-label="Created At" x-show="columns.created_at"
                            class="small text-muted text-nowrap {{ $payment->created_at ? '' : 'is-empty' }}">{{ $payment->created_at?->format('d-m-Y h:i A') ?? '' }}</td>
                        <td data-label="Action" class="text-center">
                            <div x-data="{
                                open: false,
                                x: 0,
                                y: 0,
                                flip: false,
                                toggle(e) {
                                    const r = e.currentTarget.getBoundingClientRect();
                                    const menuH = 300;
                                    this.flip = (window.innerHeight - r.bottom) < menuH && r.top > (window.innerHeight - r.bottom);
                                    this.x = r.right;
                                    this.y = this.flip ? r.top : r.bottom;
                                    this.open = !this.open;
                                }
                            }" @click.outside="open = false" @keydown.escape.window="open = false"
                                @scroll.window="open = false">
                                <button type="button" class="pmx-trigger" @click="toggle($event)"
                                    :aria-expanded="open" aria-label="Actions">
                                    <i class="fa fa-ellipsis-v"></i>
                                </button>
                                <div x-show="open" x-cloak x-transition.origin.top.right
                                    class="pmx-menu text-start"
                                    :style="`position: fixed; ${flip ? 'bottom: ' + (window.innerHeight - y + 6) + 'px' : 'top: ' + (y + 6) + 'px'}; left: ${x}px; transform: translateX(-100%); z-index: 2000;`">
                                    <div class="pmx-menu__head">Payment Actions</div>
                                    @if ($canEditPayment && $payment->source !== 'Transfer')
                                        <a class="pmx-item" href="#" @click="open = false"
                                            wire:click.prevent="editPayment({{ $payment->id }})">
                                            <span class="pmx-item__ic"><i class="fa fa-pencil"></i></span> Edit
                                        </a>
                                    @endif
                                    <div class="pmx-sep"></div>
                                    @if ($canPrintPayment && $payment->credit > 0)
                                        <a class="pmx-item" @click="open = false"
                                            href="{{ route('print::rentout::payment-receipt', $payment->id) }}"
                                            target="_blank">
                                            <span class="pmx-item__ic"><i class="fa fa-print"></i></span> Print Receipt
                                        </a>
                                    @elseif ($canPrintPayment && $payment->source !== 'Transfer')
                                        <a class="pmx-item" @click="open = false"
                                            href="{{ route('print::rentout::payment-voucher', $payment->id) }}"
                                            target="_blank">
                                            <span class="pmx-item__ic"><i class="fa fa-file-text-o"></i></span> Print Voucher
                                        </a>
                                    @endif
                                    <div class="pmx-sep"></div>
                                    <a class="pmx-item" @click="open = false"
                                        href="{{ route('audit::index', ['model' => 'RentOutTransaction', 'id' => $payment->id]) }}"
                                        target="_blank">
                                        <span class="pmx-item__ic"><i class="fa fa-history"></i></span> Audit History
                                    </a>
                                    @if ($canEditPayment)
                                        <div class="pmx-sep"></div>
                                        <button type="button" class="pmx-item pmx-item--danger" @click="open = false"
                                            wire:click="deletePayment({{ $payment->id }})"
                                            wire:confirm="Are you sure you want to delete this payment record?">
                                            <span class="pmx-item__ic"><i class="fa fa-trash"></i></span> Delete
                                        </button>
                                    @endif
                                </div>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="15" class="text-center text-muted py-3">No payment records found</td>
                    </tr>
                @endforelse
            </tbody>
            @if ($payments->count() > 0)
                @php
                    $totalReceived = (float) $payments->sum('credit');
                    $totalOut = (float) $payments->sum('debit');
                @endphp
                <tfoot class="table-light">
                    {{-- One cell per column, toggled exactly like the header, so the total stays under Amount. --}}
                    <tr class="fw-bold small">
                        <td colspan="2" class="py-2 pft-fill">Total</td>
                        @foreach (array_keys($sortableColumns) as $field)
                            @if ($field === 'credit')
                                <td class="py-2 text-end text-nowrap" x-show="columns.credit" data-label="Total">
                                    <span class="text-success">{{ number_format($totalReceived - $totalOut, 2) }}</span>
                                    @if ($totalOut > 0)
                                        <div class="fw-normal text-muted">
                                            {{ number_format($totalReceived, 2) }}
                                            <span class="text-danger">&minus; {{ number_format($totalOut, 2) }}</span>
                                        </div>
                                    @endif
                                </td>
                            @else
                                <td class="py-2 pft-fill" x-show="columns['{{ $field }}']"></td>
                            @endif
                        @endforeach
                        <td class="py-2 pft-fill"></td>
                    </tr>
                </tfoot>
            @endif
        </table>
    </div>
</div>
