<?php

use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketComment;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/**
 * A shared `/ticket?ticket={id}` link can be read with an API token instead of
 * a browser session: `GET /api/v1/tickets/{id}` answers with the description,
 * every comment oldest-first with its author, and absolute attachment URLs.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->user = $this->world->user;

    $this->ticket = Ticket::factory()->create([
        'title' => 'Printer offline at branch',
        'description' => '<p>Receipt printer stops after the first sale.</p>',
        'created_by' => $this->user->id,
        'updated_by' => $this->user->id,
    ]);

    TicketAttachment::create([
        'ticket_id' => $this->ticket->id,
        'file_path' => 'tickets/'.$this->ticket->id.'/screen.png',
        'file_name' => 'screen.png',
        'mime_type' => 'image/png',
        'file_size' => 1024,
    ]);

    $first = TicketComment::create(['ticket_id' => $this->ticket->id, 'comment' => 'Checked the cable.', 'created_by' => $this->user->id, 'updated_by' => $this->user->id]);
    $first->forceFill(['created_at' => now()->subHour(), 'updated_at' => now()->subHour()])->save();
    TicketComment::create(['ticket_id' => $this->ticket->id, 'comment' => 'Driver reinstalled.', 'created_by' => $this->user->id, 'updated_by' => $this->user->id]);

    $this->show = fn (int $id) => $this->getJson($this->world->url("/api/v1/tickets/{$id}"));
});

function grantTicketView(User $user): void
{
    $user->givePermissionTo(Permission::firstOrCreate(['name' => 'ticket.view', 'guard_name' => 'web']));
}

it('returns the description, comments oldest-first and absolute attachment urls', function (): void {
    grantTicketView($this->user);
    Sanctum::actingAs($this->user);

    ($this->show)($this->ticket->id)
        ->assertSuccessful()
        ->assertJsonPath('data.id', $this->ticket->id)
        ->assertJsonPath('data.title', 'Printer offline at branch')
        ->assertJsonPath('data.description', '<p>Receipt printer stops after the first sale.</p>')
        ->assertJsonPath('data.url', 'https://'.$this->world->host().'/ticket?ticket='.$this->ticket->id)
        ->assertJsonPath('data.comments.0.comment', 'Checked the cable.')
        ->assertJsonPath('data.comments.1.comment', 'Driver reinstalled.')
        ->assertJsonPath('data.comments.0.author', $this->user->name)
        ->assertJsonPath('data.attachments.0.is_image', true)
        ->assertJsonPath('data.attachments.0.url', 'https://'.$this->world->host().'/storage/tickets/'.$this->ticket->id.'/screen.png');
});

it('requires a token', function (): void {
    ($this->show)($this->ticket->id)->assertUnauthorized();
});

it('requires the ticket.view permission', function (): void {
    Sanctum::actingAs($this->user);

    ($this->show)($this->ticket->id)->assertForbidden();
});

it('does not reveal another tenant\'s ticket', function (): void {
    grantTicketView($this->user);
    Sanctum::actingAs($this->user);

    $other = PosWorld::create();
    $foreign = Ticket::factory()->create(['created_by' => $other->user->id, 'updated_by' => $other->user->id]);

    $this->getJson($this->world->url("/api/v1/tickets/{$foreign->id}"))->assertNotFound();
});
