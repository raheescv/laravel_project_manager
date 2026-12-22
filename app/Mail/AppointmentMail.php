<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/**
 * Carries an already-rendered, already-sanitised tenant template.
 *
 * Deliberately dumb: all merging happens in TemplateRenderer so the same
 * output can be previewed in Settings without constructing a Mailable.
 */
class AppointmentMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $subjectLine,
        public string $bodyHtml,
        public ?string $replyToAddress = null,
        public ?string $companyName = null,
        public ?int $logId = null,
        public ?string $preheader = null,
        public ?string $footerNote = null,
        /** @var array<string, string> File name => contents, attached as they are (e.g. an Excel report). */
        public array $files = [],
    ) {}

    /**
     * Ties this message back to the row created before sending, so
     * LogSentEmail updates it rather than writing a second entry.
     */
    public function headers(): Headers
    {
        return new Headers(text: $this->logId
            ? [\App\Listeners\LogSentEmail::LOG_HEADER => (string) $this->logId]
            : []);
    }

    public function envelope(): Envelope
    {
        $envelope = new Envelope(subject: $this->subjectLine);

        if (filled($this->replyToAddress)) {
            $envelope = $envelope->replyTo($this->replyToAddress);
        }

        return $envelope;
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return collect($this->files)
            ->map(fn (string $contents, string $name): Attachment => Attachment::fromData(fn (): string => $contents, $name))
            ->values()
            ->all();
    }

    public function content(): Content
    {
        return new Content(
            view: self::VIEW,
            with: self::frame($this->bodyHtml, $this->companyName, $this->preheader, $this->footerNote),
        );
    }

    public const VIEW = 'mail.appointment.template';

    /**
     * What the mail wrapper needs around a body: the company's branding, accent and footer.
     * Shared with the Email Log, which frames a message that has not gone out yet the same way.
     *
     * @return array<string, mixed>
     */
    public static function frame(string $bodyHtml, ?string $companyName = null, ?string $preheader = null, ?string $footerNote = null): array
    {
        return [
            'bodyHtml' => $bodyHtml,
            'companyName' => $companyName ?: (tenant_cache('company_name', '') ?: config('app.name')),
            // Branding is resolved here rather than in the view so the
            // wrapper stays a dumb template with no container lookups.
            'companyLogo' => tenant_cache('logo', '') ?: '',
            'companyPhone' => tenant_cache('mobile', '') ?: '',
            'companyEmail' => tenant_cache('email', '') ?: '',
            'accent' => \App\Services\EmailTemplateRenderer::accent(),
            'preheader' => $preheader,
            'footerNote' => $footerNote,
        ];
    }
}
