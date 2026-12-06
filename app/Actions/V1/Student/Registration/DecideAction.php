<?php

namespace App\Actions\V1\Student\Registration;

use App\Actions\Student\Guardian\SendInviteAction;
use App\Actions\Student\Registration\ApproveAction;
use App\Actions\Student\Registration\RejectAction;
use App\Models\Guardian;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Approve or reject one family's registration from the app — the web inbox's
 * single-family Approve / Reject. Approving a parent new to the school also sends
 * their portal invite, as the web does, and says whether it reached them.
 */
class DecideAction
{
    /**
     * @return array{message: string, delivered: ?bool}
     *
     * @throws ModelNotFoundException
     */
    public function approve(int $guardianId, int $userId): array
    {
        $this->guardian($guardianId);

        $guardian = DB::transaction(function () use ($guardianId, $userId) {
            $response = (new ApproveAction())->execute($guardianId, $userId);
            if (! $response['success']) {
                throw new RuntimeException($response['message']);
            }

            return [$response['data'], $response['message']];
        });
        [$parent, $added] = $guardian;

        if (! $parent->isPendingInvite() || ! $parent->isActive()) {
            return ['message' => $added.'. This parent already has a portal login.', 'delivered' => null];
        }

        $invite = (new SendInviteAction())->execute($parent->id, $userId);
        $delivered = $invite['success'] && $invite['data']['delivered'];

        return ['message' => $added.'. '.$invite['message'], 'delivered' => $delivered];
    }

    /**
     * @throws ModelNotFoundException
     */
    public function reject(int $guardianId, int $userId): string
    {
        $this->guardian($guardianId);

        return DB::transaction(function () use ($guardianId, $userId) {
            $response = (new RejectAction())->execute($guardianId, $userId);
            if (! $response['success']) {
                throw new RuntimeException($response['message']);
            }

            return $response['message'];
        });
    }

    private function guardian(int $guardianId): Guardian
    {
        return Guardian::query()->findOrFail($guardianId);
    }
}
