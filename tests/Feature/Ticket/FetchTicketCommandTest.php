<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * `php artisan ticket:fetch <link>` reads a shared ticket link over
 * `GET /api/v1/tickets/{id}` with a per-host token, prints the description and
 * comments, and downloads the attachments next to a ticket.json copy.
 */
beforeEach(function (): void {
    Storage::fake('local');
    config(['services.ticket_fetch.tokens' => ['bas.astraqatar.com' => '12|secret']]);
});

function fakeTicketHost(): void
{
    Http::fake([
        'https://bas.astraqatar.com/api/v1/tickets/16' => Http::response(['success' => true, 'data' => [
            'id' => 16,
            'title' => 'Printer offline',
            'description' => '<p>Stops after the first sale.</p>',
            'status' => 'open',
            'priority' => 'high',
            'group' => 'POS',
            'creator' => 'Sara',
            'created_at' => '2026-12-01T10:00:00+03:00',
            'attachments' => [[
                'id' => 4, 'name' => 'screen.png', 'mime' => 'image/png', 'is_image' => true,
                'url' => 'https://bas.astraqatar.com/storage/tickets/16/screen.png',
            ]],
            'comments' => [['comment' => 'Driver reinstalled.', 'author' => 'Ali', 'created_at' => '2026-12-02T09:00:00+03:00']],
        ]]),
        'https://bas.astraqatar.com/storage/tickets/16/screen.png' => Http::response('PNGBYTES'),
    ]);
}

it('prints the ticket and saves its json and attachments', function (): void {
    fakeTicketHost();

    $this->artisan('ticket:fetch', ['link' => 'https://bas.astraqatar.com/ticket?ticket=16'])
        ->expectsOutputToContain('#16 Printer offline')
        ->expectsOutputToContain('Stops after the first sale.')
        ->expectsOutputToContain('- Ali (2026-12-02T09:00:00+03:00): Driver reinstalled.')
        ->assertSuccessful();

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://bas.astraqatar.com/api/v1/tickets/16'
        && $request->hasHeader('Authorization', 'Bearer 12|secret'));

    Storage::disk('local')->assertExists('ticket-fetch/bas.astraqatar.com/16/ticket.json');
    expect(Storage::disk('local')->get('ticket-fetch/bas.astraqatar.com/16/4-screen.png'))->toBe('PNGBYTES');
});

it('fails without a token for the host', function (): void {
    Http::fake();

    $this->artisan('ticket:fetch', ['link' => 'https://other.example.com/ticket?ticket=3'])
        ->expectsOutputToContain('No API token for other.example.com')
        ->assertFailed();

    Http::assertNothingSent();
});

it('rejects a link without a ticket id', function (): void {
    $this->artisan('ticket:fetch', ['link' => 'https://bas.astraqatar.com/ticket'])
        ->expectsOutputToContain('Not a ticket link')
        ->assertFailed();
});

it('reports the api error', function (): void {
    Http::fake(['*' => Http::response(['success' => false, 'message' => 'Forbidden.'], 403)]);

    $this->artisan('ticket:fetch', ['link' => 'https://bas.astraqatar.com/ticket?ticket=16'])
        ->expectsOutputToContain('bas.astraqatar.com answered 403: Forbidden.')
        ->assertFailed();
});

it('reads a signed share link without a token', function (): void {
    config(['services.ticket_fetch.tokens' => []]);
    $link = 'https://bas.astraqatar.com/ticket/share/16?expires=1999999999&signature=abc123';

    Http::fake([
        $link => Http::response(['success' => true, 'data' => [
            'id' => 16, 'title' => 'Printer offline', 'description' => 'Stops after the first sale.',
            'status' => 'open', 'priority' => null, 'group' => null, 'creator' => 'Sara', 'created_at' => null,
            'attachments' => [], 'comments' => [],
        ]]),
    ]);

    $this->artisan('ticket:fetch', ['link' => $link])
        ->expectsOutputToContain('#16 Printer offline')
        ->assertSuccessful();

    Http::assertSent(fn (Request $request): bool => $request->url() === $link && ! $request->hasHeader('Authorization'));
    Storage::disk('local')->assertExists('ticket-fetch/bas.astraqatar.com/16/ticket.json');
});
