<?php

namespace App\Actions\Student\PreOrder;

use App\Actions\Settings\EmailTemplate\CreateDefaultsAction;
use App\Exports\PreOrderClientReportExport;
use App\Mail\AppointmentMail;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\User;
use App\Services\EmailTemplateRenderer;
use App\Services\Student\PreOrderReportMailData;
use App\Support\ModuleAccess;
use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Email [$date]'s pre-order report to every active employee with "Pre-order report email"
 * switched on in their profile: one email per branch they are assigned to, each with that
 * branch's paid pre-orders, worded by the "Daily Pre-Order Report" email template, with the
 * client pre-order Excel (summary + To Prepare sheets) attached. Every message gets its own
 * Email Log row, so one bad address does not stop the rest; an employee with no branch or
 * no email is skipped.
 */
class SendReportAction
{
    /** Who may switch the report on or off for an employee or user: staff who run the canteen pre-orders. */
    public const PERMISSION = 'student menu.view';

    /**
     * Whether the "Pre-order report email" switch is offered to the signed-in user:
     * the tenant runs the School module and they hold the pre-order permission.
     */
    public static function manageable(): bool
    {
        return ModuleAccess::school() && (bool) auth()->user()?->can(self::PERMISSION);
    }

    public function execute(Carbon $date): array
    {
        try {
            $employees = self::recipients();
            if ($employees->isEmpty()) {
                throw new Exception('No employee has "Pre-order report email" switched on in their profile.', 1);
            }

            if (! EmailTemplate::where('module', PreOrderReportMailData::MODULE)->where('type', PreOrderReportMailData::TYPE)->exists()) {
                (new CreateDefaultsAction())->execute(PreOrderReportMailData::MODULE);
            }
            app(EmailTemplateRenderer::class)->activeTemplate(PreOrderReportMailData::MODULE, PreOrderReportMailData::TYPE);

            $reports = [];
            $sent = [];
            $failed = [];
            foreach ($employees as $employee) {
                $branchIds = $employee->operableBranchIds();
                if ($branchIds === []) {
                    $failed[] = $employee->name.' (no branch)';

                    continue;
                }
                sort($branchIds);
                foreach ($branchIds as $branchId) {
                    $reports[$branchId] ??= $this->report($date, [$branchId]);

                    if ($this->sendTo($employee, $reports[$branchId])) {
                        $sent[] = $employee->email;
                    } else {
                        $failed[] = $employee->email;
                    }
                }
            }

            if ($sent === []) {
                throw new Exception('The pre-order report could not be sent to '.implode(', ', $failed).'.', 1);
            }

            $return['success'] = true;
            $return['message'] = 'Pre-order report for '.$date->format('D j M').' sent to '.implode(', ', array_unique($sent)).($failed ? ' (not sent: '.implode(', ', array_unique($failed)).')' : '');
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
     * @return \Illuminate\Support\Collection<int, User>
     */
    public static function recipients(): \Illuminate\Support\Collection
    {
        return User::query()
            ->where('pre_order_report_email', true)
            ->where('is_active', 1)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->orderBy('name')
            ->get();
    }

    /**
     * The day's report for [$branchIds] and its Excel file.
     *
     * @param  list<int>  $branchIds
     * @return array{report: array<string, mixed>, file: string, name: string}
     */
    private function report(Carbon $date, array $branchIds): array
    {
        $report = (new ClientReportAction())->execute(['from' => $date->toDateString(), 'to' => $date->toDateString(), 'branch_ids' => $branchIds]);

        return [
            'report' => $report,
            'file' => Excel::raw(new PreOrderClientReportExport($report), ExcelFormat::XLSX),
            'name' => 'pre-orders-'.Str::slug((string) ($report['branchName'] ?: 'all')).'-'.$date->toDateString().'.xlsx',
        ];
    }

    /**
     * @param  array{report: array<string, mixed>, file: string, name: string}  $report
     */
    private function sendTo(User $employee, array $report): bool
    {
        $rendered = app(EmailTemplateRenderer::class)->render(
            PreOrderReportMailData::MODULE,
            PreOrderReportMailData::TYPE,
            app(PreOrderReportMailData::class)->forReport($employee, $report['report']),
        );

        $log = EmailLog::create([
            'module' => PreOrderReportMailData::MODULE,
            'type' => PreOrderReportMailData::TYPE,
            'related_type' => $employee->getMorphClass(),
            'related_id' => $employee->id,
            'email_template_id' => $rendered['template']->id,
            'to_email' => $employee->email,
            'reply_to' => $rendered['reply_to'],
            'subject' => $rendered['subject'],
            'body' => $rendered['body'],
            'status' => 'queued',
            ...(EmailLog::recordsSender() ? ['attachments' => [['name' => $report['name'], 'size' => strlen($report['file'])]]] : []),
        ]);

        try {
            // LogSentEmail flips the row to "sent" once the message is out.
            Mail::to($employee->email)->send(new AppointmentMail(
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
            Log::warning('Pre-order report email failed', ['to' => $employee->email, 'error' => $th->getMessage()]);

            return false;
        }
    }
}
