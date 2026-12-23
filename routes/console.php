<?php

use App\Services\TenantServerService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;
use Spatie\Health\Commands\DispatchQueueCheckJobsCommand;
use Spatie\Health\Commands\RunHealthChecksCommand;
use Spatie\Health\Commands\ScheduleCheckHeartbeatCommand;

// Heartbeat for Tenant Control → Server: proves cron is calling schedule:run.
Schedule::call(fn () => Cache::put(TenantServerService::HEARTBEAT_KEY, now()->toDateTimeString(), now()->addDay()))
    ->everyMinute()
    ->name('tenant-server-heartbeat');

Schedule::command('backup:run --only-db')->daily();
Schedule::command('property:status-check')->daily();

// Appointment reminders. Hourly, so an appointment entering the reminder window
// is picked up within the hour; reminder_sent_at makes repeat runs harmless.
Schedule::command('appointments:send-reminders')->hourly()->withoutOverlapping();
Schedule::command('backup:clean')->daily();

if (config('constants.auto_pull_enabled')) {
    Schedule::command('git:auto-pull '.config('constants.auto_pull_branch').' --force --build')
        ->everyMinute()
        ->withoutOverlapping();
}

// Process any remaining visitor batches that haven't reached batch size
Schedule::command('visitors:process-batches')->everyFiveMinutes();

// Heartbeats the production ScheduleCheck / QueueCheck read; without them both
// checks always fail and the daily health:check exits 1.
Schedule::command(ScheduleCheckHeartbeatCommand::class)->everyMinute();
Schedule::command(DispatchQueueCheckJobsCommand::class)->everyMinute();
Schedule::command(RunHealthChecksCommand::class)->daily();

// Close any sale day session left open from an earlier day, in the first hour
// of the new day. The command gates itself per tenant and only ever closes a
// session from a previous day, so no ->when() here: a single tenant's setting
// must not decide whether the command runs for everyone.
Schedule::command('sale-day-sessions:close-daily')
    ->everyFiveMinutes()
    ->between('00:00', '01:00')
    ->withoutOverlapping();

// Open a day session for every branch at the Working Day opening time (if
// enabled). Every minute so a session starts on the configured minute; the
// command is a cheap no-op for tenants that have not switched it on, and it
// gates itself per tenant, so no ->when() here.
Schedule::command('sale-day-sessions:open-daily')->everyMinute()->withoutOverlapping();

// QPay certification: student card top-ups with no result are inquired after 20 minutes.
Schedule::command('qpay:inquire-pending')->everyFiveMinutes()->withoutOverlapping();

// Canteen pre-orders: the minute a school day's cut-off passes, what is still unpaid
// is paid from the cards; at the report time in Settings the day's report goes to the
// employees who asked for it. Both gated per tenant inside the command (pre-orders
// open), so no ->when().
Schedule::command('student:pre-order-close')->everyMinute()->withoutOverlapping();
Schedule::command('student:pre-order-report')->everyMinute()->withoutOverlapping();

// Student cards: at the same daily report time, yesterday's registrations without a card
// ("New Card - To be Issued") go to whoever asked for them. Gated per tenant inside.
Schedule::command('student:new-card-report')->everyMinute()->withoutOverlapping();

Schedule::command('send:daily-sale-summary')->dailyAt('00:10');
Schedule::command('assets:post-depreciation')->dailyAt('00:15')->withoutOverlapping();

// ============================================================================
// Trading platform schedule
// ----------------------------------------------------------------------------
// Toggle TRADING_SCHEDULE_ENABLED=true in .env to flip these on. All entries
// run sequentially with withoutOverlapping() so a slow tick can never collide
// with the next one. Window times use config('app.timezone') (see trading.schedule).
// ----------------------------------------------------------------------------
if (config('trading.schedule.enabled')) {
    [$buyFrom, $buyTo] = config('trading.schedule.buy_between');
    [$sellFrom, $sellTo] = config('trading.schedule.sell_between');
    [$quickFrom, $quickTo] = config('trading.schedule.quick_between');

    // Unified pipeline — entry / exit / hard squareoff
    Schedule::command('trade:unified --action=buy --mode=live')
        ->everyFiveMinutes()->between($buyFrom, $buyTo)->withoutOverlapping();
    Schedule::command('trade:unified --action=sell --mode=live')
        ->everyFiveMinutes()->between($sellFrom, $sellTo)->withoutOverlapping();
    Schedule::command('trade:unified --action=squareoff --mode=live')
        ->dailyAt(config('trading.schedule.forced_flatten_at'))->withoutOverlapping();

    // Quick cycle — exit-first then single best entry, every 2 minutes
    Schedule::command('trade:quick --mode=live')
        ->everyTwoMinutes()->between($quickFrom, $quickTo)->weekdays()->withoutOverlapping();

    // Force flatten after the quick-trading window (Mon–Fri)
    Schedule::command('trade:quick --mode=live --sell-all')
        ->dailyAt(config('trading.schedule.quick_flatten_at'))->weekdays()->withoutOverlapping();

    // Daily AI post-mortem after the trading day ends
    Schedule::command('trade:analyse')
        ->dailyAt(config('trading.schedule.analyse_at'))->weekdays();
}
