<?php

namespace App\Http\Requests\Employee;

use App\Actions\Employee\Duty\MarkOffAction;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Marks an employee off for one day or several from the salon calendar, or
 * puts them back on their weekly pattern for those days.
 */
class MarkOffRequest extends FormRequest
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
        return [
            'employee_id' => ['required', 'integer'],
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.$this->date('from', 'Y-m-d')?->addDays(MarkOffAction::MAX_DAYS - 1)->toDateString()],
            'off' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'employee_id.required' => 'Choose who is off.',
            'from.required' => 'Choose the first day off.',
            'to.required' => 'Choose the last day off.',
            'to.after_or_equal' => 'The last day off cannot be before the first.',
            'to.before_or_equal' => 'Mark at most '.MarkOffAction::MAX_DAYS.' days off at a time.',
        ];
    }
}
