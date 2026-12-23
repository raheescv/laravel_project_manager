<?php

namespace App\Actions\Student\Card;

use App\Models\Branch;
use App\Models\Guardian;
use App\Models\StudentDetail;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * The "New Card - To be Issued" list for one day: every student registered that day
 * (pending approval or already approved) who has no card yet, at the given branches,
 * with their primary parent's contact details. Read-only.
 *
 * @phpstan-type Row array{date: Carbon, student_first_name: string, student_last_name: string, admission_no: string, grade: string, section: string, parent_first_name: string, parent_last_name: string, parent_email: string, parent_mobile: string}
 */
class NewCardReportAction
{
    /**
     * @param  list<int>  $branchIds
     * @return array{date: Carbon, branchName: ?string, rows: list<Row>}
     */
    public function execute(Carbon $date, array $branchIds = []): array
    {
        $details = StudentDetail::query()
            ->with(['account.guardians'])
            ->whereHas('account')
            ->whereBetween('created_at', [$date->copy()->startOfDay(), $date->copy()->endOfDay()])
            ->where(fn ($query) => $query->whereNull('card_uid')->orWhere('card_uid', ''))
            ->when($branchIds !== [], fn ($query) => $query->whereIn('branch_id', $branchIds))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return [
            'date' => $date->copy()->startOfDay(),
            'branchName' => $branchIds === [] ? null : (Branch::query()->whereKey($branchIds)->orderBy('name')->pluck('name')->implode(', ') ?: null),
            'rows' => $details->map(fn (StudentDetail $detail): array => self::row($detail))->values()->all(),
        ];
    }

    /**
     * @return Row
     */
    private static function row(StudentDetail $detail): array
    {
        /** @var Guardian|null $parent */
        $parent = $detail->account->guardians->sortByDesc(fn (Guardian $guardian) => (int) $guardian->pivot->is_primary)->first();
        [$studentFirst, $studentLast] = self::splitName((string) $detail->account->name);
        [$parentFirst, $parentLast] = self::splitName((string) $parent?->name);

        return [
            'date' => $detail->created_at,
            'student_first_name' => $studentFirst,
            'student_last_name' => $studentLast,
            'admission_no' => (string) $detail->admission_no,
            'grade' => (string) $detail->grade,
            'section' => (string) $detail->section,
            'parent_first_name' => $parentFirst,
            'parent_last_name' => $parentLast,
            'parent_email' => (string) $parent?->email,
            'parent_mobile' => (string) $parent?->mobile,
        ];
    }

    /**
     * Names are stored whole: the first word is the first name, the rest the last name.
     *
     * @return array{0: string, 1: string}
     */
    public static function splitName(string $name): array
    {
        $name = trim((string) preg_replace('/\s+/', ' ', $name));

        return [Str::before($name, ' '), str_contains($name, ' ') ? Str::after($name, ' ') : ''];
    }
}
