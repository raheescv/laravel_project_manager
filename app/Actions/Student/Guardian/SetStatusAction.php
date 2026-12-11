<?php

namespace App\Actions\Student\Guardian;

use App\Models\Guardian;
use Exception;

/**
 * Switch a parent's portal login off or back on.
 *
 * Disabling ends every portal sign-in the parent holds and voids any unused
 * set-password link, so they are out at once rather than on their next request,
 * and an old invite cannot bring them back. Enabling only lifts the block: the
 * parent signs in with the password they already had, or staff send a new invite.
 *
 * A parent from the public registration form is still waiting for approval and is
 * decided on the Registrations screen, never here.
 */
class SetStatusAction
{
    public function execute(int $guardianId, string $status, ?int $userId = null): array
    {
        try {
            if (! in_array($status, [Guardian::ACTIVE, Guardian::DISABLED], true)) {
                throw new Exception('Choose whether to enable or disable this parent.', 1);
            }

            $guardian = Guardian::find($guardianId);
            if (! $guardian) {
                throw new Exception("Parent not found with the specified ID: $guardianId.", 1);
            }
            if ($guardian->isPendingApproval()) {
                throw new Exception('This parent is still waiting for approval. Decide it on the Registrations screen.', 1);
            }

            $disable = $status === Guardian::DISABLED;

            $guardian->status = $status;
            if ($userId) {
                $guardian->updated_by = $userId;
            }
            if ($disable) {
                $guardian->invite_token_hash = null;
                $guardian->invite_expires_at = null;
            }
            $guardian->save();

            if ($disable) {
                $guardian->tokens()->delete();
            }

            $return['success'] = true;
            $return['message'] = $disable ? 'Parent login disabled' : 'Parent login enabled';
            $return['data'] = $guardian;
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }
}
