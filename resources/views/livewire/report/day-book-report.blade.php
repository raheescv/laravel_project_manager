<div>
    <div class="card-header bg-white">
        <div class="row g-3">
            <div class="col-md-4 d-flex align-items-center">
                <div class="btn-group">
                    @can('report.day book export')
                        <button class="btn btn-sm btn-outline-primary" title="Export as Excel" wire:click="export()">
                            <i class="demo-pli-file-excel me-1"></i> Export
                        </button>
                    @endcan
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="offcanvas" data-bs-target="#dayBookColumnVisibility" aria-controls="dayBookColumnVisibility" title="Columns">
                        <i class="fa fa-columns me-1"></i> Columns
                    </button>
                </div>
            </div>
            <div class="col-md-8">
                <div class="d-flex gap-2 justify-content-md-end align-items-center">
                    <div class="form-group">
                        <select wire:model.live="limit" class="form-select form-select-sm">
                            <option value="10">10 rows</option>
                            <option value="20">20 rows</option>
                            <option value="50">50 rows</option>
                            <option value="100">100 rows</option>
                            <option value="200">200 rows</option>
                            <option value="500">500 rows</option>
                            <option value="1000">1000 rows</option>
                        </select>
                    </div>
                    <div class="form-group" style="width: 250px;">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text border-end-0">
                                <i class="demo-pli-magnifi-glass"></i>
                            </span>
                            <input type="text" wire:model.live="search" class="form-control border-start-0" placeholder="Search entries..." autofocus>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <hr class="mt-3 mb-0">
        {{-- filter area --}}
        <div class="col-12 mt-3">
            <div class="bg-light rounded-3 border shadow-sm">
                <div class="p-3">
                    <div class="row g-3">
                        <div class="col-md-3">
                            <div class="form-group">
                                <label class="form-label text-muted fw-semibold small mb-2" for="from_date">
                                    <i class="demo-psi-calendar-4 me-1"></i> From Date
                                </label>
                                {{ html()->date('from_date')->value('')->class('form-control form-control-sm')->id('from_date')->attribute('wire:model.live', 'from_date') }}
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="form-group">
                                <label class="form-label text-muted fw-semibold small mb-2" for="to_date">
                                    <i class="demo-psi-calendar-4 me-1"></i> To Date
                                </label>
                                {{ html()->date('to_date')->value('')->class('form-control form-control-sm')->id('to_date')->attribute('wire:model.live', 'to_date') }}
                            </div>
                        </div>
                        <div class="col-md-3" wire:ignore>
                            <div class="form-group">
                                <label class="form-label text-muted fw-semibold small mb-2" for="account_id">
                                    <i class="demo-psi-building me-1"></i> Account
                                </label>
                                {{ html()->select('account_id', [])->value('')->class('select-account_id-list')->id('account_id')->placeholder('All Accounts') }}
                            </div>
                        </div>
                        <div class="col-md-3" wire:ignore>
                            <div class="form-group">
                                <label class="form-label text-muted fw-semibold small mb-2" for="branch_id">
                                    <i class="demo-psi-home me-1"></i> Branch
                                </label>
                                {{ html()->select('branch_id', [session('branch_id') => session('branch_name')])->value(session('branch_id'))->class('select-assigned-branch_id-list')->id('branch_id')->placeholder('All Branches') }}
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="card-body px-0 pb-0">
        <div class="table-responsive">
            <table class="table table-striped table-hover table-sm align-middle mb-0 border-bottom table-sm">
                <thead class="bg-light text-nowrap">
                    <tr>
                        <th class="ps-3">
                            <div class="d-flex align-items-center">
                                <div class="form-check me-2">
                                    <input type="checkbox" class="form-check-input" wire:model.live="selectAll" id="selectAll">
                                    <label class="form-check-label" for="selectAll"></label>
                                </div>
                                <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="journal_entries.id" label="#" />
                            </div>
                        </th>
                        @if ($visibleColumns['date'])
                            <th> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="journal_entries.date" label="date" /> </th>
                        @endif
                        @if ($visibleColumns['account_name'])
                            <th class="text-nowrap"> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="accounts.name" label="account name" /> </th>
                        @endif
                        @if ($visibleColumns['description'])
                            <th> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="journal_entries.description" label="description" /> </th>
                        @endif
                        @if ($visibleColumns['reference_number'])
                            <th class="text-nowrap"> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="journal_entries.reference_number" label="reference no" /> </th>
                        @endif
                        @if ($visibleColumns['remarks'])
                            <th> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="journal_entries.remarks" label="remarks" /> </th>
                        @endif
                        @if ($visibleColumns['journal_remarks'])
                            <th class="text-nowrap"> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="journal_entries.journal_remarks" label="journal remarks" /> </th>
                        @endif
                        @if ($visibleColumns['debit'])
                            <th class="text-nowrap text-end"> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="journal_entries.debit" label="debit" /> </th>
                        @endif
                        @if ($visibleColumns['credit'])
                            <th class="text-nowrap text-end"> <x-sortable-header :direction="$sortDirection" :sortField="$sortField" field="journal_entries.credit" label="credit" /> </th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($data as $item)
                        <tr>
                            <td class="ps-3">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="form-check mb-0">
                                        <input type="checkbox" class="form-check-input" value="{{ $item->id }}" wire:model.live="selected">
                                    </div>
                                    <span class="text-muted">#{{ $item->id }}</span>
                                </div>
                            </td>
                            @if ($visibleColumns['date'])
                                <td class="text-nowrap">
                                    <div class="d-flex align-items-center gap-2">
                                        <i class="demo-psi-calendar-4 fs-5 text-primary"></i>
                                        <span>{{ systemDate($item->date) }}</span>
                                    </div>
                                </td>
                            @endif
                            @if ($visibleColumns['account_name'])
                                <td class="text-nowrap">
                                    <div class="d-flex align-items-center gap-2">
                                        <i class="demo-psi-building fs-5 text-warning"></i>
                                        <a href="{{ route('account::view', $item->account_id) }}?from_date={{ $from_date }}&to_date={{ $to_date }}" class="text-decoration-none fw-semibold">
                                            {{ $item->account_name }}
                                        </a>
                                    </div>
                                </td>
                            @endif
                            @if ($visibleColumns['description'])
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        @if ($item->model)
                                            <span class="badge bg-info bg-opacity-10 text-info">{{ $item->model }}</span>
                                        @endif
                                        @if ($item->journal_model)
                                            <span class="badge bg-secondary bg-opacity-10 text-secondary">{{ $item->journal_model }}</span>
                                        @endif
                                        @php
                                            [$documentRoute, $documentId] = match ($item->model) {
                                                'Sale' => ['sale::view', $item->model_id],
                                                'SalePayment' => ['sale::view', $item->journal?->model_id],
                                                'SaleReturn' => ['sale_return::view', $item->model_id],
                                                'SaleReturnPayment' => ['sale_return::view', $item->journal?->model_id],
                                                default => [null, null],
                                            };
                                        @endphp
                                        @if ($documentRoute && $documentId)
                                            <a target="_blank" href="{{ route($documentRoute, $documentId) }}" class="text-primary text-decoration-none">{{ $item->description }}</a>
                                        @else
                                            <span>{{ $item->description }}</span>
                                        @endif
                                    </div>
                                </td>
                            @endif
                            @if ($visibleColumns['reference_number'])
                                <td class="text-nowrap">
                                    <span class="text-muted">{{ $item->reference_number ?? '_' }}</span>
                                </td>
                            @endif
                            @if ($visibleColumns['remarks'])
                                <td>
                                    <span class="text-muted">{{ $item->remarks ?? '_' }}</span>
                                </td>
                            @endif
                            @if ($visibleColumns['journal_remarks'])
                                <td>
                                    <span class="text-muted">{{ $item->journal_remarks ?? '_' }}</span>
                                </td>
                            @endif
                            @if ($visibleColumns['debit'])
                                <td>
                                    <div class="text-end fw-medium">{{ $item->debit != 0 ? currency($item->debit) : '_' }}</div>
                                </td>
                            @endif
                            @if ($visibleColumns['credit'])
                                <td>
                                    <div class="text-end fw-medium">{{ $item->credit != 0 ? currency($item->credit) : '_' }}</div>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="table-group-divider">
                    <tr class="bg-light">
                        @php
                            $labelSpan = 1 + count(array_filter(\Illuminate\Support\Arr::except($visibleColumns, ['debit', 'credit'])));
                        @endphp
                        <th colspan="{{ $labelSpan }}" class="ps-3"><strong>TOTALS</strong></th>
                        @if ($visibleColumns['debit'])
                            <th>
                                <div class="text-end fw-bold">{{ currency($total['debit']) }}</div>
                            </th>
                        @endif
                        @if ($visibleColumns['credit'])
                            <th>
                                <div class="text-end fw-bold">{{ currency($total['credit']) }}</div>
                            </th>
                        @endif
                    </tr>
                </tfoot>
            </table>
        </div>
        {{ $data->links() }}
    </div>
    @push('scripts')
        <script>
            $(document).ready(function() {
                $('#account_id').on('change', function(e) {
                    const value = $(this).val() || null;
                    @this.set('account_id', value);
                });
                $('#branch_id').on('change', function(e) {
                    const value = $(this).val() || null;
                    @this.set('branch_id', value);
                });
            });
        </script>
    @endpush
</div>
