<?php

namespace App\Actions\Settings\ApiClient;

use App\Models\ApiClient;

class RevokeTokenAction
{
    /**
     * @return array{success: bool, message: string, data?: ApiClient}
     */
    public function execute(int $id, int $userId): array
    {
        try {
            $client = ApiClient::findOrFail($id);
            $client->tokens()->delete();
            $client->update(['revoked_at' => now(), 'updated_by' => $userId]);

            $return['success'] = true;
            $return['message'] = 'Access revoked';
            $return['data'] = $client;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
