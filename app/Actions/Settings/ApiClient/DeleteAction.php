<?php

namespace App\Actions\Settings\ApiClient;

use App\Models\ApiClient;

class DeleteAction
{
    /**
     * Remove the client for good. Its tokens go first: nothing else would clean them up.
     *
     * @return array{success: bool, message: string}
     */
    public function execute(int $id): array
    {
        try {
            $client = ApiClient::findOrFail($id);
            $client->tokens()->delete();
            $client->delete();

            $return['success'] = true;
            $return['message'] = 'Successfully Deleted API Client';
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
