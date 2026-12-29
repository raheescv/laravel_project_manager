<?php

namespace App\Actions\Appointment;

use App\Actions\Sale\Item\DeleteAction as SaleItemDeleteAction;
use App\Actions\Sale\UpdateAction as SaleUpdateAction;
use App\Models\Account;
use App\Models\Appointment;
use App\Models\AppointmentItem;
use App\Models\Inventory;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Support\Sale\SaleItemRowMode;
use Exception;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Carries an edit of a checked-out appointment over to its sale: the client,
 * and per service the line, the product and who did it. The sale has no link
 * from a line to the service it came from, so each service the appointment
 * held before the edit claims the sale line of the same product (and staff,
 * when there is a choice). Lines the till added on top of the appointment are
 * left as they are. A sale that was paid in full stays paid in full: its last
 * payment takes up the difference; a credit or part-paid sale keeps its
 * payments and owes the difference instead.
 */
class SyncSaleAction
{
    private const LINE_FIELDS = ['employee_id', 'assistant_id', 'inventory_id', 'product_id', 'unit_id', 'unit_price', 'quantity', 'conversion_factor', 'discount', 'tax', 'sale_combo_offer_id'];

    /**
     * @param  array<int, array{service_id: int, employee_id: int}>  $before  the appointment's services before the edit, by line id
     * @return array{success: bool, message: string, data?: ?Sale, amount_changed?: bool}
     */
    public function execute(Appointment $appointment, array $before, int $userId): array
    {
        try {
            $sale = $appointment->sale_id ? Sale::query()->with(['items', 'payments'])->find($appointment->sale_id) : null;
            if (! $sale || $sale->status === 'cancelled') {
                return ['success' => true, 'message' => 'No sale to update.', 'data' => null, 'amount_changed' => false];
            }
            if ($sale->status === 'completed' && Auth::user()?->cannot('sale.edit completed')) {
                throw new Exception("This appointment was billed on the completed sale {$sale->invoice_no}. Changing it also needs the sale \"edit completed\" permission.", 1);
            }

            $appointment->load('items.service');
            $claimed = $this->claimedLines($sale->items, $before);
            [$lines, $removed] = $this->lines($appointment, $sale, $claimed);
            $account = Account::query()->find($appointment->account_id, ['id', 'name', 'mobile']);

            if (! $removed && (int) $sale->account_id === (int) $appointment->account_id && ! $this->changed($sale->items, $lines)) {
                return ['success' => true, 'message' => 'The sale already matches.', 'data' => $sale, 'amount_changed' => false];
            }

            foreach ($removed as $itemId) {
                $response = (new SaleItemDeleteAction())->execute($itemId);
                if (! $response['success']) {
                    throw new Exception($response['message'], 1);
                }
            }

            $totals = $this->totals($lines, $sale);
            $payments = $this->payments($sale, $totals['grand_total']);
            $data = [
                ...$sale->only(['sale_type', 'date', 'due_date', 'other_discount', 'freight', 'tip', 'address', 'notes', 'status', 'payment_method_ids', 'payment_method_name']),
                'account_id' => $appointment->account_id,
                'customer_name' => $account?->name ?? $sale->customer_name,
                'customer_mobile' => $account?->mobile ?? $sale->customer_mobile,
                'gross_amount' => $totals['gross_amount'],
                'item_discount' => $totals['item_discount'],
                'tax_amount' => $totals['tax_amount'],
                'total' => $totals['total'],
                'round_off' => $totals['round_off'],
                'paid' => round(array_sum(array_column($payments, 'amount')), 2),
                'items' => $lines,
                'payments' => $payments,
                'comboOffers' => [],
            ];

            $response = (new SaleUpdateAction())->execute($data, $sale->id, $userId);
            if (! $response['success']) {
                throw new Exception($response['message'], 1);
            }

            return [
                'success' => true,
                'message' => "Sale {$sale->invoice_no} updated.",
                'data' => $response['data'],
                'amount_changed' => round((float) $response['data']->fresh()->grand_total, 2) !== round((float) $sale->grand_total, 2),
            ];
        } catch (\Throwable $th) {
            return ['success' => false, 'message' => $th->getMessage()];
        }
    }

    /**
     * Which sale line each of the appointment's former services was billed on.
     * A line merged from several of them (the same service by the same
     * employee, for a group) is claimed by as many as its quantity holds.
     *
     * @param  Collection<int, SaleItem>  $saleItems
     * @param  array<int, array{service_id: int, employee_id: int}>  $before
     * @return array<int, SaleItem> by appointment line id
     */
    private function claimedLines(Collection $saleItems, array $before): array
    {
        $room = $saleItems->mapWithKeys(fn (SaleItem $item): array => [$item->id => max(1, (int) round((float) $item->quantity))])->all();
        $claimed = [];
        ksort($before);
        foreach ($before as $lineId => $line) {
            $same = $saleItems->where('product_id', $line['service_id'])->filter(fn (SaleItem $item): bool => $room[$item->id] > 0);
            $item = $same->firstWhere('employee_id', $line['employee_id']) ?? $same->first();
            if ($item) {
                $claimed[$lineId] = $item;
                $room[$item->id]--;
            }
        }

        return $claimed;
    }

