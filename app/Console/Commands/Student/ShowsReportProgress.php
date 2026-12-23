<?php

namespace App\Console\Commands\Student;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Console output shared by the daily student report commands (student:pre-order-report,
 * student:new-card-report): the tenant being worked on, why it was skipped, who the
 * report goes to, and how the send went.
 *
 * @mixin \Illuminate\Console\Command
 */
trait ShowsReportProgress
{
    private function tenantHeading(string $subdomain): void
    {
        $this->newLine();
        $this->line("<options=bold>▸ {$subdomain}</>");
    }

    private function skipped(string $reason): void
    {
        $this->line("  <fg=gray>Skipped:</> {$reason}");
    }

    /**
     * Who the report goes to and at which branches; says so when no one asked for it.
     *
     * @param  Collection<int, User>  $recipients
     */
    private function showRecipients(Collection $recipients, string $switchName): void
    {
        if ($recipients->isEmpty()) {
            $this->warn("  No recipients: no active employee or user with an email has \"{$switchName}\" switched on. Nothing will be emailed.");

            return;
        }

        $branchNames = Branch::query()->pluck('name', 'id');
        $this->line("  Recipients ({$recipients->count()}):");
        $this->table(['Name', 'Email', 'Branches (one email each)'], $recipients->map(fn (User $user): array => [
            $user->name,
            $user->email,
            collect($user->operableBranchIds())->map(fn (int $id) => $branchNames[$id] ?? "#{$id}")->implode(', ') ?: '— no branch, skipped',
        ])->all());
    }

    /**
     * @param  array{success: bool, message: string, data?: array{sent: list<string>, failed: list<string>}}  $response
     */
    private function showResult(array $response): void
    {
        if ($response['success']) {
            $this->info('  ✔ '.$response['message']);
        } else {
            $this->warn('  ✘ Not sent: '.$response['message']);
        }
    }
}
