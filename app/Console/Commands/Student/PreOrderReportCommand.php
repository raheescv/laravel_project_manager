<?php

namespace App\Console\Commands\Student;

use App\Actions\Student\PreOrder\ClientReportAction;
use App\Actions\Student\PreOrder\SendReportAction;
use App\Models\Branch;
use App\Models\Configuration;
use App\Models\Tenant;
use App\Services\TenantService;
use App\Support\ModuleAccess;
use App\Support\Student\StudentSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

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
 * Prints each tenant's progress: why it was skipped, the day's report, the recipients
 * (or that there are none) and the send result.
 */
class PreOrderReportCommand extends Command
{
    use ShowsReportProgress;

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
        $this->line("Pre-order report · {$now->format('D j M Y H:i')}".($this->option('date') ? " · forced for {$this->option('date')}" : '')." · {$tenantIds->count()} tenant(s) with student settings");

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
                $settings = StudentSettings::current();
                if (! ModuleAccess::school()) {
                    $this->skipped('the School module is off.');

                    continue;
                }
                if (! $settings->preOrdersOpen()) {
                    $this->skipped('canteen pre-orders are off (or no pre-order category is chosen).');

                    continue;
                }

                $date = $this->option('date')
                    ? Carbon::createFromFormat('Y-m-d', $this->option('date'))->startOfDay()
                    : $this->dateDue($settings, $now);
                if (is_string($date)) {
                    $this->skipped($date);

                    continue;
                }

                $this->line("  Reporting <options=bold>{$date->format('l, j F Y')}</>");
                $this->showReport($date);
                $this->showRecipients(SendReportAction::recipients(), 'Pre-order report email');

                $response = (new SendReportAction())->execute($date);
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
     * The day to report now: within [LATE_BY_MINUTES] of today's send time, the latest of
     * tomorrow and today that is a school day whose orders have closed, when it was not
     * reported yet. Otherwise why there is nothing to send now.
     */
    private function dateDue(StudentSettings $settings, Carbon $now): Carbon|string
    {
        $sendAt = $settings->preOrderReportSendAt($now);
        if ($now->lt($sendAt)) {
            return "not time yet: the report goes out at {$sendAt->format('H:i')}.";
        }
        if ($now->gt($sendAt->copy()->addMinutes(self::LATE_BY_MINUTES))) {
            return "today's send time {$sendAt->format('H:i')} passed more than ".self::LATE_BY_MINUTES.' minutes ago.';
        }

        $today = $now->copy()->startOfDay();
        $date = collect([$today->copy()->addDay(), $today])
            ->first(fn (Carbon $day): bool => $settings->isSchoolDay($day) && $settings->preOrderDeadline($day)->lte($now));
        if (! $date) {
            return 'neither today nor tomorrow is a school day whose orders have closed.';
        }

        $lastSent = Configuration::where('key', self::SENT_KEY)->value('value');
        if ($lastSent !== null && $date->toDateString() <= $lastSent) {
            return "the report for {$date->toDateString()} was already sent (last sent for {$lastSent}).";
        }

        $lastClosed = Configuration::where('key', PreOrderCloseCommand::SENT_KEY)->value('value');
        if ($lastClosed === null || $date->toDateString() > $lastClosed) {
            return "orders for {$date->toDateString()} are not closed yet: waiting for student:pre-order-close.";
        }

        return $date;
    }

    /** The day's paid pre-orders: totals per branch and what to prepare. */
    private function showReport(Carbon $date): void
    {
        $filters = ['from' => $date->toDateString(), 'to' => $date->toDateString()];
        $totals = ClientReportAction::totals($filters);
        $this->line("  Paid pre-orders: {$totals['orders']} order(s), {$totals['students']} student(s), ".(float) $totals['quantity'].' item(s), value '.number_format($totals['total'], 2));
        if ($totals['orders'] === 0) {
            $this->line('  <fg=gray>No paid pre-orders for this day: the emails will say so.</>');

            return;
        }

        $this->table(['Branch', 'Orders', 'Students', 'Items', 'Value'], Branch::query()->orderBy('name')->get(['id', 'name'])
            ->map(fn (Branch $branch): array => [$branch->name, ...ClientReportAction::totals([...$filters, 'branch_id' => $branch->id])])
            ->filter(fn (array $row): bool => $row['orders'] > 0)
            ->map(fn (array $row): array => [$row[0], $row['orders'], $row['students'], (float) $row['quantity'], number_format($row['total'], 2)])
            ->values()
            ->all());

        $this->line('  To prepare:');
        $this->table(['Item', 'Quantity', 'Value'], collect((new ClientReportAction())->execute($filters)['rows'])
            ->groupBy('product')
            ->map(fn (Collection $rows, string $product): array => [$product, (float) $rows->sum('quantity'), number_format((float) $rows->sum('value'), 2)])
            ->sortKeys()
            ->values()
            ->all());
    }
}
