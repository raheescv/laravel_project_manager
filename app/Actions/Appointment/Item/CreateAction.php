<?php

namespace App\Actions\Appointment\Item;

use App\Models\AppointmentItem;
use App\Services\Appointment\ServiceStaff;

class CreateAction
{
    public function execute($data)
    {
        try {
            validationHelper(AppointmentItem::rules($data), $data);
            (new ServiceStaff())->ensureCanDo((int) $data['service_id'], (int) $data['employee_id']);

            $model = AppointmentItem::create($data);

            $return['success'] = true;
            $return['message'] = 'Successfully Created AppointmentItem';
            $return['data'] = $model;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
