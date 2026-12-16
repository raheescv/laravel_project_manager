<?php

namespace App\Livewire\Report;

use App\Models\ApiLog;
use App\Models\Branch;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Every "Moq DayClose Sync" attempt (one api_logs row each), read out of the
 * logged payload: business date, outlet, revenue, MOQ's answer, who and when.
 *
 * Dates filter on the business date sent to MOQ, not on the log time: days are
 * usually synced after midnight, which would push them into the next day.
 */
class MoqDayCloseSyncReport extends Component
{
    use WithPagination;

    public const SERVICE_NAME = 'Moq DayClose Sync';

    public const STATUSES = ['success' => 'Posted', 'failed' => 'Failed', 'pending' => 'Pending'];

    public const PER_PAGE_OPTIONS = [10, 20, 50, 100, 200, 500];

    protected const SORTABLE = ['id', 'business_date', 'outlet', 'revenue', 'status', 'user_name', 'created_at'];

    public $from_date;

    public $to_date;

    public $branch_id = '';

    public $status = '';

    public $limit = 50;

    public $sortField = 'business_date';

    public $sortDirection = 'desc';

    protected $paginationTheme = 'bootstrap';

    public function mount(): void
    {
        $this->from_date = now()->startOfMonth()->toDateString();
        $this->to_date = now()->toDateString();
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function sortBy(string $field): void
    {
        if (! in_array($field, self::SORTABLE, true)) {
            return;
        }

        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'desc';
        }
    }

    public function render(): View
    {
        $outletBranches = $this->outletBranches();

        $sortField = in_array($this->sortField, self::SORTABLE, true) ? $this->sortField : 'business_date';
        $sortDirection = $this->sortDirection === 'asc' ? 'asc' : 'desc';
        $limit = in_array((int) $this->limit, self::PER_PAGE_OPTIONS, true) ? (int) $this->limit : 50;

        $data = $this->query($outletBranches)
            ->select(['id', 'status', 'description', 'user_name', 'created_at'])
            ->selectRaw($this->json('request', 'Date').' as business_date')
            ->selectRaw($this->json('request', 'Outlet').' as outlet')
            ->selectRaw($this->json('request', 'Revenue').' + 0 as revenue')
            ->selectRaw($this->json('response', 'status').' as moq_status')
            ->when($this->status, fn (Builder $query, string $value) => $query->where('status', $value))
            ->orderBy($sortField, $sortDirection)
            ->orderByDesc('id')
            ->paginate($limit);

        // Ignores the status filter on purpose: it reports the posted/failed split of the range.
        $summary = $this->query($outletBranches)
            ->select('status')
            ->selectRaw('COUNT(*) as syncs')
            ->selectRaw('SUM('.$this->json('request', 'Revenue').') as revenue')
            ->groupBy('status')
            ->toBase()
            ->get()
            ->keyBy('status');

        return view('livewire.report.moq-day-close-sync-report', [
            'data' => $data,
            'summary' => $summary,
            'outletBranches' => $outletBranches,
            'branches' => collect($outletBranches)->filter()->unique('id')->sortBy('name'),
            'statuses' => self::STATUSES,
            'perPageOptions' => self::PER_PAGE_OPTIONS,
        ]);
    }

    /**
     * @param  array<array-key, Branch|null>  $outletBranches
     * @return Builder<ApiLog>
     */
    private function query(array $outletBranches): Builder
    {
        $outlets = $this->branch_id
            ? array_filter($outletBranches, fn (?Branch $branch) => $branch?->id === (int) $this->branch_id)
            : $outletBranches;
        $narrowed = $this->branch_id || $this->assignedBranchIds();

        return ApiLog::query()
            ->where('service_name', self::SERVICE_NAME)
            ->when($narrowed, fn (Builder $query) => $query->whereIn(DB::raw($this->json('request', 'Outlet')), array_keys($outlets)))
            ->when($this->from_date, fn (Builder $query, string $value) => $query->whereRaw($this->json('request', 'Date').' >= ?', [$value]))
            ->when($this->to_date, fn (Builder $query, string $value) => $query->whereRaw($this->json('request', 'Date').' <= ?', [$value]));
    }

    /**
     * Logged outlet => its branch (null when no branch matches any more),
     * limited to the user's assigned branches.
     *
     * The log has no branch_id. The outlet is "{app name} {branch name}" and the
     * app name has changed over time, so the branch is matched on the ending,
     * longest name first ("West Main" before "Main").
     *
     * @return array<array-key, Branch|null>
     */
    private function outletBranches(): array
    {
        $branches = Branch::query()->get(['id', 'name'])->sortByDesc(fn (Branch $branch) => mb_strlen($branch->name));
        $assigned = $this->assignedBranchIds();

        $outlets = ApiLog::query()
            ->where('service_name', self::SERVICE_NAME)
            ->selectRaw('DISTINCT '.$this->json('request', 'Outlet').' as outlet')
            ->toBase()
            ->pluck('outlet')
            ->filter();

        $outletBranches = [];
        foreach ($outlets as $outlet) {
            $branch = $branches->first(fn (Branch $branch) => str_ends_with(' '.$outlet, ' '.$branch->name));
            if (! $assigned || in_array($branch?->id, $assigned)) {
                $outletBranches[$outlet] = $branch;
            }
        }

        return $outletBranches;
    }

    /** @return list<int> empty when the user is not limited to certain branches */
    private function assignedBranchIds(): array
    {
        return Auth::user()->branches->pluck('branch_id')->all();
    }

    /**
     * SQL reading one key of a logged payload. MoqSolutionsHelper json_encodes
     * before the model's array cast encodes again, so the column holds a JSON
     * string that has to be unquoted first.
     */
    private function json(string $column, string $key): string
    {
        return "JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID({$column}), JSON_UNQUOTE({$column}), NULL), '$.{$key}'))";
    }
}
