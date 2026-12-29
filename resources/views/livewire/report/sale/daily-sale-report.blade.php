{{--
    Daily Sale Report — Bootstrap 5.3 / Nifty theme classes only, no custom stylesheet.
    Three tables off one set of rows: value, item quantity, mode of payment.
--}}
<div>
    @php
        $groupLabel = \App\Support\Sale\DailySaleReport::GROUPS[$group_by] ?? 'User';
        $period = $from_date === $to_date ? \Carbon\Carbon::parse($from_date)->format('l, d M Y') : systemDate($from_date).' – '.systemDate($to_date);
        $qty = fn ($value) => preg_replace('/\.?0+$/', '', number_format((float) $value, 3));
        $share = fn ($value, $of) => $of > 0 ? max(0, min(100, ($value / $of) * 100)) : 0;
        $tones = ['primary', 'info', 'success', 'warning', 'danger', 'dark'];
        $hasReturns = $totals['returns_count'] > 0;
        $hasTips = $totals['tips'] != 0;
        $mix = collect($paymentColumns)
            ->map(fn ($column) => ['label' => $column['label'], 'amount' => $totals['payments'][$column['key']]])
            ->push(['label' => 'Credit', 'amount' => $totals['credit']])
            ->filter(fn ($part) => round($part['amount'], 2) != 0)
            ->sortByDesc('amount')
            ->values();
        $mixTotal = $mix->sum(fn ($part) => max(0, $part['amount']));
        $isFiltered = $preset !== 'today' || $branch_id || $user_id || $group_by !== 'user';
    @endphp

    <!-- FILTERS -->
    <div class="card mb-3">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-icon btn-sm btn-outline-secondary" wire:click="shift(-1)" title="Previous" aria-label="Previous period"><i class="fa fa-chevron-left"></i></button>
                    <div class="lh-sm px-1">
                        <h4 class="mb-1">{{ $period }}</h4>
                        <div class="text-body-secondary small">Completed sales less returns, by {{ Str::lower($groupLabel) }}</div>
                    </div>
                    <button type="button" class="btn btn-icon btn-sm btn-outline-secondary" wire:click="shift(1)" title="Next" aria-label="Next period" @disabled($to_date >= now()->toDateString())><i class="fa fa-chevron-right"></i></button>
                    <div wire:loading class="spinner-border spinner-border-sm text-primary ms-2" role="status"><span class="visually-hidden">Loading…</span></div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-success" wire:click="exportExcel" wire:loading.attr="disabled" wire:target="exportExcel">
                        <i class="fa fa-file-excel-o me-1"></i> Excel
                    </button>
                    <button type="button" class="btn btn-sm btn-danger" wire:click="exportPdf" wire:loading.attr="disabled" wire:target="exportPdf">
                        <i class="fa fa-file-pdf-o me-1"></i> PDF
                    </button>
                </div>
            </div>

            <div class="d-flex flex-wrap align-items-end gap-3 mt-3 pt-3 border-top">
                <div>
                    <div class="small fw-semibold text-body-secondary mb-1">Period</div>
                    <div class="d-flex flex-wrap gap-1" role="group" aria-label="Quick period">
                        @foreach (\App\Livewire\Report\Sale\DailySaleReport::PRESETS as $key => $label)
                            <button type="button" class="btn btn-sm rounded-pill px-3 {{ $preset === $key ? 'btn-primary' : 'btn-outline-secondary' }}" wire:click="setRange('{{ $key }}')" aria-pressed="{{ $preset === $key ? 'true' : 'false' }}">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="col-12 col-sm-auto">
                    <div class="small fw-semibold text-body-secondary mb-1">Dates</div>
                    <div class="input-group input-group-sm">
                        <input type="date" class="form-control" wire:model.live="from_date" aria-label="From date">
                        <span class="input-group-text">to</span>
                        <input type="date" class="form-control" wire:model.live="to_date" aria-label="To date">
                    </div>
                </div>
                <div class="col-12 col-sm-auto">
                    <label class="small fw-semibold text-body-secondary mb-1" for="daily_sale_branch">Branch</label>
                    <select id="daily_sale_branch" class="form-select form-select-sm" style="min-width: 160px" wire:model.live="branch_id">
                        <option value="">All branches</option>
                        @foreach ($branches as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-sm-auto">
                    <label class="small fw-semibold text-body-secondary mb-1" for="daily_sale_user">User</label>
                    <select id="daily_sale_user" class="form-select form-select-sm" style="min-width: 160px" wire:model.live="user_id">
                        <option value="">All users</option>
                        @foreach ($users as $id => $name)
                            <option value="{{ $id }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <div class="small fw-semibold text-body-secondary mb-1">Show by</div>
                    <div class="btn-group btn-group-sm" role="group" aria-label="Show by">
                        @foreach (\App\Support\Sale\DailySaleReport::GROUPS as $key => $label)
                            <button type="button" class="btn {{ $group_by === $key ? 'btn-primary' : 'btn-outline-secondary' }}" wire:click="$set('group_by', '{{ $key }}')" aria-pressed="{{ $group_by === $key ? 'true' : 'false' }}">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>
                @if ($isFiltered)
                    <button type="button" class="btn btn-sm btn-link text-decoration-none px-0" wire:click="resetFilters"><i class="fa fa-refresh me-1"></i>Reset</button>
                @endif
            </div>
        </div>
    </div>

    <!-- KEY FIGURES -->
    <div class="row row-cols-2 row-cols-lg-4 g-3 mb-3">
        @foreach ([
            ['Net sales', currency($totals['net']), $hasReturns ? currency($totals['returns']).' returned' : 'No returns', 'fa-line-chart', 'primary'],
            ['Bills', number_format($totals['bills']), $totals['bills'] ? 'Average '.currency($totals['sales'] / $totals['bills']) : 'No bills', 'fa-file-text-o', 'info'],
            ['Received', currency($totals['received']), $hasTips ? 'Includes tips '.currency($totals['tips']) : 'Paid on these bills', 'fa-money', 'success'],
            ['Credit', currency($totals['credit']), 'Not yet paid', 'fa-clock-o', 'warning'],
        ] as [$label, $value, $hint, $icon, $tone])
            <div class="col">
                <div class="card h-100">
                    <div class="card-body d-flex align-items-center gap-3 p-3">
                        <span class="d-none d-sm-inline-flex align-items-center justify-content-center rounded-3 bg-{{ $tone }}-subtle text-{{ $tone }}-emphasis fs-5 flex-shrink-0" style="width: 44px; height: 44px"><i class="fa {{ $icon }}"></i></span>
                        <div class="lh-sm overflow-hidden">
                            <div class="small text-body-secondary">{{ $label }}</div>
                            <div class="fs-5 fw-bold text-body-emphasis text-nowrap my-1">{{ $value }}</div>
                            <div class="small text-body-secondary text-truncate">{{ $hint }}</div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    @if (! $rows)
        <div class="card">
            <div class="card-body text-center text-body-secondary py-5">
                <i class="fa fa-folder-open-o fa-2x d-block mb-2 opacity-50"></i>
                <div class="fw-semibold">No sales for this period</div>
                <small>Try another day or clear the filters.</small>
            </div>
        </div>
    @else
        <div wire:loading.class="opacity-50">
            <div class="row g-3 mb-3">
                <!-- SALES BY VALUE -->
                <div class="col-xl-7">
                    <div class="card h-100">
                        <div class="card-header">
                            <h5 class="card-title mb-0"><i class="fa fa-user text-primary me-2"></i>Sales by {{ $groupLabel }}</h5>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="small text-uppercase">
                                        <tr>
                                            <th class="ps-3">{{ $groupLabel }}</th>
                                            <th class="text-end">Bills</th>
                                            @if ($hasReturns)
                                                <th class="text-end">Sales</th>
                                                <th class="text-end">Returns</th>
                                            @endif
                                            <th class="text-end {{ $hasTips ? '' : 'pe-3 pe-sm-2' }}">Total sales</th>
                                            @if ($hasTips)
                                                <th class="text-end">Tips</th>
                                            @endif
                                            <th class="pe-3 d-none d-sm-table-cell" style="min-width: 140px">Share</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($rows as $row)
                                            <tr wire:key="sales-{{ $group_by }}-{{ $row['id'] }}">
                                                <td class="ps-3 fw-semibold text-nowrap">{{ $row['name'] }}</td>
                                                <td class="text-end">{{ number_format($row['bills']) }}</td>
                                                @if ($hasReturns)
                                                    <td class="text-end text-nowrap">{{ currency($row['sales']) }}</td>
                                                    <td class="text-end text-nowrap {{ $row['returns'] != 0 ? 'text-warning-emphasis' : 'text-body-tertiary' }}">{{ $row['returns'] != 0 ? '−'.currency($row['returns']) : '—' }}</td>
                                                @endif
                                                <td class="text-end text-nowrap fw-bold">{{ currency($row['net']) }}</td>
                                                @if ($hasTips)
                                                    <td class="text-end text-nowrap {{ $row['tips'] != 0 ? '' : 'text-body-tertiary' }}">{{ $row['tips'] != 0 ? currency($row['tips']) : '—' }}</td>
                                                @endif
                                                <td class="pe-3 d-none d-sm-table-cell">
                                                    <div class="d-flex align-items-center gap-2">
                                                        <div class="progress flex-grow-1" role="progressbar" aria-label="Share of net sales" aria-valuenow="{{ round($share($row['net'], $totals['net'])) }}" aria-valuemin="0" aria-valuemax="100" style="height: 6px">
                                                            <div class="progress-bar" style="width: {{ $share($row['net'], $totals['net']) }}%"></div>
                                                        </div>
                                                        <small class="text-body-secondary text-end" style="min-width: 44px">{{ number_format($share($row['net'], $totals['net']), 1) }}%</small>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot>
                                        <tr class="fw-bold table-active">
                                            <td class="ps-3">Total</td>
                                            <td class="text-end">{{ number_format($totals['bills']) }}</td>
                                            @if ($hasReturns)
                                                <td class="text-end text-nowrap">{{ currency($totals['sales']) }}</td>
                                                <td class="text-end text-nowrap text-warning-emphasis">−{{ currency($totals['returns']) }}</td>
                                            @endif
                                            <td class="text-end text-nowrap">{{ currency($totals['net']) }}</td>
                                            @if ($hasTips)
                                                <td class="text-end text-nowrap">{{ currency($totals['tips']) }}</td>
                                            @endif
                                            <td class="pe-3 d-none d-sm-table-cell"></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- PAYMENT MIX -->
                <div class="col-xl-5">
                    <div class="card h-100">
                        <div class="card-header">
                            <h5 class="card-title mb-0"><i class="fa fa-pie-chart text-primary me-2"></i>Payment mix</h5>
                        </div>
                        <div class="card-body">
                            <div class="progress-stacked mb-3">
                                @foreach ($mix as $index => $part)
                                    <div class="progress" role="progressbar" aria-label="{{ $part['label'] }}" aria-valuenow="{{ round($share($part['amount'], $mixTotal)) }}" aria-valuemin="0" aria-valuemax="100" style="width: {{ $share($part['amount'], $mixTotal) }}%">
                                        <div class="progress-bar bg-{{ $tones[$index] ?? 'secondary' }}"></div>
                                    </div>
                                @endforeach
                            </div>
                            @foreach ($mix as $index => $part)
                                <div class="d-flex align-items-center gap-2 py-2 {{ $loop->last ? '' : 'border-bottom' }}">
                                    <span class="rounded-circle bg-{{ $tones[$index] ?? 'secondary' }} flex-shrink-0" style="width: 10px; height: 10px"></span>
                                    <span class="text-truncate">{{ $part['label'] }}</span>
                                    <span class="ms-auto text-nowrap fw-semibold text-body-emphasis">{{ currency($part['amount']) }}</span>
                                    <small class="text-body-secondary text-end" style="min-width: 48px">{{ number_format($share($part['amount'], $mixTotal), 1) }}%</small>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <!-- ITEM QUANTITY -->
            <div class="card mb-3" x-data="{ editing: false }">
                <div class="card-header d-flex flex-wrap align-items-center gap-2">
                    <h5 class="card-title mb-0 me-auto"><i class="fa fa-cubes text-primary me-2"></i>Item quantity by {{ $groupLabel }}</h5>
                    <div class="btn-group btn-group-sm" role="group" aria-label="Item columns">
                        @foreach (\App\Support\Sale\DailySaleReport::ITEM_MODES as $key => $label)
                            <button type="button" class="btn {{ $item_mode === $key ? 'btn-primary' : 'btn-outline-secondary' }}" wire:click="$set('item_mode', '{{ $key }}')" aria-pressed="{{ $item_mode === $key ? 'true' : 'false' }}">{{ $label }}</button>
                        @endforeach
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" x-on:click="editing = ! editing" x-bind:aria-expanded="editing"><i class="fa fa-pencil me-1"></i>Edit my columns</button>
                </div>
                <div class="card-body border-bottom bg-body-tertiary" x-show="editing" x-cloak>
                    <form wire:submit="saveCustomItems" x-on:submit="editing = false">
                        <label class="fw-semibold mb-1" for="daily_sale_custom_items">My columns</label>
                        <div class="input-group">
                            <input type="text" id="daily_sale_custom_items" class="form-control" wire:model="custom_items" placeholder="Raw Milk, Gaymer, Cheese">
                            <button type="submit" class="btn btn-primary">Save</button>
                        </div>
                        <small class="text-body-secondary">Separate with commas. Each column adds up every product with that word in its name; the rest go to Other. Saved for everyone.</small>
                    </form>
                </div>
                <div class="card-body p-0">
                    @if ($item_mode === 'custom' && trim($custom_items) === '')
                        <div class="px-3 py-2 small text-body-secondary border-bottom">No columns of your own yet, so everything is under Other. Use “Edit my columns” to add some.</div>
                    @endif
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="small text-uppercase">
                                <tr>
                                    <th class="ps-3">{{ $groupLabel }}</th>
                                    @foreach ($itemColumns as $column)
                                        <th class="text-end" title="{{ implode(', ', $column['products']) }}">{{ $column['label'] }}</th>
                                    @endforeach
                                    <th class="text-end pe-3">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rows as $row)
                                    <tr wire:key="items-{{ $group_by }}-{{ $row['id'] }}">
                                        <td class="ps-3 fw-semibold text-nowrap">{{ $row['name'] }}</td>
                                        @foreach ($itemColumns as $column)
                                            <td class="text-end {{ $row['items'][$column['key']] != 0 ? '' : 'text-body-tertiary' }}">{{ $qty($row['items'][$column['key']]) }}</td>
                                        @endforeach
                                        <td class="text-end fw-bold pe-3">{{ $qty($row['quantity']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr class="fw-bold table-active">
                                    <td class="ps-3">Total</td>
                                    @foreach ($itemColumns as $column)
                                        <td class="text-end">{{ $qty($totals['items'][$column['key']]) }}</td>
                                    @endforeach
                                    <td class="text-end pe-3">{{ $qty($totals['quantity']) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>

            <!-- MODE OF PAYMENT -->
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0"><i class="fa fa-credit-card text-primary me-2"></i>Sales by mode of payment</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="small text-uppercase">
                                <tr>
                                    <th class="ps-3">{{ $groupLabel }}</th>
                                    @foreach ($paymentColumns as $column)
                                        <th class="text-end">{{ $column['label'] }}</th>
                                    @endforeach
                                    <th class="text-end">Credit</th>
                                    <th class="text-end pe-3">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rows as $row)
                                    <tr wire:key="payments-{{ $group_by }}-{{ $row['id'] }}">
                                        <td class="ps-3 fw-semibold text-nowrap">{{ $row['name'] }}</td>
                                        @foreach ($paymentColumns as $column)
                                            <td class="text-end text-nowrap {{ $row['payments'][$column['key']] != 0 ? '' : 'text-body-tertiary' }}">{{ currency($row['payments'][$column['key']]) }}</td>
                                        @endforeach
                                        <td class="text-end text-nowrap {{ $row['credit'] != 0 ? 'text-warning-emphasis' : 'text-body-tertiary' }}">{{ currency($row['credit']) }}</td>
                                        <td class="text-end text-nowrap fw-bold pe-3">{{ currency($row['payment_total']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr class="fw-bold table-active">
                                    <td class="ps-3">Total</td>
                                    @foreach ($paymentColumns as $column)
                                        <td class="text-end text-nowrap">{{ currency($totals['payments'][$column['key']]) }}</td>
                                    @endforeach
                                    <td class="text-end text-nowrap">{{ currency($totals['credit']) }}</td>
                                    <td class="text-end text-nowrap pe-3">{{ currency($totals['payment_total']) }}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
                <div class="card-footer small text-body-secondary">
                    Payments on this period's bills, less refunds{{ $hasTips ? ', including tips' : '' }}. Money received for older bills is not included.
                </div>
            </div>
        </div>
    @endif
</div>
