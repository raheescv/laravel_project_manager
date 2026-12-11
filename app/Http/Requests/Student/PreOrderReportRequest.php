<?php

namespace App\Http\Requests\Student;

use App\Actions\Student\PreOrder\ClientReportAction;
use Illuminate\Foundation\Http\FormRequest;

/** The period, filters and file type of the client pre-order summary (PrintController::studentPreOrderReport). */
class PreOrderReportRequest extends FormRequest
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
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'branch' => ['nullable', 'integer'],
            'grade' => ['nullable', 'string', 'max:30'],
            'section' => ['nullable', 'string', 'max:30'],
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'in:'.implode(',', array_keys(ClientReportAction::SORTABLE))],
            'direction' => ['nullable', 'in:asc,desc'],
            'format' => ['nullable', 'in:pdf,excel'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from.required' => 'Pick the first day of the report.',
            'from.date_format' => 'The first day is not a valid date.',
            'to.required' => 'Pick the last day of the report.',
            'to.date_format' => 'The last day is not a valid date.',
            'to.after_or_equal' => 'The last day must be on or after the first day.',
            'format.in' => 'The report is made as a PDF or an Excel file.',
        ];
    }

    /**
     * The validated query as ClientReportAction filters.
     *
     * @return array{from: string, to: string, branch_id: ?int, grade: ?string, section: ?string, search: ?string, sort_field: ?string, sort_direction: ?string}
     */
    public function filters(): array
    {
        return [
            'from' => $this->validated('from'),
            'to' => $this->validated('to'),
            'branch_id' => $this->integer('branch') ?: null,
            'grade' => $this->validated('grade'),
            'section' => $this->validated('section'),
            'search' => $this->validated('search'),
            'sort_field' => $this->validated('sort'),
            'sort_direction' => $this->validated('direction'),
        ];
    }
}
