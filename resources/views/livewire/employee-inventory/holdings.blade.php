<div class="ivx">
    <x-employee-inventory.premium />

    <div class="ivx-card">
        {{-- ── One bar: title · search · page size · branch figures · new transfer ── --}}
        <div class="ivx-bar border-bottom">
            <div class="me-2">
                <div class="ivx-title">Stock with Employees</div>
                <div class="ivx-sub"><i class="fa fa-building-o"></i> {{ $branch?->name ?? 'No branch selected' }} · {{ date('d M Y') }}</div>
            </div>
            <div class="ivx-pick-field">
                <i class="fa fa-search"></i>
                <input type="text" wire:model.live.debounce.300ms="search" autocomplete="off"
                    placeholder="Search employee, product, barcode or batch…">
                <span wire:loading wire:target="search" class="spinner-border spinner-border-sm text-muted"></span>
            </div>
            <select class="form-select form-select-sm" wire:model.live="limit" title="Employees per page">
                @foreach ([10, 25, 50, 100] as $size)
                    <option value="{{ $size }}">{{ $size }} / page</option>
                @endforeach
            </select>
            <div class="ivx-stats ms-lg-2">
                <div>
                    <div class="ivx-k">Employees</div>
                    <div class="v">{{ $totals['employees'] }}</div>
                </div>
                <div>
                    <div class="ivx-k">Lines</div>
                    <div class="v">{{ $totals['lines'] }}</div>
                </div>
                <div>
                    <div class="ivx-k">Units</div>
                    <div class="v">{{ number_format($totals['units'], 3) }}</div>
                </div>
                <div>
                    <div class="ivx-k">Value</div>
                    <div class="v">{{ number_format($totals['value'], 2) }}</div>
                </div>
            </div>
            <a href="{{ route('inventory::employee-transfer') }}" class="ivx-btn ivx-btn-pri"><i class="fa fa-exchange"></i> New Transfer</a>
        </div>

        @if ($employees->isEmpty())
            <div class="ivx-empty">
                <div class="big"><i class="fa fa-users"></i></div>
                @if (trim($search) !== '')
                    <h4>No match for “{{ $search }}”</h4>
                    <p>No employee or product in {{ $branch?->name }} matches the search.</p>
                @else
                    <h4>No stock with employees</h4>
                    <p>Everything in {{ $branch?->name }} is still in branch stock.</p>
                @endif
            </div>
        @else
            <div class="table-responsive">
                <table class="ivx-led">
                    <thead>
                        <tr>
                            <th style="width: 1%;">#</th>
                            <th>Product</th>
                            <th>Barcode</th>
                            <th>Batch</th>
                            <th class="e">Held</th>
                            <th class="e">Unit cost</th>
                            <th class="e">Value</th>
                            <th>Last moved</th>
                            <th style="width: 1%;"></th>
                        </tr>
                    </thead>
                    @foreach ($employees as $employee)
                        @php
                            $units = $employee->inventories->sum('quantity');
                            $value = $employee->inventories->sum(fn($row) => $row->quantity * $row->cost);
                        @endphp
                        <tbody wire:key="emp-{{ $employee->id }}">
                            <tr class="grp">
                                <td colspan="9">
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <img src="{{ $employee->photo_url }}" alt="" class="ivx-av ivx-av-sm">
                                        <span class="nm">{{ $employee->name }}</span>
                                        <span class="meta">{{ collect([$employee->designation?->name, $employee->code, $employee->mobile])->filter()->implode(' · ') }}</span>
                                        <span class="fig ms-auto">
                                            <b>{{ $employee->inventories->count() }}</b> item{{ $employee->inventories->count() === 1 ? '' : 's' }}
                                            · <b>{{ number_format($units, 3) }}</b> units
                                            · <b>{{ number_format($value, 2) }}</b>
                                        </span>
                                        <a href="{{ route('inventory::employee-transfer', ['employee_id' => $employee->id]) }}" class="ivx-btn ivx-btn-gho ms-2">
                                            <i class="fa fa-plus"></i> Transfer more
                                        </a>
                                    </div>
                                </td>
                            </tr>
                            @foreach ($employee->inventories as $row)
                                <tr class="item" wire:key="hold-{{ $row->id }}">
                                    <td class="muted num hide-sm">{{ $loop->iteration }}</td>
                                    <td class="pname">{{ $row->product?->name }}</td>
                                    <td class="mono">{{ $row->barcode }}</td>
                                    <td class="muted hide-sm">{{ $row->batch }}</td>
                                    <td class="e num fw-semibold">{{ number_format($row->quantity, 3) }}</td>
                                    <td class="e num muted hide-sm">{{ number_format($row->cost, 2) }}</td>
                                    <td class="e num fw-semibold">{{ number_format($row->cost * $row->quantity, 2) }}</td>
                                    <td class="muted hide-sm">{{ $row->updated_at?->format('d M Y') }}</td>
                                    <td class="e">
                                        <button type="button" class="ivx-btn ivx-btn-gho" wire:click="returnToBranch({{ $row->id }})"
                                            wire:loading.attr="disabled" wire:target="returnToBranch({{ $row->id }})"
                                            wire:confirm="Return all {{ number_format($row->quantity, 3) }} of {{ $row->product?->name }} from {{ $employee->name }} to {{ $branch?->name }}?">
                                            <i class="fa fa-reply"></i> Return
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    @endforeach
                </table>
            </div>
        @endif
    </div>

    <div class="mt-3">
        {{ $employees->links() }}
    </div>
</div>
