<?php

namespace App\Models;

use App\Mail\AppointmentMail;
use App\Support\Mail\SmtpSettings;
use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Schema;

/**
 * One outbound email, with the exact subject and body that were sent.
 *
 * @property string $status queued|sent|failed (kept wide so labels tolerate unexpected values)
 */
class EmailLog extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'module',
        'type',
        'related_type',
        'related_id',
        'email_template_id',
        'from_email',
        'from_name',
        'to_email',
        'reply_to',
        'sent_via',
        'subject',
        'body',
        'attachments',
        'status',
        'error',
        'sent_at',
        'created_by',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
        'attachments' => 'array',
    ];

    /**
     * A row is stamped with the sender it will go out as the moment it is created, so a
     * message still queued (or one that failed) shows its From and server too. The send
     * itself (LogSentEmail) overwrites them with what the message actually carried.
     */
    protected static function booted(): void
    {
        static::creating(function (EmailLog $log): void {
            if (self::recordsSender() && blank($log->from_email)) {
                $log->forceFill(self::senderDetails());
            }
        });
    }

    /** Whether the sender columns exist yet (their migration may not have run on this database). */
    public static function recordsSender(): bool
    {
        return once(fn (): bool => Schema::hasColumn('email_logs', 'from_email'));
    }

    /**
     * The From name and address, and the server, a message sent now through [$mailer] goes
     * out with: the company's own SMTP (Settings → Email) when it is switched on, otherwise
     * the application's default mail server and From.
     *
     * @return array{from_email: ?string, from_name: ?string, sent_via: string}
     */
    public static function senderDetails(?string $mailer = null): array
    {
        $mailer ??= (string) config('mail.default');
        $tenantSmtp = SmtpSettings::current();
        if ($mailer === config('mail.default') && $tenantSmtp->isReady()) {
            return [
                'from_email' => $tenantSmtp->fromAddress ?: config('mail.from.address'),
                'from_name' => $tenantSmtp->fromName ?: config('mail.from.name'),
                'sent_via' => 'Company SMTP · '.$tenantSmtp->host,
            ];
        }

        return [
            'from_email' => config('mail.from.address'),
            'from_name' => config('mail.from.name'),
            'sent_via' => 'Default mail server · '.(config("mail.mailers.{$mailer}.host") ?: $mailer),
        ];
    }

    /**
     * The message as the recipient sees it. A sent row already holds the full email the
     * mailer produced; a queued or failed one holds only the template's body, so it is
     * shown inside the same branded wrapper the send would have used.
     */
    public function previewHtml(): string
    {
        $body = (string) $this->body;
        if ($body === '' || preg_match('/<html[\s>]/i', $body)) {
            return $body;
        }

        return view(AppointmentMail::VIEW, AppointmentMail::frame($body, footerNote: EmailTemplate::footerNoteFor($this->module)))->render();
    }

    /** "Newrest Gulf <info@newrest.qa>", or null when the sender was not recorded (older rows). */
    public function fromLabel(): ?string
    {
        if (blank($this->from_email)) {
            return null;
        }

        return filled($this->from_name) ? "{$this->from_name} <{$this->from_email}>" : $this->from_email;
    }

    /** @return MorphTo<Model, $this> */
    public function related(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<EmailTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(EmailTemplate::class, 'email_template_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeFailed(Builder $query): Builder
    {
        return $query->where('status', 'failed');
    }

    public function moduleLabel(): string
    {
        return EmailTemplate::moduleLabel($this->module);
    }

    public function typeLabel(): string
    {
        return EmailTemplate::typeLabelFor($this->module, $this->type);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'queued' => 'Queued',
            'sent' => 'Sent',
            'failed' => 'Failed',
            default => (string) $this->status,
        };
    }
}
