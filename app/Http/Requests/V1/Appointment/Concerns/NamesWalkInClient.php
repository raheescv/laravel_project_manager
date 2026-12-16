<?php

namespace App\Http\Requests\V1\Appointment\Concerns;

/**
 * Lets the app name a walk-in client by `customer_name` (and `customer_mobile`)
 * instead of an existing `account_id`; the server finds or creates the account.
 */
trait NamesWalkInClient
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['account_id'] = ['required_without:customer_name', 'nullable', ...array_filter($rules['account_id'], fn (mixed $rule): bool => $rule !== 'required')];
        $rules['customer_name'] = ['required_without:account_id', 'nullable', 'string', 'max:100'];
        $rules['customer_mobile'] = ['nullable', 'string', 'max:20'];

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'account_id.required_without' => 'Choose the client.',
            'customer_name.required_without' => 'Choose the client.',
        ];
    }
}
