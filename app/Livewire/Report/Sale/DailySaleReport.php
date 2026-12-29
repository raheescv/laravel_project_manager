<?php

namespace App\Livewire\Report\Sale;

use App\Exports\DailySaleReportExport;
use App\Models\Branch;
use App\Models\Sale;
use App\Models\User;
use App\Support\Sale\DailySaleReport as Report;
use App\Traits\UsesBrowsershot;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * /report/daily_sale — the day's sales per user or branch in three tables:
 * value, item quantity and mode of payment. The figures come from
 * App\Support\Sale\DailySaleReport; the Excel and PDF exports print the same.
 */
class DailySaleReport extends Component
{
    use UsesBrowsershot;

    public const PERMISSION = 'report.daily sale';

    public const PRESETS = [
        'today' => 'Today',
        'yesterday' => 'Yesterday',
        '7d' => '7 days',
        'this_month' => 'This month',
        'last_month' => 'Last month',
    ];

    public $from_date;

    public $to_date;

    public $branch_id = '';

    public $user_id = '';

    public $group_by = 'user';

    public $item_mode = 'product';

    public $custom_items = '';

    public function mount(): void
    {
        $this->custom_items = implode(', ', Report::customItems());
        $this->resetFilters();
    }

    public function resetFilters(): void
    {
        $this->reset('branch_id', 'user_id', 'group_by');
        $this->item_mode = Report::customItems() ? 'custom' : 'product';
        $this->setRange('today');
    }

    public function setRange(string $preset): void
    {
        if (array_key_exists($preset, self::PRESETS)) {
            [$this->from_date, $this->to_date] = $this->rangeDates($preset);
        }
    }

    /** Steps the period back or forward by its own length: one day, or one week for a 7-day range. */
    public function shift(int $direction): void
    {
        $days = ((int) Carbon::parse($this->from_date)->diffInDays($this->to_date) + 1) * ($direction < 0 ? -1 : 1);

        $this->from_date = Carbon::parse($this->from_date)->addDays($days)->toDateString();
        $this->to_date = Carbon::parse($this->to_date)->addDays($days)->toDateString();
    }

    public function updated(string $property): void
    {
        $this->from_date = $this->validDate($this->from_date);
        $this->to_date = $this->validDate($this->to_date);

        if ($this->from_date > $this->to_date) {
            $property === 'to_date' ? $this->from_date = $this->to_date : $this->to_date = $this->from_date;
        }
        if (! array_key_exists($this->group_by, Report::GROUPS)) {
            $this->group_by = 'user';
        }
        if (! array_key_exists($this->item_mode, Report::ITEM_MODES)) {
            $this->item_mode = 'product';
        }
    }

    public function saveCustomItems(): void
    {
        abort_unless(Auth::user()?->can(self::PERMISSION), 403);

        Report::saveCustomItems((string) $this->custom_items);
        $items = Report::customItems();

        $this->custom_items = implode(', ', $items);
        $this->item_mode = $items ? 'custom' : 'product';
        $this->dispatch('success', ['message' => $items ? 'Item columns saved' : 'Item columns cleared']);
    }

    public function exportExcel(): BinaryFileResponse
    {
        abort_unless(Auth::user()?->can(self::PERMISSION), 403);

        return Excel::download(new DailySaleReportExport($this->report(), $this->heading()), $this->fileName('xlsx'));
    }

    public function exportPdf(): StreamedResponse
    {
        abort_unless(Auth::user()?->can(self::PERMISSION), 403);

        $html = view('report.daily-sale-report-pdf', $this->report() + ['heading' => $this->heading()])->render();
        $pdf = $this->makeBrowsershot($html)
            ->format('A4')
            ->landscape()
            ->margins(10, 10, 10, 10)
            ->showBackground()
            ->pdf();

        return response()->streamDownload(function () use ($pdf): void {
            echo $pdf;
        }, $this->fileName('pdf'), ['Content-Type' => 'application/pdf']);
    }

    public function render(): View
    {
        return view('livewire.report.sale.daily-sale-report', $this->report() + [
            'preset' => $this->currentPreset(),
            'branches' => $this->branches(),
            'users' => $this->users(),
        ]);
    }

    /** @return array<string, mixed> */
    private function report(): array
    {
        return (new Report(
            $this->from_date,
            $this->to_date,
            (int) $this->branch_id ?: null,
            (int) $this->user_id ?: null,
            $this->group_by,
            $this->item_mode,
        ))->build();
    }

    /** @return array{company: string, period: string, group: string, filters: string} */
    private function heading(): array
    {
        return [
            'company' => (string) (tenant_cache('company_name') ?: config('app.name')),
            'period' => $this->from_date === $this->to_date
                ? Carbon::parse($this->from_date)->format('d-M-Y')
                : Carbon::parse($this->from_date)->format('d-M-Y').' to '.Carbon::parse($this->to_date)->format('d-M-Y'),
            'group' => Report::GROUPS[$this->group_by] ?? 'User',
            'filters' => collect([
                'Branch' => $this->branch_id ? $this->branches()->get((int) $this->branch_id) : null,
                'User' => $this->user_id ? User::whereKey((int) $this->user_id)->value('name') : null,
            ])->filter()->map(fn ($name, $label) => "{$label}: {$name}")->implode('  ·  '),
        ];
    }

    private function fileName(string $extension): string
    {
        $period = $this->from_date === $this->to_date ? $this->from_date : "{$this->from_date}_to_{$this->to_date}";

        return "Daily_Sale_Report_{$period}.{$extension}";
    }

    /** The branches the user is assigned to; every branch when none is assigned, as the sales list does. */
    private function branches(): Collection
    {
        $assigned = Auth::user()->branches->pluck('branch_id');

        return Branch::query()
            ->when($assigned->isNotEmpty(), fn ($q) => $q->whereIn('id', $assigned))
            ->orderBy('name')
            ->pluck('name', 'id');
    }

    /** Whoever billed in the period, plus the chosen user so the filter never goes blank. */
    private function users(): Collection
    {
        $sellers = Sale::query()
            ->completed()
            ->whereBetween('date', [$this->from_date, $this->to_date])
            ->when($this->branch_id, fn ($q, $value) => $q->where('branch_id', $value))
            ->distinct()
            ->pluck('created_by')
            ->when($this->user_id, fn ($ids) => $ids->push((int) $this->user_id));

        return User::whereIn('id', $sellers)->orderBy('name')->pluck('name', 'id');
    }

    private function currentPreset(): ?string
    {
        foreach (array_keys(self::PRESETS) as $preset) {
            if ([$this->from_date, $this->to_date] === $this->rangeDates($preset)) {
                return $preset;
            }
        }

        return null;
    }

    /** @return array{0: string, 1: string} */
    private function rangeDates(string $preset): array
    {
        $today = Carbon::today();
        [$from, $to] = match ($preset) {
            'yesterday' => [$today->copy()->subDay(), $today->copy()->subDay()],
            '7d' => [$today->copy()->subDays(6), $today],
            'this_month' => [$today->copy()->startOfMonth(), $today],
            'last_month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth()],
            default => [$today, $today],
        };

        return [$from->toDateString(), $to->toDateString()];
    }

    private function validDate(mixed $date): string
    {
        return is_string($date) && Carbon::hasFormat($date, 'Y-m-d') ? $date : Carbon::today()->toDateString();
    }
}