    /**
     * Every line the sale keeps, as App\Actions\Sale\UpdateAction takes them,
     * and the ids of the lines whose service is gone from the appointment.
     * Services merge into one line per service and employee, as checkout
     * billed them, unless the sale keeps each on a line of its own; a merged
     * line keeps whatever quantity the till added on top.
     *
     * @param  array<int, SaleItem>  $claimed
     * @return array{0: list<array<string, mixed>>, 1: list<int>}
     */
    private function lines(Appointment $appointment, Sale $sale, array $claimed): array
    {
        $claimedIds = array_unique(array_map(fn (SaleItem $item): int => $item->id, $claimed));
        $claimers = array_count_values(array_map(fn (SaleItem $item): int => $item->id, $claimed));
        $lines = $sale->items->keyBy('id')->except($claimedIds)
            ->map(fn (SaleItem $item): array => ['id' => $item->id, ...$item->only(self::LINE_FIELDS)])
            ->values()->all();

        $merges = SaleItemRowMode::merges();
        $groups = $appointment->items->sortBy(['start_time', 'id'])
            ->groupBy(fn (AppointmentItem $item): string => $merges ? "{$item->service_id}-{$item->employee_id}" : "line-{$item->id}");
        $used = [];
        foreach ($groups as $group) {
            $item = $group->first();
            $own = $group->map(fn (AppointmentItem $line): ?SaleItem => $claimed[$line->id] ?? null)->filter()->reject(fn (SaleItem $billed): bool => isset($used[$billed->id]));
            $billed = $own->first(fn (SaleItem $billed): bool => (int) $billed->product_id === (int) $item->service_id) ?? $own->first();
            $quantity = $billed ? max(1, (float) $billed->quantity - $claimers[$billed->id] + $group->count()) : $group->count();
            if ($billed) {
                $used[$billed->id] = true;
            }
            if ($billed && (int) $billed->product_id === (int) $item->service_id) {
                $lines[] = ['id' => $billed->id, ...$billed->only(self::LINE_FIELDS), 'employee_id' => $item->employee_id, 'quantity' => $quantity];

                continue;
            }
            $lines[] = [
                ...($billed ? ['id' => $billed->id, ...$billed->only(['conversion_factor', 'tax'])] : ['conversion_factor' => 1, 'tax' => 0]),
                'quantity' => $quantity,
                'employee_id' => $item->employee_id,
                'inventory_id' => $this->inventoryId($sale->branch_id, $item->service_id),
                'product_id' => $item->service_id,
                'unit_id' => $item->service?->unit_id,
                'unit_price' => (float) $item->service?->mrp,
                'discount' => 0,
            ];
        }

        return [$lines, array_values(array_diff($claimedIds, array_keys($used)))];
    }

    /**
     * @param  Collection<int, SaleItem>  $saleItems
     * @param  list<array<string, mixed>>  $lines
     */
    private function changed(Collection $saleItems, array $lines): bool
    {
        $saved = $saleItems->keyBy('id');
        foreach ($lines as $line) {
            $item = isset($line['id']) ? $saved->get($line['id']) : null;
            if (! $item || (int) $item->product_id !== (int) $line['product_id'] || (int) $item->employee_id !== (int) $line['employee_id'] || (float) $item->quantity !== (float) $line['quantity']) {
                return true;
            }
        }

        return false;
    }

    /**
     * @throws Exception when the service has no stock line at the sale's branch
     */
    private function inventoryId(int $branchId, int $serviceId): int
    {
        $id = Inventory::query()->where('branch_id', $branchId)->where('product_id', $serviceId)->value('id');
        if (! $id) {
            throw new Exception('A service of this appointment is not set up for sale at this branch.', 1);
        }

        return (int) $id;
    }

    /**
     * The sale's amounts once its lines are these, as the sales table works them out.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array{gross_amount: float, item_discount: float, tax_amount: float, total: float, round_off: float, grand_total: float}
     */
    private function totals(array $lines, Sale $sale): array
    {
        $gross = $discount = $tax = 0.0;
        foreach ($lines as $line) {
            $lineGross = round((float) $line['unit_price'] * (float) $line['quantity'], 2);
            $gross += $lineGross;
            $discount += (float) $line['discount'];
            $tax += round(($lineGross - (float) $line['discount']) * (float) $line['tax'] / 100, 2);
        }
        $total = round($gross - $discount + $tax, 2);
        $base = $total - (float) $sale->other_discount + (float) $sale->freight;
        $roundOff = saleRoundOffEnabled() ? saleRoundOffFor($base) : (float) $sale->round_off;

        return [
            'gross_amount' => round($gross, 2),
            'item_discount' => round($discount, 2),
            'tax_amount' => round($tax, 2),
            'total' => $total,
            'round_off' => $roundOff,
            'grand_total' => round($base + $roundOff, 2),
        ];
    }

    /**
     * The sale's payments, the last one taking up the difference when the sale was paid in full.
     *
     * @return list<array<string, mixed>>
     *
     * @throws Exception when the payments cannot take a smaller total
     */
    private function payments(Sale $sale, float $grandTotal): array
    {
        $payments = $sale->payments->sortBy('id')->values()
            ->map(fn (SalePayment $payment): array => ['id' => $payment->id, ...$payment->only(['payment_method_id', 'date', 'amount', 'created_by'])])
            ->all();
        $paid = round((float) $sale->payments->sum('amount'), 2);
        $difference = round($grandTotal - (float) $sale->grand_total, 2);

        if (! $payments || $difference == 0 || abs($paid - (float) $sale->grand_total - (float) $sale->tip) >= 0.01) {
            return $payments;
        }

        $last = array_key_last($payments);
        $payments[$last]['amount'] = round((float) $payments[$last]['amount'] + $difference, 2);
        if ($payments[$last]['amount'] < 0) {
            throw new Exception("The payments on sale {$sale->invoice_no} cannot cover a total of {$grandTotal}. Change the sale's payments first.", 1);
        }

        return $payments;
    }
}
