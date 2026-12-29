<?php

namespace App\Actions\Settings\ApiClient;

use App\Models\ApiClient;

class UpdateAction
{
    /**
     * Change the name or projects. The token stays valid and follows the new projects at once.
     *
     * @param  array{name: string, property_group_ids: list<int|string>}  $data
     * @return array{success: bool, message: string, data?: ApiClient}
     */
    public function execute(array $data, int $id, int $userId): array
    {
        try {
            $client = ApiClient::findOrFail($id);
            $data['name'] = trim($data['name']);
            validationHelper(ApiClient::rules($id), $data, 'API client', ApiClient::MESSAGES);

            $client->update(['name' => $data['name'], 'updated_by' => $userId]);
            $client->auditSync('groups', $data['property_group_ids']);

            $return['success'] = true;
            $return['message'] = 'Successfully Updated API Client';
            $return['data'] = $client;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
