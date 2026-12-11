<?php

namespace App\Livewire\Report\Student;

use App\Actions\Student\PreOrder\ClientReportAction;
use App\Models\Branch;
use App\Models\StudentDetail;
use App\Support\Student\StudentSettings;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Students → Pre-orders: every item served on a paid canteen pre-order over a
 * period, filtered by branch, grade and class, with the client pre-order summary
 * downloaded as Excel or PDF (print::student::pre-order-report, same filters)
 * and the kitchen list for a single day (print::student::pre-orders).
 *
 * Rows come from ClientReportAction. Pre-orders are dated the day the meal is
 * served, so the period chips run forward too (Tomorrow, This week).
 */
class PreOrderReport extends Component
{
    use WithPagination;

    /** @var array<string, string> */
    public const RANGES = ['today' => 'Today', 'tomorrow' => 'Tomorrow', 'this_week' => 'This week', 'this_month' => 'This month', 'last_month' => 'Last month'];

    #[Url(as: 'from')]
    public $from_date;

    #[Url(as: 'to')]
    public $to_date;

    #[Url(except: '')]
    public $branch_id = '';

    #[Url(except: '')]
    public $grade = '';

    #[Url(except: '')]
    public $section = '';

    #[Url(except: '')]
    public $search = '';

    public $perPage = 50;

    public $sortField = '';

    public $sortDirection = 'asc';

    protected $paginationTheme = 'bootstrap';

    public function mount(): void
    {
        if (! $this->validDate($this->from_date) || ! $this->validDate($this->to_date)) {
            $day = StudentSettings::current()->preOrderPrintDay()->toDateString();
            [$this->from_date, $this->to_date] = [$day, $day];
        }
    }

    public function updated(string $key): void
    {
        if ($key !== 'perPage') {
            $this->resetPage();
        }
    }

    public function setRange(string $key): void
    {
        if (! array_key_exists($key, self::RANGES)) {
            return;
        }

        [$this->from_date, $this->to_date] = $this->rangeDates($key);
        $this->resetPage();
    }

    public function sortBy(string $field): void
    {
        if (! array_key_exists($field, ClientReportAction::SORTABLE)) {
            return;
        }
        $this->sortDirection = $this->sortField === $field && $this->sortDirection === 'asc' ? 'desc' : 'asc';
        $this->sortField = $field;
    }

    public function resetFilters(): void
    {
        $this->reset(['branch_id', 'grade', 'section', 'search', 'sortField', 'sortDirection']);
        $this->setRange('today');
    }

    /**
     * @return array{from: string, to: string, branch_id: ?int, grade: string, section: string, search: string, sort_field: string, sort_direction: string}
     */
    public function filters(): array
    {
        [$from, $to] = $this->period();

        return [
            'from' => $from,
            'to' => $to,
            'branch_id' => (int) $this->branch_id ?: null,
            'grade' => (string) $this->grade,
            'section' => (string) $this->section,
            'search' => trim((string) $this->search),
            'sort_field' => (string) $this->sortField,
            'sort_direction' => $this->sortDirection === 'desc' ? 'desc' : 'asc',
        ];
    }

    public function render()
    {
        $filters = $this->filters();
        $downloadQuery = array_filter([
            'from' => $filters['from'],
            'to' => $filters['to'],
            'branch' => $filters['branch_id'],
            'grade' => $filters['grade'],
            'section' => $filters['section'],
            'search' => $filters['search'],
            'sort' => $filters['sort_field'],
            'direction' => $filters['sort_field'] ? $filters['sort_direction'] : null,
        ], fn ($value) => $value !== null && $value !== '');

        return view('livewire.report.student.pre-order-report', [
            'rows' => ClientReportAction::query($filters)->paginate($this->perPage),
            'totals' => ClientReportAction::totals($filters),
            'days' => Carbon::parse($filters['from'])->diffInDays(Carbon::parse($filters['to'])) + 1,
            'ranges' => self::RANGES,
            'activeRange' => $this->currentRange(),
            'branches' => Branch::query()->orderBy('name')->get(['id', 'name']),
            'grades' => StudentDetail::query()->whereNotNull('grade')->where('grade', '!=', '')->distinct()->orderBy('grade')->pluck('grade'),
            'sections' => StudentDetail::query()->whereNotNull('section')->where('section', '!=', '')
                ->when($this->grade !== '', fn ($query) => $query->where('grade', $this->grade))
                ->distinct()->orderBy('section')->pluck('section'),
            'excelUrl' => route('print::student::pre-order-report', [...$downloadQuery, 'format' => 'excel']),
            'pdfUrl' => route('print::student::pre-order-report', [...$downloadQuery, 'format' => 'pdf']),
            'kitchenUrl' => $filters['from'] === $filters['to']
                ? route('print::student::pre-orders', array_filter(['date' => $filters['from'], 'branch' => $filters['branch_id']]))
                : null,
        ]);
    }

    /** Which period chip the chosen dates match, if any. */
    private function currentRange(): ?string
    {
        foreach (array_keys(self::RANGES) as $key) {
            if ($this->period() === $this->rangeDates($key)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * The chosen period, with a hand-edited or reversed one put right.
     *
     * @return array{0: string, 1: string}
     */
    private function period(): array
    {
        $from = $this->validDate($this->from_date) ? $this->from_date : now()->toDateString();
        $to = $this->validDate($this->to_date) ? $this->to_date : $from;

        return $to < $from ? [$to, $from] : [$from, $to];
    }

    /** @return array{0: string, 1: string} */
    private function rangeDates(string $key): array
    {
        [$from, $to] = match ($key) {
            'tomorrow' => [now()->addDay(), now()->addDay()],
            'this_week' => [now()->startOfWeek(Carbon::SUNDAY), now()->endOfWeek(Carbon::SATURDAY)],
            'this_month' => [now()->startOfMonth(), now()->endOfMonth()],
            'last_month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
            default => [now(), now()],
        };

        return [$from->toDateString(), $to->toDateString()];
    }

    private function validDate(mixed $value): bool
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false;
    }
}
