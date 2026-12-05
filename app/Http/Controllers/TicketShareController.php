<?php

namespace App\Http\Controllers;

use App\Http\Resources\V1\Ticket\TicketResource;
use App\Models\Ticket;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\URL;

class TicketShareController extends Controller
{
    use ApiResponseTrait;

    /** How long a shared ticket link keeps working. */
    public const LINK_DAYS = 7;

    /**
     * Issue a signed link that reads this ticket without a login.
     */
    public function link(int $id): JsonResponse
    {
        if (! Ticket::query()->whereKey($id)->exists()) {
            return $this->sendNotFoundError('Ticket not found.');
        }

        $expiresAt = now()->addDays(self::LINK_DAYS);

        return $this->sendSuccess([
            'url' => URL::temporarySignedRoute('ticket::share', $expiresAt, ['id' => $id]),
            'expires_at' => $expiresAt->toIso8601String(),
        ], 'Share link created. It works without a login until '.$expiresAt->format('d M Y').'.');
    }

    /**
     * The ticket behind a signed share link; the `signed` middleware has
     * already rejected a tampered or expired one.
     */
    public function show(int $id): JsonResponse
    {
        $ticket = Ticket::withDetails()->find($id);

        if (! $ticket) {
            return $this->sendNotFoundError('Ticket not found.');
        }

        return $this->sendSuccess(TicketResource::make($ticket)->resolve(), 'Ticket retrieved successfully');
    }
}
