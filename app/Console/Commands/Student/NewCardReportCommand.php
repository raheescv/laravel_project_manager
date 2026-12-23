<?php

namespace App\Console\Commands\Student;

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
 */
class NewCardReportCommand extends Command
{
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

        foreach ($tenantIds as $tenantId) {
            $tenant = Tenant::find($tenantId);
            if (! $tenant || ! $tenant->is_active) {
                continue;
            }

            $tenantService->setCurrentTenant($tenant);
            try {
                if (! ModuleAccess::school()) {
                    continue;
                }

                $date = $this->option('date')
                    ? Carbon::createFromFormat('Y-m-d', $this->option('date'))->startOfDay()
                    : $this->dateDue(StudentSettings::current(), $now);
                if (! $date) {
                    continue;
                }

                $response = (new SendNewCardReportAction())->execute($date);
                $this->line("{$tenant->subdomain} {$date->toDateString()}: {$response['message']}");
                if (! $this->option('date')) {
                    Configuration::updateOrCreate(['key' => self::SENT_KEY], ['value' => $date->toDateString()]);
                }
            } catch (\Throwable $th) {
                report($th);
                $this->error("{$tenant->subdomain}: {$th->getMessage()}");
            } finally {
                $tenantService->clearCurrentTenant();
            }
        }

        return self::SUCCESS;
    }

    /**
     * Yesterday, when today's send time has come (and is not more than an hour gone) and
     * yesterday was not reported yet; otherwise null.
     */
    private function dateDue(StudentSettings $settings, Carbon $now): ?Carbon
    {
        $sendAt = $settings->preOrderReportSendAt($now);
        if ($now->lt($sendAt) || $now->gt($sendAt->copy()->addMinutes(PreOrderReportCommand::LATE_BY_MINUTES))) {
            return null;
        }

        $date = $now->copy()->subDay()->startOfDay();
        $lastSent = Configuration::where('key', self::SENT_KEY)->value('value');
        if ($lastSent !== null && $date->toDateString() <= $lastSent) {
            return null;
        }

        return $date;
    }
}
