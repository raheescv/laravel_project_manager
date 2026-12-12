<?php

namespace App\Actions\Appointment\Item;

use App\Models\AppointmentItem;
use App\Services\Appointment\ServiceStaff;

class UpdateAction
{
    public function execute($data, $id)
    {
        try {
            $model = AppointmentItem::find($id);
            if (! $model) {
                throw new \Exception("AppointmentItem not found with the specified ID: $id.", 1);
            }
            validationHelper(AppointmentItem::rules($data, $id), $data);
            if ((int) $data['service_id'] !== (int) $model->service_id || (int) $data['employee_id'] !== (int) $model->employee_id) {
                (new ServiceStaff())->ensureCanDo((int) $data['service_id'], (int) $data['employee_id']);
            }
            $model->update($data);

            $return['success'] = true;
            $return['message'] = 'Successfully Update AppointmentItem';
            $return['data'] = $model;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
