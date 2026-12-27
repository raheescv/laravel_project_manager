<?php

namespace App\Http\Requests\V1\Parent;

use App\Models\StudentPreOrder;
use Illuminate\Foundation\Http\FormRequest;

class SavePreOrderRequest extends FormRequest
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
            'items' => ['required_without:plan', 'array', 'min:1', 'max:'.StudentPreOrder::MAX_LINES],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.StudentPreOrder::MAX_QUANTITY],
            // Weekly order: the meals for each school day (ISO weekday 1 = Monday … 7 = Sunday). A day left out,
            // or sent with no items, has no meal. Checked against the school days and the canteen menu by the action.
            'plan' => ['nullable', 'array', 'max:7'],
            'plan.*.weekday' => ['required', 'integer', 'between:1,7', 'distinct'],
            'plan.*.items' => ['present', 'array', 'max:'.StudentPreOrder::MAX_LINES],
            'plan.*.items.*.product_id' => ['required', 'integer'],
            'plan.*.items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.StudentPreOrder::MAX_QUANTITY],
            // Older weekly orders: one `items` list on these ISO weekdays.
            'weekdays' => ['nullable', 'array'],
            'weekdays.*' => ['integer', 'between:1,7'],
            // For the canteen, e.g. "No mayonnaise". Optional.
            'note' => ['nullable', 'string', 'max:200'],
            // `card` pays now from the student card (a weekly order: its coming week); `bank` waits for the bank card top-up
            // the portal opens next; `later` only saves, paid by a later save or from the card when each day's orders close.
            // A day order defaults to `card`, a weekly order to `later`.
            'pay' => ['nullable', 'string', 'in:card,bank,later'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Add at least one item to the order.',
            'items.min' => 'Add at least one item to the order.',
            'items.max' => 'An order can have up to '.StudentPreOrder::MAX_LINES.' different items.',
            'items.*.quantity.max' => 'You can order up to '.StudentPreOrder::MAX_QUANTITY.' of one item.',
            'items.required_without' => 'Add at least one item to the order.',
            'plan.*.items.max' => 'A day can have up to '.StudentPreOrder::MAX_LINES.' different items.',
            'plan.*.items.*.quantity.max' => 'You can order up to '.StudentPreOrder::MAX_QUANTITY.' of one item.',
            'plan.*.weekday.distinct' => 'Each day can appear only once in the weekly order.',
        ];
    }
}
