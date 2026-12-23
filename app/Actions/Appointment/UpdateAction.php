<?php

namespace App\Actions\Appointment;

use App\Models\Appointment;
use App\Services\Appointment\ServiceTimes;
use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class UpdateAction
{
    public function execute($data, $id, $userId)
    {
        try {
            if (Auth::user()->cannot('appointment.edit')) {
                throw new Exception('You do not have permission to update this appointment.', 1);
            }
            $return = [];
            $model = Appointment::find($id);
            if (! $model) {
                throw new Exception("Appointment not found with the specified ID: $id.", 1);
            }
            $this->guardFinished($model, $data);
            $reopening = $model->status === 'completed' && ($data['status'] ?? 'completed') !== 'completed';
            $before = $model->items->mapWithKeys(fn ($item): array => [$item->id => ['service_id' => (int) $item->service_id, 'employee_id' => (int) $item->employee_id]])->all();
            $data['updated_by'] = $userId;
            validationHelper(Appointment::rules($id), $data);
            $data['items'] = $this->timed($data, $model);
            $model->update($data);

            foreach ($data['items'] as $item) {
                $item['appointment_id'] = $model->id;
                $item['updated_by'] = $userId;
                if (isset($item['id'])) {
                    $response = (new Item\UpdateAction())->execute($item, $item['id']);
                } else {
                    $item['created_by'] = $userId;
                    $response = (new Item\CreateAction())->execute($item);
                }
                if (! $response['success']) {
                    throw new Exception($response['message'], 1);
                }
            }
            // Last, as removing an appointment's only service removes it as well.
            foreach ($data['removed_item_ids'] ?? [] as $itemId) {
                $response = (new Item\DeleteAction())->execute($itemId);
                if (! $response['success']) {
                    throw new Exception($response['message'], 1);
                }
            }

            if ($reopening) {
                $response = (new ReleaseSaleAction())->execute($model, $userId);
                if (! $response['success']) {
                    throw new Exception($response['message'], 1);
                }
            }

            $saleAmountChanged = false;
            if ($model->sale_id) {
                $response = (new SyncSaleAction())->execute($model->fresh(), $before, $userId);
                if (! $response['success']) {
                    throw new Exception($response['message'], 1);
                }
                $saleAmountChanged = $response['amount_changed'];
            }

            $return['success'] = true;
            $return['sale_amount_changed'] = $saleAmountChanged;
            $return['message'] = 'Successfully Update Appointment.';
            $return['data'] = $model;
        } catch (Exception $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }

    /**
     * A finished appointment opens only with "edit completed". It may move
     * back to another status unless it was billed on a completed sale.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws Exception
     */
    private function guardFinished(Appointment $model, array $data): void
    {
        if ($model->status !== 'completed') {
            return;
        }
        if (Auth::user()->cannot('appointment.edit completed')) {
            throw new Exception('A finished appointment can be edited only with the "edit completed" permission.', 1);
        }
        if (($data['status'] ?? null) !== 'completed' && $model->isBilled()) {
            throw new Exception("This appointment was billed on sale {$model->sale->invoice_no}, so it stays finished. Delete that sale first to move it back.", 1);
        }
    }

    /**
     * The services with their times. Sent without (a form that only knows the
     * appointment's window), they keep theirs while the window stays as it was,
     * and else share the window out.
     *
     * @param  array<string, mixed>  $data
     * @return array<array-key, array<string, mixed>>
     */
    private function timed(array $data, Appointment $model): array
    {
        $items = $data['items'];
        $start = Carbon::parse($data['start_time']);
        $end = Carbon::parse($data['end_time']);
        if ($start->equalTo($model->start_time) && $end->equalTo($model->end_time)) {
            $lines = $model->items->keyBy('id');
            $items = array_map(fn (array $item): array => $item + ($lines->get($item['id'] ?? 0)?->only(['start_time', 'end_time']) ?? []), $items);
        }

        return ServiceTimes::complete($items) ? $items : ServiceTimes::sharing($items, $start, $end);
    }
}
