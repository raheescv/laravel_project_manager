<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FetchTicketCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ticket:fetch
                            {link : A signed share link (ticket "Share link" button), or https://host/ticket?ticket=16 with a token}
                            {--token= : API token for the link\'s host (defaults to TICKET_FETCH_TOKENS)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Read a ticket (description, comments, attachments) from a shared link over the API and download its files';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $link = (string) $this->argument('link');
        $host = (string) parse_url($link, PHP_URL_HOST);
        $scheme = (string) (parse_url($link, PHP_URL_SCHEME) ?: 'https');
        $ticketId = $this->ticketIdFrom($link);

        if ($host === '' || $ticketId === null) {
            $this->error('Not a ticket link: expected something like https://host/ticket?ticket=16');

            return self::FAILURE;
        }

        if ($this->isSignedShareLink($link)) {
            $response = $this->client($host)->get($link);
        } else {
            $token = $this->option('token') ?: (config('services.ticket_fetch.tokens')[$host] ?? null);

            if (! $token) {
                $this->error("No API token for {$host}. Use the ticket's \"Share link\" button, pass --token, or add \"{$host}=<token>\" to TICKET_FETCH_TOKENS.");

                return self::FAILURE;
            }

            $response = $this->client($host)
                ->withToken($token)
                ->get("{$scheme}://{$host}/api/v1/tickets/{$ticketId}");
        }

        if (! $response->successful()) {
            $this->error("{$host} answered {$response->status()}: ".($response->json('message') ?? Str::limit($response->body(), 200)));

            return self::FAILURE;
        }

        /** @var array{id: int, title: string, description: string, status: string, priority: ?string, group: ?string, creator: ?string, created_at: ?string, url?: string, attachments: array<int, array{id: int, name: string, url: string, mime: ?string, is_image: bool}>, comments: array<int, array{comment: string, author: string, created_at: ?string}>} $ticket */
        $ticket = $response->json('data');

        $disk = Storage::disk('local');
        $folder = "ticket-fetch/{$host}/{$ticketId}";
        $disk->put("{$folder}/ticket.json", json_encode($ticket, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        $this->line("#{$ticket['id']} {$ticket['title']}");
        $this->line('Status: '.$ticket['status'].' · Priority: '.($ticket['priority'] ?? '-').' · Group: '.($ticket['group'] ?? '-'));
        $this->line('Created by '.($ticket['creator'] ?? '-').' at '.($ticket['created_at'] ?? '-'));
        $this->newLine();
        $this->line('Description:');
        $this->line(trim(strip_tags((string) $ticket['description'])) ?: '(empty)');

        $this->newLine();
        $this->line('Comments ('.count($ticket['comments']).'):');
        foreach ($ticket['comments'] as $comment) {
            $this->line("- {$comment['author']} ({$comment['created_at']}): ".trim(strip_tags($comment['comment'])));
        }

        $this->newLine();
        $this->line('Attachments ('.count($ticket['attachments']).'):');
        foreach ($ticket['attachments'] as $attachment) {
            $path = "{$folder}/{$attachment['id']}-".basename($attachment['name']);
            $file = $this->client($host)->get($attachment['url']);

            if ($file->successful()) {
                $disk->put($path, $file->body());
                $this->line("- {$attachment['name']} ({$attachment['mime']}) → ".$disk->path($path));
            } else {
                $this->warn("- {$attachment['name']}: download failed ({$file->status()}) from {$attachment['url']}");
            }
        }

        $this->newLine();
        $this->info('Saved to '.$disk->path($folder));

        return self::SUCCESS;
    }

    /**
     * A link from the ticket's "Share link" button: `/ticket/share/16?expires=…&signature=…`.
     */
    protected function isSignedShareLink(string $link): bool
    {
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

        return isset($query['signature']) && str_contains((string) parse_url($link, PHP_URL_PATH), '/ticket/share/');
    }

    /**
     * The id from `/ticket?ticket=16`, or a bare `/ticket/16` path.
     */
    protected function ticketIdFrom(string $link): ?int
    {
        parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

        $id = $query['ticket'] ?? Str::afterLast(rtrim((string) parse_url($link, PHP_URL_PATH), '/'), '/');

        return is_string($id) && ctype_digit($id) ? (int) $id : null;
    }

    /**
     * Local Herd/Valet hosts (*.test) use a self-signed certificate.
     */
    protected function client(string $host): PendingRequest
    {
        $request = Http::acceptJson()->timeout(30);

        return Str::endsWith($host, ['.test', '.localhost']) ? $request->withoutVerifying() : $request;
    }
}
