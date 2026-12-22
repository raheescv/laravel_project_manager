<?php

namespace App\Services\Student;

use App\Exports\PreOrderToPrepareSheet;
use App\Models\User;
use App\Support\Student\StudentSettings;
use Illuminate\Support\Carbon;

/**
 * Merge-variable values for the daily pre-order report email (see config/email_templates.php).
 */
class PreOrderReportMailData
{
    public const MODULE = 'student_pre_order';

    public const TYPE = 'pre_order_report';

    private const CELL = 'padding:7px 8px;border-bottom:1px solid #ece5da;font-family:\'Segoe UI\',Helvetica,Arial,sans-serif;font-size:13px;line-height:1.45;color:#4a4238;';

    private const HEAD = 'padding:7px 8px;border-bottom:2px solid #d9cfbf;font-family:\'Segoe UI\',Helvetica,Arial,sans-serif;font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:#8c7f6d;text-align:left;';

    /**
     * @param  array{from: Carbon, to: Carbon, branchName: ?string, rows: list<array<string, mixed>>, students: int, quantity: float, total: float}  $report
     * @return array<string, string>
     */
    public function forReport(User $employee, array $report): array
    {
        return $this->values(
            employeeName: $employee->name,
            date: $report['from'],
            branchName: $report['branchName'] ?? 'all branches',
            students: $report['students'],
            quantity: $report['quantity'],
            total: $report['total'],
            items: PreOrderToPrepareSheet::itemsFrom($report['rows']),
        );
    }

    /**
     * @return array<string, string>
     */
    public function sample(?string $type = null): array
    {
        return $this->values(
            employeeName: 'Fatima Ali',
            date: StudentSettings::current()->preOrderPrintDay(),
            branchName: 'AIA-LUSAIL',
            students: 3,
            quantity: 5,
            total: 41,
            items: [['Bakery', 'Chocolate Chips Cookie', 3.0], ['Bakery', 'Cinnamon Roll', 1.0], ['Drinks', 'Orange Juice', 1.0]],
        );
    }

    /**
     * @param  list<array{0: string, 1: string, 2: float}>  $items
     * @return array<string, string>
     */
    private function values(string $employeeName, Carbon $date, string $branchName, int $students, float $quantity, float $total, array $items): array
    {
        return [
            'company_name' => tenant_cache('company_name', '') ?: config('app.name'),
            'employee_name' => $employeeName,
            'report_date' => $date->format('l, j F Y'),
            'branch_name' => $branchName,
            'students' => (string) $students,
            'items' => self::quantity($quantity),
            'total' => number_format($total, currency_decimals()),
            'currency' => base_currency()['code'] ?? 'QAR',
            'cutoff' => StudentSettings::current()->preOrderCutoffLabel(),
            'to_prepare_table' => self::table($items, $quantity),
        ];
    }

    /**
     * The "To prepare" list as an email-safe table (inline styles only).
     *
     * @param  list<array{0: string, 1: string, 2: float}>  $items
     */
    public static function table(array $items, float $quantity): string
    {
        if ($items === []) {
            return '<p>No paid pre-orders for this day.</p>';
        }

        $rows = collect($items)->map(fn (array $item): string => '<tr>'
            .'<td style="'.self::CELL.'">'.e($item[1]).'<br><span style="color:#8c7f6d;font-size:12px;">'.e($item[0]).'</span></td>'
            .'<td style="'.self::CELL.'text-align:right;font-weight:700;">'.self::quantity($item[2]).'</td>'
            .'</tr>')->implode('');

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;margin:0 0 20px;">'
            .'<tr><th style="'.self::HEAD.'">To prepare</th><th style="'.self::HEAD.'text-align:right;">Qty</th></tr>'
            .$rows
            .'<tr><td style="'.self::CELL.'font-weight:700;border-bottom:0;">Total</td><td style="'.self::CELL.'text-align:right;font-weight:700;border-bottom:0;">'.self::quantity($quantity).'</td></tr>'
            .'</table>';
    }

    private static function quantity(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 2, '.', ''), '0'), '.');
    }
}
