<?php

namespace App\Actions\V1\Student;

use App\Actions\Student\GetBalanceAction;
use App\Http\Requests\V1\Student\IndexRequest;
use App\Livewire\Student\Table as StudentTable;
use App\Models\StudentDetail;

/**
 * The Students list in the app: the web student list's own filters
 * (StudentTable::filteredQuery), paginated, each row carrying its card balance.
 *
 * Grades and sections come back on every page so the app can offer them as
 * filter chips without a second request.
 */
class ListAction
{
    public const PER_PAGE = 30;

    /**
     * @return array{rows: array<int, array<string, mixed>>, current_page: int, last_page: int, total: int, grades: array<int, string>, sections: array<int, string>}
     */
    public function execute(IndexRequest $request): array
    {
        $page = StudentTable::filteredQuery([
            'search' => (string) $request->validated('search', ''),
            'grade' => (string) $request->validated('grade', ''),
            'section' => (string) $request->validated('section', ''),
            'status' => (string) $request->validated('status', ''),
            'card_status' => (string) $request->validated('card_status', ''),
        ])
            ->select('accounts.id', 'accounts.name', 'accounts.image', 'student_details.admission_no', 'student_details.grade', 'student_details.section', 'student_details.status as student_status', 'student_details.card_uid', 'student_details.card_status')
            ->orderBy('accounts.name')
            ->orderBy('accounts.id')
            ->paginate((int) $request->validated('per_page', self::PER_PAGE));

        $balances = (new GetBalanceAction())->many($page->getCollection()->pluck('id')->all());

        return [
            'rows' => $page->getCollection()->map(fn ($student) => [
                'account_id' => $student->id,
                'name' => $student->name,
                'image_url' => $student->image ? $student->image_url : null,
                'admission_no' => $student->admission_no,
                'grade' => $student->grade,
                'section' => $student->section,
                'status' => $student->student_status,
                'card_uid' => $student->card_uid,
                'card_status' => $student->card_status,
                'balance' => $balances[$student->id] ?? 0.0,
            ])->values()->all(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
            'grades' => StudentDetail::whereNotNull('grade')->where('grade', '!=', '')->distinct()->orderBy('grade')->pluck('grade')->all(),
            'sections' => StudentDetail::whereNotNull('section')->where('section', '!=', '')->distinct()->orderBy('section')->pluck('section')->all(),
        ];
    }
}
