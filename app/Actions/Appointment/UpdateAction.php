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
            if (! in_array($model->status, ['pending', 'confirmed', 'no response', 'cancelled'])) {
                throw new Exception('A finished appointment can no longer be edited.', 1);
            }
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

            $return['success'] = true;
            $return['message'] = 'Successfully Update Appointment.';
            $return['data'] = $model;
        } catch (Exception $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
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
