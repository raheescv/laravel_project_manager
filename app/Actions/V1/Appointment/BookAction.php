<?php

namespace App\Actions\V1\Appointment;

use App\Actions\Appointment\CreateAction as AppointmentCreateAction;
use App\Actions\V1\Customer\ResolveAction as ResolveCustomerAction;
use App\Http\Requests\V1\Appointment\BookRequest;
use App\Models\Appointment;
use App\Services\Appointment\CalendarService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * A booking from the app, through the same rules (staff, end time, clashes)
 * and the same Appointment\CreateAction as the web calendar. A walk-in client
 * named by name and phone is found or created first.
 *
 * A retried request (the app resends when the reply was lost) returns the
 * booking it already made instead of refusing it as a clash with itself.
 */
class BookAction
{
    private const DUPLICATE_WINDOW_MINUTES = 2;

    /**
     * @return array{appointment: array<string, mixed>, created: bool}
     */
    public function execute(BookRequest $request): array
    {
        $user = $request->user();
        $calendar = CalendarService::forOperatingBranch($user, $request->input('branch_id'));
        $data = $request->validated();

        return DB::transaction(function () use ($calendar, $data, $user): array {
            $data['account_id'] = $data['account_id']
                ?? (new ResolveCustomerAction())->execute((string) $data['customer_name'], $data['customer_mobile'] ?? null)->id;

            $repeat = $this->repeatOf($calendar->branchId, (int) $data['account_id'], Carbon::parse($data['date'].' '.$data['start_time']), $user->id);
            if ($repeat) {
                return ['appointment' => $calendar->presentById($repeat->id), 'created' => false];
            }

            $response = (new AppointmentCreateAction())->execute($calendar->bookingPayload($data), $user->id);
            if (! $response['success']) {
                throw new RuntimeException($response['message']);
            }

            return ['appointment' => $calendar->presentById($response['data']->id), 'created' => true];
        });
    }

    private function repeatOf(int $branchId, int $accountId, Carbon $start, int $userId): ?Appointment
    {
        return Appointment::query()
            ->where('branch_id', $branchId)
            ->where('account_id', $accountId)
            ->where('start_time', $start->format('Y-m-d H:i:s'))
            ->where('created_by', $userId)
            ->where('created_at', '>=', now()->subMinutes(self::DUPLICATE_WINDOW_MINUTES))
            ->whereNotIn('status', CalendarService::RELEASED_STATUSES)
            ->first();
    }
}
