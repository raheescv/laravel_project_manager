<?php

namespace App\Console\Commands\Student;

use App\Actions\Student\PreOrder\SendReportAction;
use App\Models\Configuration;
use App\Models\Tenant;
use App\Services\TenantService;
use App\Support\ModuleAccess;
use App\Support\Student\StudentSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Each day at the report time in Settings → Student Cards → Canteen (or at the cut-off
 * time when none is set), email the pre-order report (SendReportAction) to the employees
 * who switched it on in their profile.
 *
 * The report covers the next day the kitchen prepares whose orders have closed: tomorrow
 * when its cut-off has passed (a day-before cut-off), else today. A day is reported once
 * (`SENT_KEY`), and only after student:pre-order-close has closed it, so weekly orders
 * charged at the cut-off are in it. Scheduled every minute; a send time missed by more
 * than [LATE_BY_MINUTES] is skipped. `--date=` sends a given day's report now.
 */
class PreOrderReportCommand extends Command
{
    public const SENT_KEY = 'pre_order_report_sent_for';

    /** How late the report may still go out after its send time. */
    public const LATE_BY_MINUTES = 60;

    protected $signature = 'student:pre-order-report {--date= : Send this day\'s (YYYY-MM-DD) report now, even if it was sent already}';

    protected $description = 'Email the daily canteen pre-order report to the employees who asked for it';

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
                $settings = StudentSettings::current();
                if (! ModuleAccess::school() || ! $settings->preOrdersOpen()) {
                    continue;
                }

                $date = $this->option('date')
                    ? Carbon::createFromFormat('Y-m-d', $this->option('date'))->startOfDay()
                    : $this->dateDue($settings, $now);
                if (! $date) {
                    continue;
                }

                $response = (new SendReportAction())->execute($date);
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
     * The day to report now, or null: within [LATE_BY_MINUTES] of today's send time, the
     * latest of tomorrow and today that is a school day whose orders have closed, when it
     * was not reported yet.
     */
    private function dateDue(StudentSettings $settings, Carbon $now): ?Carbon
    {
        $sendAt = $settings->preOrderReportSendAt($now);
        if ($now->lt($sendAt) || $now->gt($sendAt->copy()->addMinutes(self::LATE_BY_MINUTES))) {
            return null;
        }

        $today = $now->copy()->startOfDay();
        $date = collect([$today->copy()->addDay(), $today])
            ->first(fn (Carbon $day): bool => $settings->isSchoolDay($day) && $settings->preOrderDeadline($day)->lte($now));
        if (! $date) {
            return null;
        }

        $lastSent = Configuration::where('key', self::SENT_KEY)->value('value');
        $lastClosed = Configuration::where('key', PreOrderCloseCommand::SENT_KEY)->value('value');
        if (($lastSent !== null && $date->toDateString() <= $lastSent) || $lastClosed === null || $date->toDateString() > $lastClosed) {
            return null;
        }

        return $date;
    }
}
