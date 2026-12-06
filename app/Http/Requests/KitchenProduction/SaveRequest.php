<?php

namespace App\Http\Requests\KitchenProduction;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A production entry from the Vue page: saved as a draft or completed. The
 * route's can() decides who may send it; the actions guard the rest.
 */
class SaveRequest extends FormRequest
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
            'date' => ['required', 'date'],
            'title' => ['required', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', 'in:pending,completed'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.inventory_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'items.*.remarks' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date.required' => 'Pick the production date.',
            'title.required' => 'Give this production a title.',
            'items.required' => 'Add at least one product.',
            'items.min' => 'Add at least one product.',
            'items.*.quantity.required' => 'Enter the produced quantity.',
            'items.*.quantity.gt' => 'The quantity must be above zero.',
            'status.in' => 'Save it as a draft or complete it.',
        ];
    }
}
