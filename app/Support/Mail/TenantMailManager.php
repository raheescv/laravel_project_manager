<?php

namespace App\Support\Mail;

use Illuminate\Mail\Mailer;
use Illuminate\Mail\MailManager;
use Throwable;

/**
 * The app's mail manager, aware of each tenant's own SMTP server.
 *
 * Whenever the default mailer is asked for — Mail::to(), Mail::send(), mail
 * notifications, app('mailer') — and the current tenant has switched on its
 * SMTP settings, the message goes out through that server and From address.
 * Otherwise the .env mailer is used, exactly as before.
 *
 * Mailers are cached per tenant and per saved settings, so a long-running
 * queue worker serves each tenant from its own server and picks up an edit
 * without a restart.
 */
class TenantMailManager extends MailManager
{
    /**
     * @param  string|null  $name
     * @return \Illuminate\Contracts\Mail\Mailer
     */
    public function mailer($name = null)
    {
        $name = $name ?: $this->getDefaultDriver();

        if ($name !== $this->getDefaultDriver() || ! ($settings = $this->currentTenantSmtp())) {
            return parent::mailer($name);
        }

        return $this->mailers['tenant-smtp:'.$settings->fingerprint()] ??= $this->buildFromSettings($settings);
    }

    /** A mailer that sends through the given SMTP settings — also used to send a test before saving. */
    public function buildFromSettings(SmtpSettings $settings): Mailer
    {
        $config = $settings->mailerConfig();
        $mailer = $this->build(['name' => $this->getDefaultDriver(), ...$config]);

        foreach (['from', 'reply_to', 'to', 'return_path'] as $type) {
            $this->setGlobalAddress($mailer, $config, $type);
        }

        return $mailer;
    }

    /** The current tenant's SMTP settings when they are switched on and complete. */
    protected function currentTenantSmtp(): ?SmtpSettings
    {
        try {
            $settings = SmtpSettings::current();
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }

        return $settings->isReady() ? $settings : null;
    }
}
