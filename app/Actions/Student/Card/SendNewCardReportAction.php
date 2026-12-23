<?php

namespace App\Actions\Student\Card;

use App\Actions\Settings\EmailTemplate\CreateDefaultsAction;
use App\Exports\NewCardReportExport;
use App\Mail\AppointmentMail;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\EmailTemplateRenderer;
use App\Services\Student\NewCardReportMailData;
use App\Support\ModuleAccess;
use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Email the "New Card - To be Issued" list for [$date] to every active employee or user
 * with "New card report email" switched on in their profile: one email per branch they are
 * assigned to, with that branch's new students (NewCardReportAction) in the body and the
 * Excel list attached, worded by the "New Card - To be Issued" email template. A day with
 * no registrations still sends, saying so. Every message gets its own Email Log row, so one
 * bad address does not stop the rest; a recipient with no branch is skipped.
 */
class SendNewCardReportAction
{
    /** Who may switch the report on or off for an employee or user: staff who issue student cards. */
    public const PERMISSION = 'student card.assign';

    /**
     * Whether the "New card report email" switch is offered to the signed-in user: the
     * tenant runs the School module and they may issue cards.
     */
    public static function manageable(): bool
    {
        return ModuleAccess::school() && (bool) auth()->user()?->can(self::PERMISSION);
    }

    public function execute(Carbon $date): array
    {
        try {
            $recipients = self::recipients();
            if ($recipients->isEmpty()) {
                throw new Exception('No one has "New card report email" switched on in their profile.', 1);
            }

            if (! EmailTemplate::where('module', NewCardReportMailData::MODULE)->where('type', NewCardReportMailData::TYPE)->exists()) {
                (new CreateDefaultsAction())->execute(NewCardReportMailData::MODULE);
            }
            app(EmailTemplateRenderer::class)->activeTemplate(NewCardReportMailData::MODULE, NewCardReportMailData::TYPE);

            $reports = [];
            $sent = [];
            $failed = [];
            foreach ($recipients as $recipient) {
                $branchIds = $recipient->operableBranchIds();
                if ($branchIds === []) {
                    $failed[] = $recipient->name.' (no branch)';

                    continue;
                }
                sort($branchIds);
                foreach ($branchIds as $branchId) {
                    $reports[$branchId] ??= $this->report($date, $branchId);

                    if ($this->sendTo($recipient, $reports[$branchId])) {
                        $sent[] = $recipient->email;
                    } else {
                        $failed[] = $recipient->email;
                    }
                }
            }

            if ($sent === []) {
                throw new Exception('The new card report could not be sent to '.implode(', ', array_unique($failed)).'.', 1);
            }

            $return['success'] = true;
            $return['message'] = 'New card report for '.$date->format('D j M').' sent to '.implode(', ', array_unique($sent)).($failed ? ' (not sent: '.implode(', ', array_unique($failed)).')' : '');
            $return['data'] = ['sent' => $sent, 'failed' => $failed];
        } catch (\Throwable $th) {
            $return['success'] = false;
            $return['message'] = $th->getMessage();
        }

        return $return;
    }

    /**
     * Active employees and users who asked for the report and have an address to receive it.
     *
     * @return Collection<int, User>
     */
    public static function recipients(): Collection
    {
        return User::query()
            ->where('new_card_report_email', true)
            ->where('is_active', 1)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->orderBy('name')
            ->get();
    }

    /**
     * One branch's list for [$date] and its Excel file.
     *
     * @return array{report: array<string, mixed>, file: string, name: string}
     */
    private function report(Carbon $date, int $branchId): array
    {
        $report = (new NewCardReportAction())->execute($date, [$branchId]);

        return [
            'report' => $report,
            'file' => Excel::raw(new NewCardReportExport($report), ExcelFormat::XLSX),
            'name' => 'new-cards-'.Str::slug((string) ($report['branchName'] ?: 'all')).'-'.$date->toDateString().'.xlsx',
        ];
    }

    /**
     * @param  array{report: array<string, mixed>, file: string, name: string}  $report
     */
    private function sendTo(User $recipient, array $report): bool
    {
        $rendered = app(EmailTemplateRenderer::class)->render(
            NewCardReportMailData::MODULE,
            NewCardReportMailData::TYPE,
            app(NewCardReportMailData::class)->forReport($recipient, $report['report']),
        );

        $log = EmailLog::create([
            'module' => NewCardReportMailData::MODULE,
            'type' => NewCardReportMailData::TYPE,
            'related_type' => $recipient->getMorphClass(),
            'related_id' => $recipient->id,
            'email_template_id' => $rendered['template']->id,
            'to_email' => $recipient->email,
            'reply_to' => $rendered['reply_to'],
            'subject' => $rendered['subject'],
            'body' => $rendered['body'],
            'status' => 'queued',
            ...(EmailLog::recordsSender() ? ['attachments' => [['name' => $report['name'], 'size' => strlen($report['file'])]]] : []),
        ]);

        try {
            // LogSentEmail flips the row to "sent" once the message is out.
            Mail::to($recipient->email)->send(new AppointmentMail(
                subjectLine: $rendered['subject'],
                bodyHtml: $rendered['body'],
                replyToAddress: $rendered['reply_to'],
                companyName: tenant_cache('company_name', '') ?? '',
                logId: $log->id,
                footerNote: $rendered['footer_note'],
                files: [$report['name'] => $report['file']],
            ));

            return true;
        } catch (\Throwable $th) {
            $log->update(['status' => 'failed', 'error' => $th->getMessage()]);
            Log::warning('New card report email failed', ['to' => $recipient->email, 'error' => $th->getMessage()]);

            return false;
        }
    }
}
