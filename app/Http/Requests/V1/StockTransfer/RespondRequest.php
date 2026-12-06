<?php

namespace App\Http\Requests\V1\StockTransfer;

use Illuminate\Foundation\Http\FormRequest;

/**
 * An answer to a transfer: approve / confirm receipt carry per-line quantities
 * keyed by transfer item id (a missing line takes its full quantity); reject
 * and cancel carry only the optional note.
 */
class RespondRequest extends FormRequest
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
            'quantities' => ['sometimes', 'array'],
            'quantities.*' => ['numeric', 'min:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'quantities.*.numeric' => 'Every quantity must be a number.',
            'quantities.*.min' => 'A quantity cannot be negative.',
            'note.max' => 'The note can be at most 255 characters.',
        ];
    }
}
