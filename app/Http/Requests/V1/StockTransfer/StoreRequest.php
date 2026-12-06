<?php

namespace App\Http\Requests\V1\StockTransfer;

use App\Models\InventoryTransfer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A new stock transfer (send) or stock request from the app. The current
 * branch is always one end: the sender of a transfer, the receiver of a request;
 * `other_branch_id` is the other end.
 */
class StoreRequest extends FormRequest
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
            'type' => ['required', Rule::in([InventoryTransfer::TYPE_SEND, InventoryTransfer::TYPE_REQUEST])],
            'other_branch_id' => ['required', 'integer'],
            'date' => ['nullable', 'date'],
            'description' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.inventory_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.in' => 'Choose either a transfer or a stock request.',
            'other_branch_id.required' => 'Choose the other branch.',
            'items.required' => 'Add at least one item.',
            'items.min' => 'Add at least one item.',
            'items.*.quantity.gt' => 'Every quantity must be more than zero.',
        ];
    }
}
