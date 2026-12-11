<div>
    <x-report.studio />

    <style>
        .wrx a.btn-x { text-decoration: none; }
        .wrx .btn-x.line { background: transparent; border: 1px solid var(--wrx-line); color: var(--wrx-ink); }
        .wrx .btn-x.line:hover { border-color: var(--wrx-ac); color: var(--wrx-ac); }
        .wrx .btn-x.is-off { opacity: .45; pointer-events: none; }
        .wrx .btn-x.dl { padding: 0 11px; height: 30px; }
        .wrx table.wt.po { min-width: 860px; }
        .wrx .tools .search { max-width: none; }
        .wrx table.wt tfoot td { padding: 8px 12px; font-size: 12px; font-weight: 800; color: var(--wrx-ink); border-top: 1.5px solid var(--wrx-line); background: var(--wrx-line-soft); }
        .wrx table.wt tfoot td:first-child { border-inline-start: 3px solid transparent; }
    </style>

    @php
        $sortHead = fn (string $field, string $label) => '<button type="button" class="th-sort ' . ($sortField === $field ? 'is-on' : '') . '" wire:click="sortBy(\'' . $field . '\')">'
            . e($label) . ' <i class="fa fa-sort' . ($sortField === $field ? '-' . $sortDirection : '') . '"></i></button>';
        $qty = fn ($value) => rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
    @endphp

    <div class="wrx" wire:loading.class="is-busy">
        <div class="shell">
            {{-- ── Filter rail ─────────────────────────────────── --}}
            <aside class="rail">
                <div class="grp">
                    <h4>Service date</h4>
                    <div class="quick">
                        @foreach ($ranges as $key => $label)
                            <button type="button" class="{{ $activeRange === $key ? 'is-on' : '' }}" wire:click="setRange('{{ $key }}')">{{ $label }}</button>
                        @endforeach
                    </div>
                    <div class="f">
                        <label for="po_from">From</label>
                        <input type="date" id="po_from" wire:model.live="from_date">
                    </div>
                    <div class="f">
                        <label for="po_to">To</label>
                        <input type="date" id="po_to" wire:model.live="to_date" min="{{ $from_date }}">
                    </div>
                </div>

                <div class="grp">
                    <h4>Students</h4>
                    <div class="f">
                        <label for="po_branch">Branch</label>
                        <select id="po_branch" wire:model.live="branch_id">
                            <option value="">All branches</option>
                            @foreach ($branches as $branch)
                                <option value="{{ $branch->id }}">{{ $branch->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="f">
                        <label for="po_grade">Grade</label>
                        <select id="po_grade" wire:model.live="grade">
                            <option value="">All grades</option>
                            @foreach ($grades as $value)
                                <option value="{{ $value }}">{{ $value }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="f">
                        <label for="po_section">Class</label>
                        <select id="po_section" wire:model.live="section">
                            <option value="">All classes</option>
                            @foreach ($sections as $value)
                                <option value="{{ $value }}">{{ $value }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="rail-foot">
                    <button type="button" class="btn-x ghost" wire:click="resetFilters">Reset filters</button>
                </div>
            </aside>

            {{-- ── Main column ─────────────────────────────────── --}}
            <div class="main">
                <div class="wrxsum">
                    <div class="wrxsum__row">
                        <div class="stat hero">
                            <span class="stat__ic"><i class="fa fa-money"></i></span>
                            <div class="k">Value</div>
                            <div class="v">{{ currency($totals['total']) }}</div>
                        </div>
                        <div class="stat in">
                            <span class="stat__ic"><i class="fa fa-cutlery"></i></span>
                            <div class="k">Meals served</div>
                            <div class="v">{{ number_format($totals['orders']) }}</div>
                        </div>
                        <div class="stat">
                            <span class="stat__ic"><i class="fa fa-graduation-cap"></i></span>
                            <div class="k">Students</div>
                            <div class="v">{{ number_format($totals['students']) }}</div>
                        </div>
                        <div class="stat">
                            <span class="stat__ic"><i class="fa fa-cubes"></i></span>
                            <div class="k">Items</div>
                            <div class="v">{{ $qty($totals['quantity']) }}</div>
                        </div>
                        <div class="stat">
                            <span class="stat__ic"><i class="fa fa-calendar"></i></span>
                            <div class="k">Days</div>
                            <div class="v">{{ number_format($days) }}</div>
                        </div>
                        <div class="stat">
                            <span class="stat__ic"><i class="fa fa-line-chart"></i></span>
                            <div class="k">Avg per meal</div>
                            <div class="v">{{ currency($totals['orders'] ? $totals['total'] / $totals['orders'] : 0) }}</div>
                        </div>
                    </div>
                </div>

                <div class="tools">
                    <div class="search">
                        <i class="fa fa-search"></i>
                        <input type="text" id="po_search" wire:model.live.debounce.400ms="search" placeholder="Student, reg no, product or bill number" aria-label="Search pre-orders">
                    </div>
                    <span class="busy" wire:loading><i class="fa fa-refresh fa-spin"></i></span>
                    <div class="tools__end">
                        <a href="{{ $excelUrl }}" class="btn-x solid dl {{ $totals['orders'] ? '' : 'is-off' }}" title="Download the client pre-order summary as Excel">
                            <i class="fa fa-file-excel-o"></i> Excel
                        </a>
                        <a href="{{ $pdfUrl }}" target="_blank" rel="noopener" class="btn-x line dl {{ $totals['orders'] ? '' : 'is-off' }}" title="Open the client pre-order summary as a PDF">
                            <i class="fa fa-file-pdf-o"></i> PDF
                        </a>
                        <a href="{{ $kitchenUrl ?? '#' }}" target="_blank" rel="noopener" class="btn-x line dl {{ $kitchenUrl ? '' : 'is-off' }}"
                            title="{{ $kitchenUrl ? 'Kitchen list: students by class with what to prepare, one page per branch' : 'Pick a single day (Today or Tomorrow) to print the kitchen list' }}">
                            <i class="fa fa-print"></i> Kitchen list
                        </a>
                        <span class="tools__cnt">{{ number_format($rows->total()) }} {{ Str::plural('item', $rows->total()) }}</span>
                        <select wire:model.live="perPage" aria-label="Rows per page">
                            @foreach ([20, 50, 100, 200, 500] as $size)
                                <option value="{{ $size }}">{{ $size }} rows</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="tbl-wrap">
                    <table class="wt po">
                        <thead>
                            <tr>
                                <th>{!! $sortHead('date', 'Service date') !!}</th>
                                <th>{!! $sortHead('student', 'Student') !!}</th>
                                <th>{!! $sortHead('grade', 'Grade · Class') !!}</th>
                                <th>Category</th>
                                <th>{!! $sortHead('product', 'Product') !!}</th>
                                <th class="num">{!! $sortHead('quantity', 'Qty') !!}</th>
                                <th class="num">{!! $sortHead('value', 'Value') !!}</th>
                                <th>Bill</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($rows as $row)
                                <tr wire:key="po-{{ $row->sale_item_id }}">
                                    <td class="nowrap">
                                        {{ systemDate($row->date) }}
                                        <div class="sub">{{ Illuminate\Support\Carbon::parse($row->date)->format('l') }}</div>
                                    </td>
                                    <td class="nowrap">
                                        <a href="{{ route('student::view', $row->account_id) }}" class="nm">{{ $row->student_name }}</a>
                                        <div class="sub mono">{{ $row->admission_no ?: '—' }}</div>
                                    </td>
                                    <td class="nowrap">
                                        {{ $row->grade ?: '—' }}
                                        @if ($row->section)
                                            <div class="sub">Class {{ $row->section }}</div>
                                        @endif
                                    </td>
                                    <td class="nowrap">
                                        @if ($row->category_name)
                                            <span class="tag off">{{ $row->category_name }}</span>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td>{{ $row->product_name ?? 'Item no longer sold' }}</td>
                                    <td class="num nowrap">{{ $qty($row->quantity) }}</td>
                                    <td class="num nowrap bal">{{ currency($row->total) }}</td>
                                    <td class="nowrap">
                                        @can('sale.view')
                                            <a href="{{ route('sale::view', $row->sale_id) }}" class="nm mono" style="font-size: 11.5px">{{ $row->invoice_no }}</a>
                                        @else
                                            <span class="mono" style="font-size: 11.5px">{{ $row->invoice_no }}</span>
                                        @endcan
                                        <div class="sub">{{ $row->branch_name }}</div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8">
                                        <div class="empty">
                                            <div class="empty__ring"><i class="fa fa-cutlery"></i></div>
                                            <h4>No paid pre-orders match these filters</h4>
                                            <p>Try another day or a wider period, or clear the branch, grade and class.</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                        @if ($rows->total())
                            <tfoot>
                                <tr>
                                    <td colspan="5">Total · {{ number_format($totals['orders']) }} {{ Str::plural('meal', $totals['orders']) }}, {{ number_format($totals['students']) }} {{ Str::plural('student', $totals['students']) }}</td>
                                    <td class="num nowrap">{{ $qty($totals['quantity']) }}</td>
                                    <td class="num nowrap">{{ currency($totals['total']) }}</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>

                <div class="foot">
                    <span>
                        @if ($rows->total())
                            Showing {{ number_format($rows->firstItem()) }}–{{ number_format($rows->lastItem()) }} of {{ number_format($rows->total()) }}
                        @else
                            No rows
                        @endif
                    </span>
                    @if ($rows->hasPages())
                        {{ $rows->links() }}
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
