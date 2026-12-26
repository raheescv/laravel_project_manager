<?php

namespace App\Livewire\Student;

use App\Actions\Student\Guardian\SendInviteAction;
use App\Actions\Student\Guardian\SetStatusAction;
use App\Exports\GuardianExport;
use App\Models\Guardian;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Every parent portal login across all students, with the children each one can
 * see. A guardian's own tenant scoping comes from BelongsToTenant on the model.
 */
class GuardianTable extends Component
{
    use WithPagination;

    public $search = '';

    public $status = 'active';

    public $limit = 20;

    public $sortField = 'guardians.name';

    public $sortDirection = 'asc';

    protected $paginationTheme = 'bootstrap';

    /** A set-password link generated for a parent, shown once so staff can copy it. */
    public $invite_link;

    public $invite_guardian_id;

    /** Sortable columns, so a crafted sortBy() cannot inject SQL. */
    private const SORTABLE = ['guardians.name', 'guardians.mobile', 'guardians.status'];

    public function invite($guardianId)
    {
        abort_unless(auth()->user()?->can('student guardian.invite'), 403);

        $response = (new SendInviteAction())->execute((int) $guardianId, Auth::id());
        if (! $response['success']) {
            $this->dispatch('error', ['message' => $response['message']]);

            return;
        }

        $this->invite_guardian_id = (int) $guardianId;
        $this->invite_link = $response['data']['link'];
        $this->dispatch($response['data']['delivered'] ? 'success' : 'warning', ['message' => $response['message']]);
    }

    public function disable($guardianId)
    {
        $this->setStatus((int) $guardianId, Guardian::DISABLED);
    }

    public function enable($guardianId)
    {
        $this->setStatus((int) $guardianId, Guardian::ACTIVE);
    }

    private function setStatus(int $guardianId, string $status): void
    {
        abort_unless(auth()->user()?->can('student guardian.disable'), 403);

        $response = (new SetStatusAction())->execute($guardianId, $status, Auth::id());
        if (! $response['success']) {
            $this->dispatch('error', ['message' => $response['message']]);

            return;
        }

        if ($this->invite_guardian_id === $guardianId) {
            $this->reset('invite_link', 'invite_guardian_id');
        }
        $this->dispatch('success', ['message' => $response['message']]);
    }

    public function sortBy($field)
    {
        if (! in_array($field, self::SORTABLE, true)) {
            return;
        }
        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }
    }

    public function updated($key)
    {
        if ($key !== 'sortField' && $key !== 'sortDirection') {
            $this->resetPage();
        }
    }

    public function clearFilters()
    {
        $this->reset('search');
        $this->status = '';
        $this->resetPage();
    }

    public function export()
    {
        abort_unless(auth()->user()?->can('student guardian.export'), 403);

        return Excel::download(new GuardianExport($this->filters()), 'parents_'.now()->timestamp.'.xlsx');
    }

    /** @return array{search: string, status: string} */
    public function filters(): array
    {
        return [
            'search' => (string) $this->search,
            'status' => (string) $this->status,
        ];
    }

    /**
     * The screen's filters as a query, shared with GuardianExport so the file
     * always matches what was on screen.
     *
     * @param  array{search?: string, status?: string}  $filters
     * @return Builder<Guardian>
     */
    public static function filteredQuery(array $filters): Builder
    {
        return Guardian::query()
            ->where('guardians.status', '!=', Guardian::PENDING)
            ->when(trim($filters['search'] ?? ''), function ($query, $value) {
                return $query->where(function ($q) use ($value): void {
                    $q->where('guardians.name', 'like', "%{$value}%")
                        ->orWhere('guardians.mobile', 'like', "%{$value}%")
                        ->orWhere('guardians.email', 'like', "%{$value}%")
                        ->orWhereHas('students', fn ($s) => $s->where('accounts.name', 'like', "%{$value}%"));
                });
            })
            ->when($filters['status'] ?? '', fn ($q, $value) => $q->where('guardians.status', $value));
    }

    public function render()
    {
        $data = self::filteredQuery($this->filters())
            ->with('students:accounts.id,accounts.name')
            ->orderBy(in_array($this->sortField, self::SORTABLE, true) ? $this->sortField : 'guardians.name', $this->sortDirection === 'desc' ? 'desc' : 'asc')
            ->paginate($this->limit);

        $hiddenCount = $data->total() === 0 ? Guardian::query()->count() : 0;

        $parents = Guardian::query()->where('guardians.status', '!=', Guardian::PENDING);

        return view('livewire.student.guardian-table', [
            'data' => $data,
            'hiddenCount' => $hiddenCount,
            'stats' => [
                'total' => (clone $parents)->count(),
                'active' => (clone $parents)->where('guardians.status', Guardian::ACTIVE)->count(),
                'waiting' => (clone $parents)->where('guardians.status', Guardian::ACTIVE)->whereNull('guardians.password')->count(),
                'disabled' => (clone $parents)->where('guardians.status', '!=', Guardian::ACTIVE)->count(),
            ],
        ]);
    }
}
