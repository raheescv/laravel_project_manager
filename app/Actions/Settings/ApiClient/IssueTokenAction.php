<?php

namespace App\Actions\Settings\ApiClient;

use App\Models\ApiClient;

class IssueTokenAction
{
    /**
     * Issue a token, ending the previous one. Only its hash is stored, so the
     * plain text in `data` can never be shown again.
     *
     * @return array{success: bool, message: string, data?: string}
     */
    public function execute(int $id, int $days, int $userId): array
    {
        try {
            if (! array_key_exists($days, ApiClient::TOKEN_LIFETIMES)) {
                throw new \Exception('Please select how long the token should work.');
            }

            $client = ApiClient::findOrFail($id);
            $client->tokens()->delete();
            $token = $client->createToken($client->name, ['units:read'], $days === ApiClient::NO_EXPIRY ? null : now()->addDays($days));
            $client->update(['revoked_at' => null, 'updated_by' => $userId]);

            $return['success'] = true;
            $return['message'] = 'Token created';
            $return['data'] = $token->plainTextToken;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
