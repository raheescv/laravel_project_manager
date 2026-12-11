<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LookupBarcodeUpdateItemsRequest extends FormRequest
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
            'inventory_ids' => 'nullable|array|max:2000|required_without_all:product_code,barcode',
            'inventory_ids.*' => 'integer|min:1',
            'product_code' => 'nullable|string|max:100',
            'barcode' => 'nullable|string|max:100',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'inventory_ids.required_without_all' => 'Give inventory ids, a product code or a barcode to look up.',
        ];
    }
}
