<?php

use App\Models\Ticket;
use App\Models\TicketAttachment;
use App\Models\TicketComment;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/**
 * The ticket's "Share link" button issues a signed, expiring
 * `/ticket/share/{id}` link that reads that one ticket — description, comments,
 * attachments — as JSON without a login. Tampering, expiry or replaying it on
 * another tenant's host all fail the signature.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->user = $this->world->user;
    $this->user->givePermissionTo(Permission::firstOrCreate(['name' => 'ticket.view', 'guard_name' => 'web']));

    $this->ticket = Ticket::factory()->create([
        'title' => 'Scanner beeps twice',
        'description' => 'Every scan beeps twice and adds the item once.',
        'created_by' => $this->user->id,
        'updated_by' => $this->user->id,
    ]);
    TicketAttachment::create([
        'ticket_id' => $this->ticket->id,
        'file_path' => 'tickets/'.$this->ticket->id.'/scan.jpg',
        'file_name' => 'scan.jpg',
        'mime_type' => 'image/jpeg',
        'file_size' => 2048,
    ]);
    TicketComment::create(['ticket_id' => $this->ticket->id, 'comment' => 'Happens on till 2 only.', 'created_by' => $this->user->id, 'updated_by' => $this->user->id]);

    $this->issueLink = function (): string {
        return $this->actingAs($this->user)
            ->getJson($this->world->url("/ticket/api/{$this->ticket->id}/share-link"))
            ->assertSuccessful()
            ->json('data.url');
    };
});

it('issues a signed link that reads the ticket without a login', function (): void {
    $link = ($this->issueLink)();

    expect($link)->toContain("/ticket/share/{$this->ticket->id}?")->toContain('signature=');

    auth()->logout();

    $this->getJson($link)
        ->assertSuccessful()
        ->assertJsonPath('data.title', 'Scanner beeps twice')
        ->assertJsonPath('data.description', 'Every scan beeps twice and adds the item once.')
        ->assertJsonPath('data.comments.0.comment', 'Happens on till 2 only.')
        ->assertJsonPath('data.attachments.0.url', 'https://'.$this->world->host().'/storage/tickets/'.$this->ticket->id.'/scan.jpg');
});

it('rejects the plain share path without a signature', function (): void {
    $this->getJson($this->world->url("/ticket/share/{$this->ticket->id}"))->assertForbidden();
});

it('rejects a link pointed at another ticket', function (): void {
    $other = Ticket::factory()->create(['created_by' => $this->user->id, 'updated_by' => $this->user->id]);
    $link = str_replace("/ticket/share/{$this->ticket->id}?", "/ticket/share/{$other->id}?", ($this->issueLink)());

    $this->getJson($link)->assertForbidden();
});

it('rejects an expired link', function (): void {
    $link = ($this->issueLink)();

    $this->travel(8)->days();

    $this->getJson($link)->assertForbidden();
});

it('rejects the link on another tenant\'s host', function (): void {
    $link = ($this->issueLink)();
    $other = PosWorld::create();

    $this->getJson(str_replace($this->world->host(), $other->host(), $link))->assertForbidden();
});

it('needs ticket.view to issue a link', function (): void {
    $this->user->revokePermissionTo('ticket.view');

    $this->actingAs($this->user)
        ->getJson($this->world->url("/ticket/api/{$this->ticket->id}/share-link"))
        ->assertForbidden();
});
