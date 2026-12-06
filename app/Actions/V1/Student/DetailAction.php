<?php

namespace App\Actions\V1\Student;

use App\Actions\Student\Card\FindByUidAction;
use App\Actions\Student\EnsureAccountsAction;
use App\Models\Account;
use App\Models\Guardian;
use App\Models\StudentDetail;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * One student for the app's student page: the same card summary a tap returns
 * (balance, overdraft, what can be spent), the profile fields the Edit form
 * shows, the guardians, and the payment methods a top-up can be taken in.
 *
 * Pending registrations are not students yet, so they are a 404 here as they are
 * absent from the list.
 */
class DetailAction
{
    /**
     * @return array<string, mixed>
     *
     * @throws ModelNotFoundException
     */
    public function execute(int $accountId): array
    {
        $detail = StudentDetail::query()
            ->with(['account' => fn ($q) => $q->student()->with('guardians')])
            ->where('account_id', $accountId)
            ->where('status', '!=', StudentDetail::PENDING)
            ->first();

        /** @var Account|null $account */
        $account = $detail?->account;
        if (! $account) {
            throw (new ModelNotFoundException())->setModel(Account::class, [$accountId]);
        }

        return [
            ...FindByUidAction::summary($detail),
            // What the app's Edit form shows; the card is changed from Link Card, not here.
            'gender' => $detail->gender,
            'dob' => $account->dob ? (string) $account->dob : null,
            'mobile' => $account->mobile,
            'email' => $account->email,
            'id_no' => $account->id_no,
            'description' => $account->description,
            'guardians' => $account->guardians->map(function (Guardian $guardian): array {
                /** @var object{relation: string|null, is_primary: bool|int|null} $pivot */
                $pivot = $guardian->getRelation('pivot');

                return [
                    'id' => $guardian->id,
                    'name' => $guardian->name,
                    'mobile' => $guardian->mobile,
                    'email' => $guardian->email,
                    'relation' => $pivot->relation,
                    'is_primary' => (bool) $pivot->is_primary,
                ];
            })->values()->all(),
            'topup_methods' => self::topupMethods(),
        ];
    }

    /**
     * The configured payment methods, without Student Wallet itself — paying for a
     * top-up from the card being topped up would move nothing.
     *
     * @return array<int, array{id: int, name: string}>
     */
    public static function topupMethods(): array
    {
        $walletId = EnsureAccountsAction::cardMethodId();

        return Account::query()
            ->whereIn('id', tenant_cache('payment_methods', []) ?: [])
            ->when($walletId, fn ($q) => $q->whereKeyNot($walletId))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Account $account) => ['id' => $account->id, 'name' => $account->name])
            ->values()
            ->all();
    }
}
