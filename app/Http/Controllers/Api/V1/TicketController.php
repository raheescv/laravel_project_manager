<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\Ticket\TicketResource;
use App\Models\Ticket;
use App\Traits\ApiResponseTrait;
use Dedoc\Scramble\Attributes\Group;
use Illuminate\Http\JsonResponse;

#[Group('Mobile - Tickets')]
class TicketController extends Controller
{
    use ApiResponseTrait;

    /**
     * Show ticket.
     *
     * One ticket of the ticketing board (`/ticket?ticket={id}` on the web) with
     * its description, every comment oldest-first with its author, and its
     * attachments as absolute URLs, so a token holder can read a shared ticket
     * link without a browser session.
     */
    public function show(int $id): JsonResponse
    {
        $ticket = Ticket::with([
            'attachments',
            'comments' => fn ($query) => $query->with('creator:id,name')->oldest()->oldest('id'),
            'creator:id,name',
            'updater:id,name',
        ])->find($id);

        if (! $ticket) {
            return $this->sendNotFoundError('Ticket not found.');
        }

        return $this->sendSuccess(TicketResource::make($ticket)->resolve(), 'Ticket retrieved successfully');
    }
}
