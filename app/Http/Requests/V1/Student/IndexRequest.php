<?php

namespace App\Http\Requests\V1\Student;

use App\Models\StudentDetail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexRequest extends FormRequest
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
            'grade' => ['nullable', 'string', 'max:50'],
            'section' => ['nullable', 'string', 'max:50'],
            // Empty means every status; the app opens on "active", like the web list.
            'status' => ['nullable', 'string', Rule::in(array_keys(StudentDetail::STATUSES))],
            // `none` = no card linked yet.
            'card_status' => ['nullable', 'string', Rule::in(['none', StudentDetail::CARD_ACTIVE, StudentDetail::CARD_BLOCKED])],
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
            'status.in' => 'The status must be one of: '.implode(', ', array_keys(StudentDetail::STATUSES)).'.',
            'card_status.in' => 'The card status must be one of: none, active, blocked.',
            'per_page.max' => 'The per page value cannot exceed 100.',
        ];
    }
}
