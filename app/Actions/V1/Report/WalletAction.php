<?php

namespace App\Actions\V1\Report;

use App\Livewire\Report\Student\WalletReport;
use Illuminate\Support\Carbon;

class WalletAction
{
    /** The web Student Wallet report's permission; the mobile Reports ▸ Wallet uses the same one. */
    public const PERMISSION = 'report.student wallet';

    /**
     * The filters the web Student Wallet report would use for this period: active
     * students, sorted by name, or by closing balance (`amount`).
     *
     * @return array<string, mixed>
     */
    public static function filters(?string $startDate, ?string $endDate, ?string $sort = null, string $direction = 'asc'): array
    {
        return [
            'search' => '',
            'grade' => '',
            'section' => '',
            'status' => 'active',
            'from_date' => $startDate,
            'to_date' => $endDate,
            'overdrawn_only' => false,
            'sort_field' => $sort === 'amount' ? 'closing_balance' : 'accounts.name',
            'sort_direction' => $direction === 'desc' ? 'desc' : 'asc',
        ];
    }

    /**
     * Every active student's card for the period: opening balance, money added and
     * spent in it, the paid pre-orders served after it (furthest date and amount)
     * and the closing balance. The rows come from the web report's own query, so
     * the app, the web screen and both Excel files always agree.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array<string, mixed>, 2: int}
     */
    public function execute(?string $startDate, ?string $endDate, int $page, int $perPage, ?string $sort = null, string $direction = 'asc'): array
    {
        $filters = self::filters($startDate, $endDate, $sort, $direction);
        $totals = WalletReport::totals($filters);

        $rows = WalletReport::filteredQuery($filters)
            ->orderBy('accounts.id')
            ->forPage($page, $perPage)
            ->get()
            ->map(fn ($row): array => [
                'id' => (string) $row->id,
                'student_name' => $row->name,
                'admission_no' => (string) $row->admission_no,
                'grade' => (string) $row->grade,
                'section' => (string) $row->section,
                'status' => (string) $row->student_status,
                'card_uid' => (string) $row->card_uid,
                'card_status' => $row->card_uid ? (string) $row->card_status : '',
                'opening' => round((float) $row->opening_balance, 2),
                'added' => round((float) $row->period_in, 2),
                'spent' => round((float) $row->period_out, 2),
                'order_placed_till' => $row->order_placed_till ? Carbon::parse($row->order_placed_till)->toDateString() : null,
                'order_placed_amount' => round((float) $row->order_placed_amount, 2),
                'closing' => round((float) $row->closing_balance, 2),
            ])
            ->all();

        $total = (int) $totals->students;
        $summary = [
            'students' => $total,
            'total_opening' => round((float) $totals->opening, 2),
            'total_added' => round((float) $totals->period_in, 2),
            'total_spent' => round((float) $totals->period_out, 2),
            'total_order_placed' => round((float) $totals->order_placed, 2),
            'total_amount' => round((float) $totals->closing, 2),
            'overdrawn_students' => (int) $totals->overdrawn_students,
        ];

        return [$rows, $summary, $total];
    }
}
