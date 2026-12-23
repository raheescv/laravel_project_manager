<?php

namespace App\Console\Commands\Student;

use App\Actions\Student\Card\NewCardReportAction;
use App\Actions\Student\Card\SendNewCardReportAction;
use App\Models\Configuration;
use App\Models\Tenant;
use App\Services\TenantService;
use App\Support\ModuleAccess;
use App\Support\Student\StudentSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Each day at the daily report time in Settings → Student Cards → Canteen (the same time
 * as the pre-order report), email the "New Card - To be Issued" list of yesterday's
 * registrations (SendNewCardReportAction) to everyone who switched it on in their profile.
 *
 * Every day, school day or not, so a weekend registration is not missed. A day is reported
 * once (`SENT_KEY`). Scheduled every minute; a send time missed by more than
 * [PreOrderReportCommand::LATE_BY_MINUTES] is skipped. `--date=` sends a given day's list now.
 * Prints each tenant's progress: why it was skipped, the day's list, the recipients
 * (or that there are none) and the send result.
 */
class NewCardReportCommand extends Command
{
    use ShowsReportProgress;

    public const SENT_KEY = 'new_card_report_sent_for';

    protected $signature = 'student:new-card-report {--date= : Send this day\'s (YYYY-MM-DD) registrations now, even if they were sent already}';

    protected $description = 'Email yesterday\'s new student registrations (cards to issue) to the employees and users who asked for it';

    public function handle(TenantService $tenantService): int
    {
        $tenantIds = Configuration::withoutTenant()
            ->where('key', StudentSettings::KEY)
            ->pluck('tenant_id')
            ->filter()
            ->unique();

        $now = now();
        $this->line("New card report · {$now->format('D j M Y H:i')}".($this->option('date') ? " · forced for {$this->option('date')}" : '')." · {$tenantIds->count()} tenant(s) with student settings");

        foreach ($tenantIds as $tenantId) {
            $tenant = Tenant::find($tenantId);
            if (! $tenant || ! $tenant->is_active) {
                $this->tenantHeading($tenant->subdomain ?? "tenant #{$tenantId}");
                $this->skipped($tenant ? 'tenant is inactive.' : 'tenant not found.');

                continue;
            }

            $this->tenantHeading($tenant->subdomain);
            $tenantService->setCurrentTenant($tenant);
            try {
                if (! ModuleAccess::school()) {
                    $this->skipped('the School module is off.');

                    continue;
                }

                $date = $this->option('date')
                    ? Carbon::createFromFormat('Y-m-d', $this->option('date'))->startOfDay()
                    : $this->dateDue(StudentSettings::current(), $now);
                if (is_string($date)) {
                    $this->skipped($date);

                    continue;
                }

                $this->line("  Reporting registrations of <options=bold>{$date->format('l, j F Y')}</>");
                $this->showReport($date);
                $this->showRecipients(SendNewCardReportAction::recipients(), 'New card report email');

                $response = (new SendNewCardReportAction())->execute($date);
                $this->showResult($response);
                if (! $this->option('date')) {
                    Configuration::updateOrCreate(['key' => self::SENT_KEY], ['value' => $date->toDateString()]);
                    $this->line("  Marked {$date->toDateString()} as reported.");
                }
            } catch (\Throwable $th) {
                report($th);
                $this->error("  {$tenant->subdomain}: {$th->getMessage()}");
            } finally {
                $tenantService->clearCurrentTenant();
            }
        }

        return self::SUCCESS;
    }

    /**
     * Yesterday, when today's send time has come (and is not more than an hour gone) and
     * yesterday was not reported yet; otherwise why there is nothing to send now.
     */
    private function dateDue(StudentSettings $settings, Carbon $now): Carbon|string
    {
        $sendAt = $settings->preOrderReportSendAt($now);
        if ($now->lt($sendAt)) {
            return "not time yet: the report goes out at {$sendAt->format('H:i')}.";
        }
        if ($now->gt($sendAt->copy()->addMinutes(PreOrderReportCommand::LATE_BY_MINUTES))) {
            return "today's send time {$sendAt->format('H:i')} passed more than ".PreOrderReportCommand::LATE_BY_MINUTES.' minutes ago.';
        }

        $date = $now->copy()->subDay()->startOfDay();
        $lastSent = Configuration::where('key', self::SENT_KEY)->value('value');
        if ($lastSent !== null && $date->toDateString() <= $lastSent) {
            return "the list for {$date->toDateString()} was already sent (last sent for {$lastSent}).";
        }

        return $date;
    }

    /** The day's registrations without a card, all branches. */
    private function showReport(Carbon $date): void
    {
        $rows = (new NewCardReportAction())->execute($date)['rows'];
        $this->line('  New cards to issue: '.count($rows).' student(s)');
        if ($rows === []) {
            $this->line('  <fg=gray>No registrations without a card that day: the emails will say so.</>');

            return;
        }

        $this->table(['Student', 'Reg no', 'Grade', 'Class', 'Parent', 'Mobile', 'Email'], array_map(fn (array $row): array => [
            trim($row['student_first_name'].' '.$row['student_last_name']),
            $row['admission_no'],
            $row['grade'],
            $row['section'],
            trim($row['parent_first_name'].' '.$row['parent_last_name']),
            $row['parent_mobile'],
            $row['parent_email'],
        ], $rows));
    }
}
