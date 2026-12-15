<?php

namespace App\Livewire\RentOut\Tabs;

use App\Helpers\Facades\RentOutTransactionHelper;
use App\Models\RentOut;
use App\Models\RentOutService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class ServiceChargeModal extends Component
{
    public ?int $rentOutId = null;

    public $date = '';

    public $startDate = '';

    public $endDate = '';

    public $noOfDays = 0;

    public $noOfMonths = 0;

    public $unitSize = 0;

    public $perSqMeterPrice = 10;

    public $perDayPrice = 0;

    public $unitAmount = 0;

    #[Locked]
    public $balconySize = 0;

    public $balconyPerSqMeterPrice = 5;

    public $balconyPerDayPrice = 0;

    public $balconyAmount = 0;

    /** Unit amount plus balcony amount: what the customer is charged. */
    public $amount = 0;

    public $remark = '';

    public $description = '';

    #[On('open-service-charge-modal')]
    public function openModal($rentOutId)
    {
        $this->rentOutId = $rentOutId;
        $rentOut = RentOut::with('property')->findOrFail($rentOutId);

        $this->date = now()->format('Y-m-d');
        $this->startDate = $rentOut->start_date->format('Y-m-d');
        $this->endDate = now()->endOfYear()->format('Y-m-d');
        $this->unitSize = (float) ($rentOut->property->size ?? 0);
        $this->perSqMeterPrice = 10;
        $this->balconySize = (float) ($rentOut->property->balcony_size ?? 0);
        $this->balconyPerSqMeterPrice = 5;
        $this->remark = '';

        $this->calculateFields();
        $this->resetValidation();
        $this->dispatch('ToggleServiceChargeModal');
    }

    public function updated($key, $value)
    {
        if (in_array($key, ['startDate', 'endDate', 'perSqMeterPrice', 'unitSize', 'balconyPerSqMeterPrice'])) {

            if (in_array($key, ['perSqMeterPrice', 'balconyPerSqMeterPrice'])) {
                if (! is_numeric($value)) {
                    $this->{$key} = 0;
                }
            }
            $this->calculateFields();
        }
    }

    protected function calculateFields(): void
    {
        $start = Carbon::parse($this->startDate);
        $end = Carbon::parse($this->endDate);

        $this->noOfDays = max($start->diffInDays($end) + 1, 0);
        $this->noOfMonths = round($this->noOfDays / 30);
        $this->perDayPrice = $this->perDayPriceFor($this->unitSize, $this->perSqMeterPrice);
        $this->unitAmount = round($this->noOfDays * $this->perDayPrice, 2);
        $this->balconyPerDayPrice = $this->perDayPriceFor($this->balconySize, $this->balconyPerSqMeterPrice);
        $this->balconyAmount = round($this->noOfDays * $this->balconyPerDayPrice, 2);
        $this->amount = round($this->unitAmount + $this->balconyAmount, 2);

        $startDate = systemDate($this->startDate);
        $endDate = systemDate($this->endDate);
        $this->description = 'Service charge for the period '.$startDate.' to '.$endDate;
    }

    /** A monthly price per sq meter, spread over the year as a daily price for the whole area. */
    protected function perDayPriceFor(float $size, float $perSqMeterPrice): float
    {
        return round($size * $perSqMeterPrice * 12 / 365, 2);
    }

    protected $rules = [
        'date' => 'required|date',
        'startDate' => 'required|date',
        'endDate' => 'required|date',
        'amount' => 'required|numeric|min:0.01',
        'perSqMeterPrice' => 'required|numeric|min:0.01',
        'balconyPerSqMeterPrice' => 'required|numeric|min:0',
    ];

    protected $messages = [
        'date.required' => 'Date is required.',
        'startDate.required' => 'Start date is required.',
        'endDate.required' => 'End date is required.',
        'amount.min' => 'Amount must be greater than zero.',
        'perSqMeterPrice.min' => 'Per sq meter price must be greater than zero.',
        'balconyPerSqMeterPrice.min' => 'Balcony per sq meter price cannot be negative.',
    ];

    public function save()
    {
        abort_unless(auth()->user()?->can('rent out service.create'), 403);
        $this->validate();

        try {
            DB::beginTransaction();

            $rentOut = RentOut::findOrFail($this->rentOutId);

            $hasBalcony = $this->balconySize > 0;

            // Store as a RentOutService record
            /** @var RentOutService $service */
            $service = RentOutService::create([
                'tenant_id' => $rentOut->tenant_id,
                'branch_id' => $rentOut->branch_id,
                'rent_out_id' => $this->rentOutId,
                'name' => 'Service Charge',
                'amount' => $this->amount,
                'description' => $this->description,
                'start_date' => $this->startDate,
                'end_date' => $this->endDate,
                'no_of_days' => $this->noOfDays,
                'no_of_months' => $this->noOfMonths,
                'unit_size' => $this->unitSize,
                'per_square_meter_price' => $this->perSqMeterPrice,
                'per_day_price' => $this->perDayPrice,
                'balcony_size' => $hasBalcony ? $this->balconySize : null,
                'balcony_per_square_meter_price' => $hasBalcony ? $this->balconyPerSqMeterPrice : null,
                'balcony_per_day_price' => $hasBalcony ? $this->balconyPerDayPrice : null,
                'balcony_amount' => $hasBalcony ? $this->balconyAmount : null,
                'reason' => 'Service Charge',
                'remark' => $this->remark,
                'created_by' => Auth::id(),
            ]);

            // Store as RentOutTransaction (debit entry — charge to customer, no payment yet)
            $response = RentOutTransactionHelper::storeServiceCharge(
                $this->rentOutId,
                $this->date,
                $this->amount,
                $service->id,
                $this->remark ?: $this->description
            );

            if (! $response['success']) {
                throw new \Exception($response['message']);
            }

            DB::commit();
            $this->dispatch('ToggleServiceChargeModal');
            $this->dispatch('rent-out-updated');
            $this->dispatch('success', message: 'Service charge added successfully.');
        } catch (\Exception $e) {
            DB::rollback();
            $this->dispatch('error', message: $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.rent-out.tabs.service-charge-modal');
    }
}
