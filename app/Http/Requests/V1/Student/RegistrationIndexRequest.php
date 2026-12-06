<?php

namespace App\Http\Requests\V1\Student;

use Illuminate\Foundation\Http\FormRequest;

class RegistrationIndexRequest extends FormRequest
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
            'search' => ['nullable', 'string', 'max:100'],
            // A branch id: the school the children were registered for.
            'school' => ['nullable', 'integer'],
            // `new` = the parent came from the form; `existing` = already a parent here.
            'parent_type' => ['nullable', 'string', 'in:new,existing'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'parent_type.in' => 'The parent type must be either new or existing.',
        ];
    }
}
