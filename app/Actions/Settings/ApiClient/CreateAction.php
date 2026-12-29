<?php

namespace App\Actions\Settings\ApiClient;

use App\Models\ApiClient;

class CreateAction
{
    /**
     * @param  array{name: string, property_group_ids: list<int|string>}  $data
     * @return array{success: bool, message: string, data?: ApiClient}
     */
    public function execute(array $data, int $userId): array
    {
        try {
            $data['name'] = trim($data['name']);
            $data['created_by'] = $data['updated_by'] = $userId;
            validationHelper(ApiClient::rules(), $data, 'API client', ApiClient::MESSAGES);

            $client = ApiClient::create($data);
            $client->auditSync('groups', $data['property_group_ids']);

            $return['success'] = true;
            $return['message'] = 'Successfully Created API Client';
            $return['data'] = $client;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
