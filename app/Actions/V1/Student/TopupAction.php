<?php

namespace App\Actions\V1\Student;

use App\Actions\Student\ManualEntryAction;
use App\Http\Requests\V1\Student\TopupRequest;
use App\Models\JournalEntry;
use RuntimeException;

/**
 * A top-up (or deduction) recorded from the app — the web "Record top-up" modal's
 * ManualEntryAction, with the branch taken from the request instead of a session.
 *
 * Mobile retries a request whose answer was lost, so an identical entry by the
 * same user on the same card inside DUPLICATE_WINDOW_SECONDS is refused rather
 * than posted twice.
 */
class TopupAction
{
    public const DUPLICATE_WINDOW_SECONDS = 60;

    /**
     * @return array{message: string, student: array<string, mixed>}
     */
    public function execute(int $accountId, TopupRequest $request): array
    {
        $user = $request->user();
        $direction = (string) $request->validated('direction');
        $amount = round((float) $request->validated('amount'), 2);

        $branchId = $user->operatingBranchId($request->input('branch_id'));
        if (! $branchId) {
            throw new RuntimeException('Your account is not assigned to a branch.');
        }

        $duplicate = JournalEntry::query()
            ->where('account_id', $accountId)
            ->where('model', 'StudentManualEntry')
            ->where('created_by', $user->id)
            ->where($direction === ManualEntryAction::DEDUCT ? 'debit' : 'credit', $amount)
            ->where('created_at', '>=', now()->subSeconds(self::DUPLICATE_WINDOW_SECONDS))
            ->exists();
        if ($duplicate) {
            throw new RuntimeException('This entry was just recorded. Check the statement before entering it again.');
        }

        $response = (new ManualEntryAction())->execute(
            $accountId,
            $amount,
            (int) $request->validated('paymentMethodId'),
            $direction,
            (string) $request->validated('reason'),
            $request->validated('date'),
            (int) $user->id,
            $branchId,
        );
        if (! $response['success']) {
            throw new RuntimeException($response['message']);
        }

        return [
            'message' => $response['message'],
            'student' => (new DetailAction())->execute($accountId),
        ];
    }
}
