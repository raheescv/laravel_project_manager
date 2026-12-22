<?php

namespace App\Services\Mail;

use App\Support\Mail\SmtpSettings;

/**
 * Merge-variable values for the SMTP test email (see config/email_templates.php).
 */
class SmtpTestMailData
{
    public const MODULE = 'common';

    public const TYPE = 'smtp_test';

    /** @return array<string, string> */
    public function forSettings(SmtpSettings $settings, string $sentTo): array
    {
        return [
            'company_name' => tenant_cache('company_name', '') ?: config('app.name'),
            'mail_server' => (string) $settings->host,
            'from_address' => (string) $settings->fromAddress,
            'sent_to' => $sentTo,
            'sent_by' => (string) auth()->user()?->name,
        ];
    }

    /** @return array<string, string> */
    public function sample(?string $type = null): array
    {
        return [
            'company_name' => tenant_cache('company_name', '') ?: config('app.name'),
            'mail_server' => 'smtp.office365.com',
            'from_address' => 'info@yourcompany.com',
            'sent_to' => 'you@yourcompany.com',
            'sent_by' => (string) (auth()->user()?->name ?: 'Admin'),
        ];
    }
}
