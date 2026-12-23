<?php

namespace App\Services\Student;

use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Merge-variable values for the daily "New Card - To be Issued" email (see config/email_templates.php).
 */
class NewCardReportMailData
{
    public const MODULE = 'student_card';

    public const TYPE = 'new_card_report';

    private const CELL = 'padding:7px 8px;border-bottom:1px solid #ece5da;font-family:\'Segoe UI\',Helvetica,Arial,sans-serif;font-size:13px;line-height:1.45;color:#4a4238;';

    private const HEAD = 'padding:7px 8px;border-bottom:2px solid #d9cfbf;font-family:\'Segoe UI\',Helvetica,Arial,sans-serif;font-size:11px;letter-spacing:.06em;text-transform:uppercase;color:#8c7f6d;text-align:left;';

    /**
     * @param  array{date: Carbon, branchName: ?string, rows: list<array<string, mixed>>}  $report
     * @return array<string, string>
     */
    public function forReport(User $recipient, array $report): array
    {
        return $this->values($recipient->name, $report['date'], $report['branchName'] ?? 'all branches', $report['rows']);
    }

    /**
     * @return array<string, string>
     */
    public function sample(?string $type = null): array
    {
        return $this->values('Fatima Ali', now()->subDay(), 'AIA-LUSAIL', [
            ['student_first_name' => 'Omar', 'student_last_name' => 'Hassan', 'admission_no' => '20261045', 'grade' => '4', 'section' => 'B', 'parent_first_name' => 'Khalid', 'parent_last_name' => 'Hassan', 'parent_mobile' => '55512345'],
            ['student_first_name' => 'Layla', 'student_last_name' => 'Ahmed', 'admission_no' => '20261046', 'grade' => '7', 'section' => 'A', 'parent_first_name' => 'Sara', 'parent_last_name' => 'Ahmed', 'parent_mobile' => '66654321'],
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, string>
     */
    private function values(string $recipientName, Carbon $date, string $branchName, array $rows): array
    {
        return [
            'company_name' => tenant_cache('company_name', '') ?: config('app.name'),
            'employee_name' => $recipientName,
            'report_date' => $date->format('l, j F Y'),
            'branch_name' => $branchName,
            'students' => (string) count($rows),
            'students_table' => self::table($rows),
        ];
    }

    /**
     * The students as an email-safe table (inline styles only).
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public static function table(array $rows): string
    {
        if ($rows === []) {
            return '<p>No new students registered on this day.</p>';
        }

        $body = collect($rows)->map(fn (array $row): string => '<tr>'
            .'<td style="'.self::CELL.'">'.e(trim($row['student_first_name'].' '.$row['student_last_name'])).'<br><span style="color:#8c7f6d;font-size:12px;">'.e($row['admission_no']).'</span></td>'
            .'<td style="'.self::CELL.'">'.e(trim($row['grade'].' '.$row['section'])).'</td>'
            .'<td style="'.self::CELL.'">'.e(trim($row['parent_first_name'].' '.$row['parent_last_name'])).'<br><span style="color:#8c7f6d;font-size:12px;">'.e($row['parent_mobile']).'</span></td>'
            .'</tr>')->implode('');

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;margin:0 0 20px;">'
            .'<tr><th style="'.self::HEAD.'">Student</th><th style="'.self::HEAD.'">Grade</th><th style="'.self::HEAD.'">Parent</th></tr>'
            .$body
            .'</table>';
    }
}
