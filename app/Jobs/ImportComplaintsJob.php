<?php

namespace App\Jobs;

use App\Events\FileImportProgress;
use App\Imports\ComplaintImport;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\ImportErrorsNotification;
use App\Services\TenantService;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ImportComplaintsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** A retry could re-run a partially imported file. */
    public $tries = 1;

    /** Kept below the queue's retry_after (90s) so a running import is never handed to a second worker. */
    public $timeout = 80;

    /**
     * @param  array<string, string>  $mappings
     */
    public function __construct(
        protected int $userId,
        protected string $filePath,
        protected ?int $tenantId = null,
        protected ?int $branchId = null,
        protected array $mappings = [],
        protected string $duplicateStrategy = 'skip'
    ) {}

    public function handle(): void
    {
        $tenantService = app(TenantService::class);
        if ($this->tenantId) {
            $tenant = Tenant::find($this->tenantId);
            if ($tenant) {
                $tenantService->setCurrentTenant($tenant);
            }
        }

        try {
            $this->runImport();
        } finally {
            $tenantService->clearCurrentTenant();
        }
    }

    private function runImport(): void
    {
        $file = $this->resolveFilePath();

        if (! $file || ! file_exists($file)) {
            throw new Exception("File [{$this->filePath}] does not exist and can therefore not be imported.");
        }

        $collection = Excel::toCollection(new \stdClass(), $file)->first();
        $totalRows = max($collection->filter(fn ($row) => $row->filter()->isNotEmpty())->count() - 1, 1);

        Excel::import(new ComplaintImport(
            $this->userId,
            $totalRows,
            $this->tenantId,
            $this->branchId,
            $this->mappings,
            $this->duplicateStrategy
        ), $file);

        event(new FileImportProgress($this->userId, 'Complaint', 100));

        // @phpstan-ignore if.alwaysTrue (PHPStan remembers the earlier file_exists() check; the import may have removed the file since)
        if (file_exists($file)) {
            unlink($file);
        }
    }

    private function resolveFilePath(): ?string
    {
        if (Storage::disk('public')->exists($this->filePath)) {
            return Storage::disk('public')->path($this->filePath);
        }

        if (Storage::exists($this->filePath)) {
            return Storage::path($this->filePath);
        }

        return null;
    }

    public function failed(\Throwable $exception): void
    {
        $user = User::find($this->userId);
        if (! $user) {
            return;
        }

        $errors = [
            [
                'message' => $exception->getMessage(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ],
        ];

        Notification::send($user, new ImportErrorsNotification('Complaint', '', $errors));

        event(new FileImportProgress($this->userId, 'Complaint', -1, $exception->getMessage()));
    }
}
