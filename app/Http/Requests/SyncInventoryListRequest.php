<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SyncInventoryListRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'inventory_ids' => 'present|array|max:2000',
            'inventory_ids.*' => 'integer|min:1',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'inventory_ids.present' => 'The item list is missing.',
            'inventory_ids.*.integer' => 'Each item must be a valid inventory id.',
        ];
    }
}
