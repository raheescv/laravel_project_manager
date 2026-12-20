<?php

namespace App\Actions\Employee\Duty;

use App\Models\EmployeeDuty;
use Exception;

/**
 * Saves Employee → Duty Roster: each employee's weekly pattern and the
 * one-day changes of the week shown. A pattern day equal to the salon's hours
 * with no break is the default, so its row is removed rather than kept; a
 * one-day change sent as null is removed so the pattern applies again.
 * The caller owns the transaction.
 */
class SaveRosterAction
{
    private int $userId;

    /**
     * @param  array{employees: list<array{id: int, pattern: list<array<string, ?string>>, dates?: array<string, ?array<string, ?string>>}>}  $data
     * @param  list<int>  $staffIds  the employees this roster may change (the branch's staff)
     * @return array{success: bool, message: string, data?: list<int>}
     */
    public function execute(array $data, array $staffIds, int $userId): array
    {
        $this->userId = $userId;
        try {
            $saved = [];
            foreach ($data['employees'] as $employee) {
                $employeeId = (int) $employee['id'];
                if (! in_array($employeeId, $staffIds, true)) {
                    throw new Exception('That employee is not on this branch\'s roster.', 1);
                }
                foreach (array_values($employee['pattern']) as $weekday => $duty) {
                    $this->put($employeeId, 'weekday', $weekday, $duty);
                }
                foreach ($employee['dates'] ?? [] as $date => $duty) {
                    $duty === null
                        ? EmployeeDuty::query()->where('employee_id', $employeeId)->whereDate('date', $date)->delete()
                        : $this->put($employeeId, 'date', $date, $duty);
                }
                $saved[] = $employeeId;
            }

            $return = ['success' => true, 'message' => 'Duty roster saved.', 'data' => $saved];
        } catch (\Throwable $th) {
            $return = ['success' => false, 'message' => $th->getMessage()];
        }

        return $return;
    }

    /**
     * @param  array<string, ?string>  $duty
     */
    private function put(int $employeeId, string $column, int|string $value, array $duty): void
    {
        if ($problem = EmployeeDuty::problem($duty)) {
            throw new Exception($problem, 1);
        }
        $duty = EmployeeDuty::duty($duty['mode'], $duty['start'] ?? null, $duty['end'] ?? null, $duty['break_start'] ?? null, $duty['break_end'] ?? null);

        $query = EmployeeDuty::query()->where('employee_id', $employeeId);
        $query = $column === 'date' ? $query->whereDate('date', $value) : $query->where('weekday', $value);

        if ($column === 'weekday' && $duty === EmployeeDuty::standard()) {
            $query->delete();

            return;
        }

        $row = $query->first() ?? new EmployeeDuty(['employee_id' => $employeeId, $column => $value, 'created_by' => $this->userId]);
        $row->fill([
            'mode' => $duty['mode'],
            'start_time' => $duty['start'],
            'end_time' => $duty['end'],
            'break_start' => $duty['break_start'],
            'break_end' => $duty['break_end'],
            'updated_by' => $this->userId,
        ])->save();
    }
}
