<?php

namespace App\Livewire\Report\Customer;

use App\Exports\CustomerReportExport;
use App\Models\Sale;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CustomerLocation extends Component
{
    use WithPagination;

    public $from_date;

    public $to_date;

    public $branch_id;

    public $dataPoints;

    public $customer_id;

    public $nationality;

    public $search = '';

    public $limit = 10;

    protected $listeners = ['CustomerLocationRefreshComponent' => 'filterChanged'];

    protected $paginationTheme = 'bootstrap';

    public function mount()
    {
        $this->from_date = date('Y-m-01');
        $this->to_date = date('Y-m-d');
    }

    public function filterChanged($from_date, $to_date, $customer_id = null, $nationality = null)
    {
        $this->customer_id = $customer_id;
        $this->nationality = $nationality;
        $this->from_date = $from_date;
        $this->to_date = $to_date;
        $this->resetPage();
    }

    protected function nationalityQuery(): Builder
    {
        return Sale::query()
            ->join('accounts', 'sales.account_id', '=', 'accounts.id')
            ->when($this->branch_id, fn ($q, $value) => $q->where('sales.branch_id', $value))
            ->when($this->customer_id, fn ($q, $value) => $q->where('account_id', $value))
            ->when($this->nationality, fn ($q, $value) => $q->where('accounts.nationality', $value))
            ->when($this->from_date ?? '', fn ($q, $value) => $q->whereDate('sales.date', '>=', date('Y-m-d', strtotime($value))))
            ->when($this->to_date ?? '', fn ($q, $value) => $q->whereDate('sales.date', '<=', date('Y-m-d', strtotime($value))))
            ->completed()
            ->whereNotNull('accounts.nationality')
            ->where('accounts.nationality', '!=', '')
            ->where('accounts.model', 'customer')
            ->selectRaw('accounts.nationality, COUNT(DISTINCT accounts.id) as customer_count')
            ->groupBy('accounts.nationality')
            ->orderByRaw('customer_count DESC');
    }

    public function export(): BinaryFileResponse
    {
        abort_unless(auth()->user()->can('report.customer'), 403);

        $nationalities = $this->nationalityQuery()->get();
        $totalCustomers = (int) $nationalities->sum('customer_count');

        $rows = $nationalities->map(fn ($item): array => [
            $item->nationality,
            (int) $item->customer_count,
            $totalCustomers > 0 ? round($item->customer_count / $totalCustomers * 100, 2) : 0,
        ])->all();

        return Excel::download(new CustomerReportExport(
            'Nationality Wise',
            ['Nationality', 'Customer Count', 'Percentage (%)'],
            $rows,
            ['Total', $totalCustomers, $totalCustomers > 0 ? 100 : 0],
            [2 => CustomerReportExport::MONEY],
        ), 'Customer_Nationality_Wise_'.now()->timestamp.'.xlsx');
    }

    public function render()
    {
        $query = $this->nationalityQuery();

        $total = clone $query;
        $this->dataPoints = [];
        $list = $total->orderBy('customer_count', 'DESC')->limit(10)->pluck('customer_count', 'nationality')->toArray();
        foreach ($list as $label => $value) {
            $this->dataPoints[] = [
                'label' => $label,
                'y' => $value,
            ];
        }
        $this->dispatch('updateCustomerLocationPieChart', $this->dataPoints);

        $data = $query->paginate($this->limit);

        return view('livewire.report.customer.customer-location', compact('data'));
    }
}
