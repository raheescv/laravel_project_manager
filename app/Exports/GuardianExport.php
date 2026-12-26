<?php

namespace App\Exports;

use App\Livewire\Student\GuardianTable;
use App\Models\Guardian;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/**
 * Parents as filtered on the Parents screen. Same filter query as the screen
 * (GuardianTable::filteredQuery), so the file always matches what was on screen.
 */
class GuardianExport implements FromQuery, ShouldAutoSize, WithHeadings, WithMapping
{
    use Exportable;

    /** @param  array{search?: string, status?: string}  $filters */
    public function __construct(public array $filters = []) {}

    /** @return Builder<Guardian> */
    public function query(): Builder
    {
        return GuardianTable::filteredQuery($this->filters)
            ->with([
                'students:accounts.id,accounts.name',
                'students.studentDetail:id,account_id,admission_no,grade,section',
            ])
            ->orderBy('guardians.name');
    }

    public function headings(): array
    {
        return ['Parent', 'Mobile', 'Email', 'QID', 'Status', 'Portal', 'Invited At', 'Last Sign In', 'Students Count', 'Students', 'Admission Nos'];
    }

    /** @param  Guardian  $row */
    public function map($row): array
    {
        $students = $row->students->sortBy('name')->values();

        return [
            $row->name,
            $row->mobile,
            $row->email,
            $row->id_no,
            ucfirst((string) $row->status),
            $this->portalState($row),
            $row->invited_at?->format('d-m-Y h:i A'),
            $row->last_login_at?->format('d-m-Y h:i A'),
            $students->count(),
            $students->map(function ($student): string {
                $class = trim(($student->studentDetail?->grade ?? '').' '.($student->studentDetail?->section ?? ''));

                return $class !== '' ? "{$student->name} ({$class})" : $student->name;
            })->implode(', '),
            $students->map(fn ($student) => $student->studentDetail?->admission_no)->filter()->implode(', '),
        ];
    }

    private function portalState(Guardian $guardian): string
    {
        if (! $guardian->isActive()) {
            return 'Disabled';
        }
        if ($guardian->isPendingInvite()) {
            return $guardian->invited_at ? 'Invited, no password yet' : 'Not invited';
        }

        return 'Password set';
    }
}
