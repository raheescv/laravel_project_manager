<?php

namespace App\Http\Requests\V1;

use App\Models\Product;
use App\Models\WeighedBarcode;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class GetProductsRequest extends FormRequest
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
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            // A product's barcode, or a weighed label's (answered with its product).
            'barcode' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (WeighedBarcode::findByBarcode($value) === null && ! Product::withoutGlobalScopes()->where('barcode', $value)->exists()) {
                    $fail('The selected barcode is invalid.');
                }
            }],
            'main_category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'sub_category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
            // The brand's name or its slug, as the showcase puts it in the URL.
            'brand' => ['nullable', 'string', 'max:255'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'hsn_code' => ['nullable', 'string', 'max:50'],
            'size' => ['nullable', 'string', 'max:50'],
            'sizes' => ['nullable', 'array', 'max:50'],
            'sizes.*' => ['string', 'max:50'],
            'color' => ['nullable', 'string', 'max:50'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => ['nullable', 'numeric', 'min:0'],
            'search' => ['nullable', 'string', 'max:100'],
            // Widen `search` to the description text. Off by default because it
            // forces a full row read per product; see GetProductsAction.
            'search_in_description' => ['nullable', 'boolean'],
            'sort_by' => ['nullable', 'string', 'in:name,price,mrp,cost,priority'],
            'sort_direction' => ['nullable', 'string', 'in:asc,desc'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'in_stock_only' => ['nullable', 'boolean'],
            // Only products with a 360° spin sequence behind them. The frames
            // themselves are a detail-view payload, so without this the caller
            // has no way to ask the question at all.
            'has_360' => ['nullable', 'boolean'],
            'type' => ['nullable', 'string', 'in:product,service'],
            // Storefront callers ask for only what is online visible (category and brand).
            'online_only' => ['nullable', 'boolean'],
            'group_by_family' => ['nullable', 'boolean'],
            'family_id' => ['nullable', 'integer'],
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
            'main_category_id.exists' => 'The selected category does not exist.',
            'sub_category_id.exists' => 'The selected sub category does not exist.',
            'brand_id.exists' => 'The selected brand does not exist.',
            'branch_id.exists' => 'The selected branch does not exist.',
            'sort_by.in' => 'The sort by field must be one of: name, price, mrp, cost, priority.',
            'sort_direction.in' => 'The sort direction must be either asc or desc.',
            'per_page.max' => 'The per page value cannot exceed 100.',
            'type.in' => 'The product type must be either product or service.',
        ];
    }

    /**
     * Get the validated data with defaults.
     *
     * @return array<string, mixed>
     */
    public function validatedWithDefaults(): array
    {
        $validated = $this->validated();

        return array_merge([
            'sort_by' => 'name',
            'sort_direction' => 'asc',
            'per_page' => 15,
            'page' => 1,
            'in_stock_only' => true,
            'search_in_description' => false,
        ], $validated);
    }
}
