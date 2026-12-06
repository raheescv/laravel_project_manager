<?php

namespace App\Http\Requests\V1\Student;

use App\Actions\Student\ManualEntryAction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TopupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // `add` puts money on the card; `deduct` takes it back off (a refund or correction).
            'direction' => ['required', 'string', Rule::in([ManualEntryAction::ADD, ManualEntryAction::DEDUCT])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'paymentMethodId' => ['required', 'integer'],
            'reason' => ['required', 'string', 'max:255'],
            'date' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'direction.in' => 'The direction must be either add or deduct.',
            'amount.gt' => 'Enter an amount greater than zero.',
            'paymentMethodId.required' => 'Choose how the money was paid.',
            'reason.required' => 'Enter a reason for this entry.',
        ];
    }
}
