<?php

namespace App\Http\Requests\V1\Student;

use App\Models\Guardian;
use App\Models\StudentDetail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add or edit a student from the app. Uniqueness (admission number) and the
 * per-parent rules are enforced by the web actions it delegates to.
 */
class SaveRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'admissionNo' => ['required', 'string', 'max:30'],
            'gender' => ['nullable', 'string', Rule::in(array_keys(StudentDetail::GENDERS))],
            'dob' => ['nullable', 'date', 'before:today'],
            'grade' => ['nullable', 'string', 'max:30'],
            'section' => ['nullable', 'string', 'max:30'],
            'status' => ['nullable', 'string', Rule::in(array_keys(StudentDetail::STATUSES))],
            'mobile' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:150'],
            'idNo' => ['nullable', 'string', 'max:30'],
            'description' => ['nullable', 'string', 'max:1000'],
            // Sent whole: the student's parents become exactly this list.
            'guardians' => ['present', 'array', 'max:6'],
            'guardians.*.name' => ['required', 'string', 'max:100'],
            'guardians.*.mobile' => ['required', 'string', 'max:20'],
            'guardians.*.email' => ['nullable', 'email', 'max:150'],
            'guardians.*.relation' => ['required', 'string', Rule::in(array_keys(Guardian::RELATIONS))],
            'guardians.*.isPrimary' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Enter the student\'s name.',
            'admissionNo.required' => 'Enter the admission number.',
            'dob.before' => 'The date of birth must be in the past.',
            'guardians.*.name.required' => 'Enter each parent\'s name.',
            'guardians.*.mobile.required' => 'Enter each parent\'s mobile number.',
            'guardians.*.email.email' => 'A parent\'s email address is not valid.',
            'guardians.max' => 'A student can have at most 6 parents or guardians.',
        ];
    }
}
