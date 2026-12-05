<?php

namespace App\Http\Resources\V1\Ticket;

use App\Http\Resources\Ticket\TicketResource as WebTicketResource;
use Illuminate\Http\Request;

/**
 * The web board's ticket shape, with attachment URLs made absolute so a client
 * outside the browser can download them from the tenant's own host.
 */
class TicketResource extends WebTicketResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $ticket = parent::toArray($request);

        $ticket['url'] = url('/ticket?ticket='.$this->id);
        $ticket['attachments'] = collect($ticket['attachments'])
            ->map(fn (array $attachment): array => [...$attachment, 'url' => url($attachment['url'])])
            ->values();

        return $ticket;
    }
}
