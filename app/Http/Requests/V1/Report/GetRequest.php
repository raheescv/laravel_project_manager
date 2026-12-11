<?php

namespace App\Http\Requests\V1\Report;

use App\Actions\V1\Report\RechargeAction;
use App\Actions\V1\Report\WalletAction;
use Illuminate\Foundation\Http\FormRequest;

class GetRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return match ($this->input('type')) {
            'recharges' => $this->user()?->canAny(RechargeAction::ACCESS_PERMISSIONS) ?? false,
            'wallet' => $this->user()?->can(WalletAction::PERMISSION) ?? false,
            default => true,
        };
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', 'in:billwise,employeewise,itemwise,categorywise,commission,recharges,wallet,overview'],
            'startDate' => ['nullable', 'date'],
            'endDate' => ['nullable', 'date', 'after_or_equal:startDate'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'employee_id' => ['nullable', 'integer', 'exists:users,id'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'product_type' => ['nullable', 'string', 'in:product,service,asset'],
            'sort' => ['nullable', 'string', 'in:amount,quantity,bills,name,net,date'],
            'direction' => ['nullable', 'string', 'in:asc,desc'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'type.in' => 'The report type must be billwise, employeewise, itemwise, categorywise, commission, recharges, wallet or overview.',
            'sort.in' => 'The sort must be amount, quantity, bills, name, net or date.',
            'direction.in' => 'The direction must be asc or desc.',
            'employee_id.exists' => 'The selected employee does not exist.',
            'product_id.exists' => 'The selected product does not exist.',
        ];
    }
}
