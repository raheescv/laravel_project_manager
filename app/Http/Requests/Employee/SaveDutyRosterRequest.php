<?php

namespace App\Http\Requests\Employee;

use App\Models\EmployeeDuty;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Save from Employee → Duty Roster: for each changed employee, the weekly
 * pattern (Sunday first) and the one-day changes of the week shown. A date
 * sent as null goes back to the weekly pattern.
 */
class SaveDutyRosterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $time = ['nullable', 'date_format:H:i'];
        $mode = ['required', Rule::in(EmployeeDuty::MODES)];

        return [
            'week' => ['required', 'date_format:Y-m-d'],
            'employees' => ['required', 'array', 'min:1'],
            'employees.*.id' => ['required', 'integer'],
            'employees.*.pattern' => ['required', 'array', 'size:7'],
            'employees.*.pattern.*.mode' => $mode,
            'employees.*.pattern.*.start' => $time,
            'employees.*.pattern.*.end' => $time,
            'employees.*.pattern.*.break_start' => $time,
            'employees.*.pattern.*.break_end' => $time,
            'employees.*.dates' => ['sometimes', 'array'],
            'employees.*.dates.*' => ['nullable', 'array'],
            'employees.*.dates.*.mode' => ['nullable', Rule::in(EmployeeDuty::MODES)],
            'employees.*.dates.*.start' => $time,
            'employees.*.dates.*.end' => $time,
            'employees.*.dates.*.break_start' => $time,
            'employees.*.dates.*.break_end' => $time,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'week.required' => 'Which week is this roster for?',
            'employees.required' => 'There is nothing to save.',
            'employees.*.pattern.size' => 'A weekly pattern has seven days.',
            '*.mode.in' => 'Choose Salon hours, Own hours or Off.',
            '*.date_format' => 'Times must look like 09:30.',
        ];
    }

    /**
     * Each day must make sense on its own, and one-day changes must fall inside the week.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $from = Carbon::parse($this->input('week'))->startOfDay();
            $to = $from->copy()->addDays(6);
            foreach ($this->input('employees', []) as $i => $employee) {
                foreach (array_values($employee['pattern'] ?? []) as $weekday => $duty) {
                    if ($problem = EmployeeDuty::problem($duty)) {
                        $validator->errors()->add("employees.$i.pattern.$weekday", $problem);
                    }
                }
                foreach ($employee['dates'] ?? [] as $date => $duty) {
                    $day = Carbon::hasFormat((string) $date, 'Y-m-d') ? Carbon::parse($date) : null;
                    if (! $day || $day->lt($from) || $day->gt($to)) {
                        $validator->errors()->add("employees.$i.dates", 'A one-day change must fall inside the week shown.');
                    } elseif ($duty !== null && ($problem = EmployeeDuty::problem($duty))) {
                        $validator->errors()->add("employees.$i.dates.$date", $problem);
                    }
                }
            }
        }];
    }
}
