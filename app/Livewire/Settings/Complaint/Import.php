<?php

namespace App\Livewire\Settings\Complaint;

use App\Exports\Templates\ComplaintImportTemplate;
use App\Imports\ComplaintImport;
use App\Imports\LimitedRowImport;
use App\Jobs\ImportComplaintsJob;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Facades\Excel;
use Maatwebsite\Excel\HeadingRowImport;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class Import extends Component
{
    use WithFileUploads;

    public $file;

    public $step = 1;

    public $headers = [];

    public $mappings = [];

    public $previewData = [];

    public $filePath;

    public $jobDispatchedAt;

    public $importStatus = 'idle';

    public $importError = '';

    public $duplicateStrategy = 'skip';

    public $availableFields = ComplaintImport::FIELDS;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('complaint.import'), 403);
    }

    public function updatedFile(): void
    {
        $this->validate([
            'file' => 'required|file|mimes:csv,xlsx,xls|max:10240',
        ]);

        $this->filePath = $this->file->store('temp-imports', 'public');

        $headings = (new HeadingRowImport())->toArray(Storage::disk('public')->path($this->filePath));
        $rawHeaders = $headings[0][0] ?? [];
        $this->headers = array_values(array_filter($rawHeaders, fn ($header) => $header !== null && $header !== ''));
        $this->mappings = ComplaintImport::guessMappings($this->headers);

        $this->step = 2;
        $this->loadPreview($rawHeaders);
    }

    /**
     * Read the first rows of the file, keyed by the heading-row keys the import uses.
     *
     * @param  array<int, string|null>  $rawHeaders
     */
    private function loadPreview(array $rawHeaders): void
    {
        try {
            $rows = (new LimitedRowImport(10))->toArray(Storage::disk('public')->path($this->filePath));
        } catch (\Throwable) {
            $rows = [];
        }

        $this->previewData = array_map(function (array $row) use ($rawHeaders): array {
            $keyed = [];
            foreach ($rawHeaders as $index => $header) {
                if ($header !== null && $header !== '') {
                    $keyed[$header] = $row[$index] ?? null;
                }
            }

            return $keyed;
        }, $rows);
    }

    public function goToStep(int $step): void
    {
        if ($step === 3) {
            $this->validateMappings();
        }
        $this->step = $step;
    }

    public function sample(): BinaryFileResponse
    {
        return Excel::download(new ComplaintImportTemplate(), 'complaint_import_sample.xlsx');
    }

    private function validateMappings(): void
    {
        $this->validate([
            'mappings.name' => 'required',
            'mappings.category' => 'required',
        ], [
            'mappings.name.required' => 'The Complaint Name field must be mapped.',
            'mappings.category.required' => 'The Category field must be mapped.',
        ]);
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->can('complaint.import'), 403);
        $this->validateMappings();

        ImportComplaintsJob::dispatch(
            Auth::id(),
            $this->filePath,
            session('tenant_id'),
            session('branch_id'),
            array_filter($this->mappings),
            $this->duplicateStrategy === 'update' ? 'update' : 'skip'
        );

        $this->jobDispatchedAt = now()->toDateTimeString();
        $this->importStatus = 'processing';
        $this->dispatch('success', ['message' => 'Complaint import started in background']);
        $this->step = 4;
    }

    /**
     * Poll for job status — fallback when Pusher is unavailable.
     */
    public function checkJobStatus(): void
    {
        if ($this->importStatus !== 'processing' || ! $this->jobDispatchedAt) {
            return;
        }

        $failedJob = DB::table('failed_jobs')
            ->where('payload', 'like', '%ImportComplaintsJob%')
            ->where('failed_at', '>=', $this->jobDispatchedAt)
            ->latest('failed_at')
            ->first();

        if ($failedJob) {
            $this->importStatus = 'failed';
            $errorMessage = 'Import failed.';
            if (preg_match('/^[^:]+:\s*(.+?)(?:\s+in\s+\/|$)/m', $failedJob->exception ?? '', $matches)) {
                $errorMessage = $matches[1];
            }
            $this->importError = $errorMessage;

            return;
        }

        $pendingJob = DB::table('jobs')
            ->where('payload', 'like', '%ImportComplaintsJob%')
            ->exists();

        if (! $pendingJob) {
            $this->importStatus = 'completed';
        }
    }

    public function render()
    {
        return view('livewire.settings.complaint.import');
    }
}
