<?php

namespace App\Livewire\Settings;

use App\Actions\Settings\EmailTemplate\CreateDefaultsAction;
use App\Mail\AppointmentMail;
use App\Models\Configuration;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Services\EmailTemplateRenderer;
use App\Services\Mail\SmtpTestMailData;
use App\Support\Mail\SmtpSettings;
use App\Support\Mail\TenantMailManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Throwable;

/**
 * Settings → System → Email (SMTP): the tenant's own outgoing mail server.
 * Switched on, every email this tenant sends (appointment emails, invites,
 * summaries, notifications) goes out through it; switched off, the shared
 * server from .env is used.
 *
 * The password is stored encrypted and never rendered back.
 */
class SmtpConfiguration extends Component
{
    public bool $enabled = false;

    public string $host = '';

    public string $port = '587';

    public string $encryption = 'tls';

    public string $username = '';

    /** A newly typed password. Left blank, the saved one is kept. */
    public string $password = '';

    public string $from_address = '';

    public string $from_name = '';

    public ?string $saved_password_hint = null;

    public string $test_to = '';

    public function mount(): void
    {
        $settings = SmtpSettings::current();
        $this->enabled = $settings->enabled;
        $this->host = (string) $settings->host;
        $this->port = (string) $settings->port;
        $this->encryption = $settings->encryption;
        $this->username = (string) $settings->username;
        $this->from_address = (string) $settings->fromAddress;
        $this->from_name = (string) $settings->fromName;
        $this->saved_password_hint = SmtpSettings::hint($settings->password);
        $this->test_to = (string) auth()->user()?->email;
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'enabled' => ['boolean'],
            'host' => ['required_if:enabled,true', 'nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.-]+$/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'encryption' => ['required', Rule::in(array_keys(SmtpSettings::ENCRYPTIONS))],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'from_address' => ['required_if:enabled,true', 'nullable', 'email', 'max:255'],
            'from_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return [
            'host.required_if' => 'Enter the SMTP server to switch on your own mail server.',
            'host.regex' => 'Enter the server name only, e.g. smtp.office365.com — no http:// or spaces.',
            'port.between' => 'The port is a number between 1 and 65535 — usually 587, or 465 for SSL.',
            'from_address.required_if' => 'Enter the From address to switch on your own mail server.',
            'from_address.email' => 'The From address must be a valid email address.',
        ];
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->can('configuration.settings'), 403);
        $this->validate();

        $password = trim($this->password);

        DB::transaction(function () use ($password): void {
            Configuration::updateOrCreate(['key' => SmtpSettings::KEY], ['value' => json_encode([
                'enabled' => $this->enabled,
                'host' => trim($this->host),
                'port' => (int) $this->port,
                'encryption' => $this->encryption,
                'username' => trim($this->username),
                'from_address' => trim($this->from_address),
                'from_name' => trim($this->from_name),
            ])]);

            if ($password !== '') {
                Configuration::updateOrCreate(['key' => SmtpSettings::PASSWORD_KEY], ['value' => SmtpSettings::encryptSecret($password)]);
            }
        });

        $this->password = '';
        $this->saved_password_hint = SmtpSettings::hint(SmtpSettings::current()->password);
        $this->dispatch('success', ['message' => $this->enabled
            ? 'Mail settings saved. Emails now go out through '.trim($this->host).'.'
            : 'Mail settings saved. Emails go out through the default mail server.']);
    }

    public function removePassword(): void
    {
        abort_unless(auth()->user()?->can('configuration.settings'), 403);

        Configuration::where('key', SmtpSettings::PASSWORD_KEY)->delete();
        $this->password = '';
        $this->saved_password_hint = null;
        $this->dispatch('success', ['message' => 'Saved SMTP password removed.']);
    }

    /**
     * Sends a test email through the values on screen — saved or not — so a
     * server can be checked before it is switched on.
     */
    public function sendTest(): void
    {
        abort_unless(auth()->user()?->can('configuration.settings'), 403);
        $this->validate([...$this->rules(), 'test_to' => ['required', 'email', 'max:255']], [
            ...$this->messages(),
            'test_to.required' => 'Enter the address to send the test email to.',
            'test_to.email' => 'Enter a valid address to send the test email to.',
        ]);

        if (trim($this->host) === '' || trim($this->from_address) === '') {
            $this->dispatch('error', ['message' => 'Enter the SMTP server and From address first.']);

            return;
        }

        $settings = new SmtpSettings(
            enabled: true,
            host: trim($this->host),
            port: (int) $this->port,
            encryption: $this->encryption,
            username: trim($this->username) ?: null,
            password: trim($this->password) ?: SmtpSettings::current()->password,
            fromAddress: trim($this->from_address),
            fromName: trim($this->from_name) ?: null,
        );

        if (! EmailTemplate::where('module', SmtpTestMailData::MODULE)->where('type', SmtpTestMailData::TYPE)->exists()) {
            (new CreateDefaultsAction())->execute(SmtpTestMailData::MODULE, auth()->id());
        }

        $to = trim($this->test_to);

        try {
            $rendered = app(EmailTemplateRenderer::class)->render(
                SmtpTestMailData::MODULE,
                SmtpTestMailData::TYPE,
                app(SmtpTestMailData::class)->forSettings($settings, $to),
            );
        } catch (Throwable $exception) {
            $this->dispatch('error', ['message' => 'The "SMTP Test Email" template is switched off. Switch it on in Settings → Email Templates.']);

            return;
        }

        $log = EmailLog::create([
            'module' => SmtpTestMailData::MODULE,
            'type' => SmtpTestMailData::TYPE,
            'email_template_id' => $rendered['template']->id,
            'to_email' => $to,
            'reply_to' => $rendered['reply_to'],
            'subject' => $rendered['subject'],
            'body' => $rendered['body'],
            'status' => 'queued',
            'created_by' => auth()->id(),
        ]);

        try {
            $manager = app('mail.manager');
            $mailer = $manager instanceof TenantMailManager ? $manager->buildFromSettings($settings) : $manager->build(['name' => 'smtp-test', ...$settings->mailerConfig()]);
            $mailer->to($to)->send(new AppointmentMail(
                subjectLine: $rendered['subject'],
                bodyHtml: $rendered['body'],
                replyToAddress: $rendered['reply_to'],
                companyName: tenant_cache('company_name', '') ?? '',
                logId: $log->id,
                footerNote: $rendered['footer_note'],
            ));
        } catch (Throwable $exception) {
            $log->update(['status' => 'failed', 'error' => $exception->getMessage()]);
            $this->dispatch('error', ['message' => 'Could not send the test email: '.$exception->getMessage()]);

            return;
        }

        $this->dispatch('success', ['message' => 'Test email sent to '.$to.'.']);
    }

    public function render()
    {
        return view('livewire.settings.smtp-configuration', [
            'encryptions' => SmtpSettings::ENCRYPTIONS,
        ]);
    }
}
