<?php

namespace App\Http\Requests\Inventory\StockCheck;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStockCheckItemProductRequest extends FormRequest
{
    /**
     * Barcode corrections ride on the stock check permission; touching a
     * price (cost or MRP) needs the dedicated price permission as well.
     */
    public function authorize(): bool
    {
        $user = $this->user();

        if ($this->hasAny(['cost', 'mrp']) && ! $user?->can('inventory.stock check price edit')) {
            return false;
        }

        if ($this->has('barcode_number') && ! $user?->can('inventory.stock check')) {
            return false;
        }

        return true;
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'cost' => ['sometimes', 'required', 'numeric', 'min:0'],
            'mrp' => ['sometimes', 'required', 'numeric', 'min:0'],
            'barcode_number' => ['sometimes', 'required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cost.min' => 'Cost cannot be negative.',
            'mrp.min' => 'MRP cannot be negative.',
            'barcode_number.required' => 'Barcode cannot be empty.',
        ];
    }

    protected function failedAuthorization(): void
    {
        abort(403, 'You do not have permission to change these product details.');
    }
}
