<?php

namespace App\Http\Requests\V1\Appointment;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The days the app's calendar shows (at most six weeks — a month view), and the month whose busy
 * days dot the date picker.
 */
class CalendarRequest extends FormRequest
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
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'month' => ['nullable', 'date_format:Y-m'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from.required' => 'Choose the first day to show.',
            'to.required' => 'Choose the last day to show.',
            'to.after_or_equal' => 'The last day cannot come before the first.',
        ];
    }
}
