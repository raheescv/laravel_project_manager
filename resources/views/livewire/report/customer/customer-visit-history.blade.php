<div>
    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-md-4">
            <div class="card bg-primary">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h4 class="mb-1 text-white">{{ $totalCustomers ?? 0 }}</h4>
                            <p class="text-white mb-0">Total Customers</p>
                        </div>
                        <i class="fa fa-users fa-2x text-white-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-md-4">
            <div class="card bg-success">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h4 class="mb-1 text-white">{{ $newCustomers ?? 0 }}</h4>
                            <p class="text-white mb-0">New Customers</p>
                        </div>
                        <i class="fa fa-user-plus fa-2x text-white-50"></i>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-md-4">
            <div class="card bg-info">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h4 class="mb-1 text-white">{{ $existingCustomers ?? 0 }}</h4>
                            <p class="text-white mb-0">Existing Customers</p>
                        </div>
                        <i class="fa fa-user fa-2x text-white-50"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card-body">
            <div class="d-flex justify-content-end mb-2">
                <button type="button" class="btn btn-sm btn-outline-success text-nowrap" title="Download as Excel" wire:click="export" wire:loading.attr="disabled" wire:target="export">
                    <i class="fa fa-file-excel-o me-1"></i> Excel
                </button>
            </div>
            <div class="table-responsive">
                <table class="table table-hover table-sm">
                    <thead>
                        <tr class="bg-primary">
                            <th class="text-white text-nowrap">Customer</th>
                            <th class="text-white">Mobile</th>
                            <th class="text-white">Nationality</th>
                            <th class="text-white text-nowrap">First Visit Date</th>
                            <th class="text-white text-end">Sales Total</th>
                            <th class="text-white text-end">Tailoring Total</th>
                            <th class="text-white text-end">Total</th>
                            <th class="text-white text-end">Sales Visits</th>
                            <th class="text-white text-end">Tailoring Visits</th>
                            <th class="text-white text-end">No Of Visits</th>
                            <th class="text-white">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($visits as $visit)
                            <tr>
                                <td>{{ $visit->name }}</td>
                                <td>{{ $visit->mobile }}</td>
                                <td>{{ $visit->nationality }}</td>
                                <td>{{ systemDate($visit->first_visit_date ?? '') }}</td>
                                <td class="text-end">{{ currency($visit->sale_total ?? 0) }}</td>
                                <td class="text-end">{{ currency($visit->tailoring_total ?? 0) }}</td>
                                <td class="text-end">{{ currency($visit->total) }}</td>
                                <td class="text-end">{{ $visit->sale_visits ?? 0 }}</td>
                                <td class="text-end">{{ $visit->tailoring_visits ?? 0 }}</td>
                                <td class="text-end">{{ $visit->visits }}</td>
                                <td>
                                    @if (! empty($visit->first_visit_date) && $visit->first_visit_date >= $from_date && $visit->first_visit_date <= $to_date)
                                        <span class="badge bg-success">New</span>
                                    @else
                                        <span class="badge bg-secondary">Existing</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-3">
                {{ $visits->links() }}
            </div>
        </div>
    </div>
    @push('scripts')
        <script>
            $(document).ready(function() {
                $('.table_change').on('change', function() {
                    let data = {
                        branch_id: $('#table_branch_id').val() || null,
                        customer_id: $('#customer_id').val() || null,
                        from_date: $('#from_date').val(),
                        to_date: $('#to_date').val(),
                        nationality: $('#nationality').val(),
                    };
                    Livewire.dispatch('customerVisitHistoryFilterChanged', data);
                });
            });
        </script>
    @endpush
</div>
