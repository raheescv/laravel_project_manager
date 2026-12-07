<?php

namespace App\Http\Requests\V1\AppRelease;

use Illuminate\Foundation\Http\FormRequest;

class LatestVersionRequest extends FormRequest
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
            'variant' => ['nullable', 'string', 'max:30', 'regex:/^[a-z0-9]+$/i'],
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
            'variant.regex' => 'The variant may only contain letters and numbers.',
        ];
    }
}
