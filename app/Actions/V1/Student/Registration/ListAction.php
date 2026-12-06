<?php

namespace App\Actions\V1\Student\Registration;

use App\Http\Requests\V1\Student\RegistrationIndexRequest;
use App\Models\Account;
use App\Models\Guardian;

/**
 * The app's Registrations inbox: one row per family (parent) with students the
 * public registration form left pending — the same families, filters and counts
 * as the web Registrations page.
 */
class ListAction
{
    public const PER_PAGE = 20;

    /**
     * @return array{rows: array<int, array<string, mixed>>, current_page: int, last_page: int, total: int, stats: array{families: int, students: int, existing: int}, schools: array<int, array{id: int, name: string, count: int}>}
     */
    public function execute(RegistrationIndexRequest $request): array
    {
        $school = $request->validated('school');
        $parentType = (string) $request->validated('parent_type', '');
        $search = trim((string) $request->validated('search', ''));

        $page = Guardian::query()
            ->whereHas('pendingStudents', fn ($students) => $students->when(
                $school,
                fn ($query) => $query->whereHas('studentDetail', fn ($detail) => $detail->where('branch_id', (int) $school)),
            ))
            ->when($parentType === 'new', fn ($query) => $query->where('guardians.status', Guardian::PENDING))
            ->when($parentType === 'existing', fn ($query) => $query->where('guardians.status', '!=', Guardian::PENDING))
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.$search.'%';
                $query->where(fn ($inner) => $inner
                    ->where('guardians.name', 'like', $term)
                    ->orWhere('guardians.mobile', 'like', $term)
                    ->orWhere('guardians.id_no', 'like', $term)
                    ->orWhere('guardians.email', 'like', $term)
                    ->orWhereHas('pendingStudents', fn ($students) => $students->where('accounts.name', 'like', $term)));
            })
            ->with('pendingStudents.studentDetail.branch')
            ->orderByDesc('guardians.updated_at')
            ->paginate((int) $request->validated('per_page', self::PER_PAGE));

        $waiting = Guardian::query()->whereHas('pendingStudents')->with('pendingStudents.studentDetail.branch')->get();

        return [
            'rows' => $page->getCollection()->map(fn (Guardian $guardian) => self::family($guardian))->values()->all(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
            'stats' => [
                'families' => $waiting->count(),
                'students' => (int) $waiting->sum(fn (Guardian $guardian) => $guardian->pendingStudents->count()),
                'existing' => $waiting->reject(fn (Guardian $guardian) => $guardian->isPendingApproval())->count(),
            ],
            'schools' => $waiting
                ->flatMap(fn (Guardian $guardian) => $guardian->pendingStudents->pluck('studentDetail')->filter(fn ($detail) => $detail?->branch)->unique('branch_id'))
                ->groupBy('branch_id')
                ->map(fn ($details, $branchId) => ['id' => (int) $branchId, 'name' => (string) $details->first()->school, 'count' => $details->count()])
                ->sortBy('name')
                ->values()
                ->all(),
        ];
    }

    /**
     * One family as the app shows it: the parent and what they registered.
     *
     * @return array<string, mixed>
     */
    public static function family(Guardian $guardian): array
    {
        return [
            'id' => $guardian->id,
            'name' => $guardian->name,
            'mobile' => $guardian->mobile,
            'email' => $guardian->email,
            'id_no' => $guardian->id_no,
            // A parent new to the school gets a portal invite on approval; an existing one already has a login.
            'is_new_parent' => $guardian->isPendingApproval(),
            'submitted_at' => $guardian->updated_at?->toIso8601String(),
            'students' => $guardian->pendingStudents->map(function (Account $student): array {
                $detail = $student->studentDetail;

                return [
                    'account_id' => $student->id,
                    'name' => $student->name,
                    'id_no' => $student->id_no,
                    'admission_no' => $detail?->admission_no,
                    'grade' => $detail?->grade,
                    'section' => $detail?->section,
                    'school' => $detail?->branch?->locationLabel(),
                    // What the parent typed that did not fit a field (see Registration\CreateAction).
                    'notes' => $student->description,
                ];
            })->values()->all(),
        ];
    }
}
