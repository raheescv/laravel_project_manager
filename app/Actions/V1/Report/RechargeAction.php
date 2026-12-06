<?php

namespace App\Actions\V1\Report;

use App\Models\JournalEntry;

class RechargeAction
{
    /** Journal sources a card top-up and a card refund post under (PostTopupJournalAction). */
    public const SOURCES = ['student_topup', 'student_topup_refund'];

    /** Reads every user's recharges, like the web Student Recharge report. */
    public const FULL_HISTORY_PERMISSION = 'report.student recharge';

    /**
     * Any one of these opens the recharges breakdown: the full report, or the
     * office's own top-up permissions (which then see their own entries).
     *
     * @var list<string>
     */
    public const ACCESS_PERMISSIONS = [self::FULL_HISTORY_PERMISSION, 'student topup.view', 'student topup.create', 'student topup.refund'];

    /**
     * Student card recharges for the period: every top-up and refund that put
     * money on a card or took it off, office entries and settled online
     * payments alike, newest first. One row per student-side ledger line, so
     * the figures are the ones on the student's statement.
     *
     * Read from the ledger, not qpay_transactions: a failed or pending online
     * payment never reached the card and is the web QPay Recharge report's job.
     * [$recordedBy] narrows it to the entries one user recorded — what someone
     * without the full recharge report sees.
     *
     * Sorted by date unless [$sort] asks for the amount (`amount`) or the
     * student's name (`name`).
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array<string, mixed>, 2: int}
     */
    public function execute(
        ?string $startDate,
        ?string $endDate,
        ?int $branchId,
        ?int $recordedBy,
        int $page,
        int $perPage,
        ?string $sort = null,
        string $direction = 'desc'
    ): array {
        $base = JournalEntry::query()
            ->join('accounts as students', 'students.id', '=', 'journal_entries.account_id')
            ->where('students.model', 'student')
            ->whereIn('journal_entries.source', self::SOURCES)
            ->when($startDate, fn ($q, $value) => $q->where('journal_entries.date', '>=', $value))
            ->when($endDate, fn ($q, $value) => $q->where('journal_entries.date', '<=', $value))
            ->when($branchId, fn ($q, $value) => $q->where('journal_entries.branch_id', $value))
            ->when($recordedBy, fn ($q, $value) => $q->where('journal_entries.created_by', $value));

        $totals = (clone $base)
            ->selectRaw('COUNT(*) as line_count')
            ->selectRaw('COUNT(DISTINCT journal_entries.account_id) as student_count')
            ->selectRaw('COALESCE(SUM(journal_entries.credit), 0) as topups')
            ->selectRaw('COALESCE(SUM(journal_entries.debit), 0) as refunds')
            ->first();

        $rows = (clone $base)
            ->leftJoin('accounts as methods', 'methods.id', '=', 'journal_entries.counter_account_id')
            ->leftJoin('users as recorders', 'recorders.id', '=', 'journal_entries.created_by')
            ->leftJoin('qpay_transactions', function ($join): void {
                $join->on('qpay_transactions.id', '=', 'journal_entries.model_id')
                    ->where('journal_entries.model', '=', 'QpayTransaction');
            })
            ->leftJoin('guardians', 'guardians.id', '=', 'qpay_transactions.guardian_id')
            ->select([
                'journal_entries.id',
                'journal_entries.account_id',
                'journal_entries.date',
                'journal_entries.created_at',
                'journal_entries.source',
                'journal_entries.model',
                'journal_entries.reference_number',
                'journal_entries.remarks',
                'students.name as student_name',
                'methods.name as method_name',
                'recorders.name as recorder_name',
                'guardians.name as guardian_name',
            ])
            ->selectRaw('journal_entries.credit - journal_entries.debit as amount')
            ->orderBy($this->orderColumn($sort), $direction)
            ->orderBy('journal_entries.id', $direction)
            ->forPage($page, $perPage)
            ->get()
            ->map(function (JournalEntry $entry): array {
                $online = $entry->model === 'QpayTransaction';

                return [
                    'id' => (string) $entry->id,
                    'student_id' => (string) $entry->account_id,
                    'student_name' => $entry->getAttribute('student_name'),
                    'date' => $entry->date,
                    'time' => $entry->created_at?->format('H:i'),
                    'type' => $entry->source === 'student_topup_refund' ? 'refund' : 'topup',
                    'channel' => $online ? 'Online' : 'Office',
                    'method' => $entry->getAttribute('method_name'),
                    'reference' => $entry->reference_number,
                    'note' => $entry->remarks,
                    'recorded_by' => $online
                        ? ($entry->getAttribute('guardian_name') ?: $entry->getAttribute('recorder_name'))
                        : $entry->getAttribute('recorder_name'),
                    'amount' => round((float) $entry->getAttribute('amount'), 2),
                ];
            })
            ->all();

        $topups = (float) $totals->getAttribute('topups');
        $refunds = (float) $totals->getAttribute('refunds');
        $total = (int) $totals->getAttribute('line_count');

        $summary = [
            'rows' => $total,
            'students' => (int) $totals->getAttribute('student_count'),
            'total_topups' => round($topups, 2),
            'total_refunds' => round($refunds, 2),
            'total_amount' => round($topups - $refunds, 2),
            'scope' => $recordedBy ? 'mine' : 'all',
        ];

        return [$rows, $summary, $total];
    }

    private function orderColumn(?string $sort): string
    {
        return match ($sort) {
            'amount' => 'amount',
            'name' => 'student_name',
            default => 'journal_entries.date',
        };
    }
}
