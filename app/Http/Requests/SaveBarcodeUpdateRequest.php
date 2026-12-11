<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveBarcodeUpdateRequest extends FormRequest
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
            'items' => 'required|array|min:1|max:2000',
            'items.*.inventory_id' => 'required|integer|min:1|distinct',
            'items.*.barcode_number' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._\-]+$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Add at least one item to update.',
            'items.*.barcode_number.required' => 'Every item needs a barcode.',
            'items.*.barcode_number.max' => 'A barcode can be at most 64 characters.',
            'items.*.barcode_number.regex' => 'A barcode may only contain letters, numbers, dots, dashes and underscores.',
        ];
    }
}
