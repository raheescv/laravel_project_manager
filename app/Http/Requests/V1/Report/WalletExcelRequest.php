<?php

namespace App\Http\Requests\V1\Report;

use App\Actions\V1\Report\WalletAction;
use Illuminate\Foundation\Http\FormRequest;

class WalletExcelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(WalletAction::PERMISSION) ?? false;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'startDate' => ['nullable', 'date'],
            'endDate' => ['nullable', 'date', 'after_or_equal:startDate'],
            'sort' => ['nullable', 'string', 'in:name,amount'],
            'direction' => ['nullable', 'string', 'in:asc,desc'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'endDate.after_or_equal' => 'The end date must be on or after the start date.',
            'sort.in' => 'The sort must be name or amount.',
            'direction.in' => 'The direction must be asc or desc.',
        ];
    }
}
