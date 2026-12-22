<?php

namespace App\Imports;

use App\Events\FileImportCompleted;
use App\Events\FileImportProgress;
use App\Models\Complaint;
use App\Models\ComplaintCategory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class ComplaintImport implements ToCollection, WithBatchInserts, WithChunkReading, WithHeadingRow
{
    /**
     * Importable fields and their labels; (*) marks the required ones.
     *
     * @var array<string, string>
     */
    public const FIELDS = [
        'category' => 'Category (*)',
        'name' => 'Complaint Name (*)',
        'arabic_name' => 'Arabic Name',
        'description' => 'Description',
        'is_active' => 'Active (yes/no)',
    ];

    private int $processedRows = 0;

    private int $createdCount = 0;

    private int $updatedCount = 0;

    private int $skippedCount = 0;

    /** @var array<int, array<string, mixed>> */
    private array $errors = [];

    /** @var array<string, ComplaintCategory>|null keyed by lower-cased name */
    private ?array $categoriesByName = null;

    /** @var array<string, Complaint>|null keyed by "categoryId|lower-cased name" */
    private ?array $complaintsByKey = null;

    /**
     * @param  array<string, string>  $mappings  field => heading-row key of the sheet
     */
    public function __construct(
        private int $userId,
        private int $totalRows,
        private ?int $tenantId = null,
        private ?int $branchId = null,
        private array $mappings = [],
        private string $duplicateStrategy = 'skip'
    ) {}

    /**
     * Header spellings auto-matched onto each field.
     *
     * @return array<string, array<int, string>>
     */
    public static function headerAliases(): array
    {
        return [
            'category' => ['category', 'complaint category', 'category name', 'complaint_category', 'type', 'complaint type', 'group'],
            'name' => ['name', 'complaint', 'complaint name', 'complaint_name', 'title', 'issue'],
            'arabic_name' => ['arabic_name', 'arabic name', 'arabic', 'name arabic', 'name_ar', 'ar name'],
            'description' => ['description', 'details', 'detail', 'remarks', 'notes', 'note'],
            'is_active' => ['is_active', 'is active', 'active', 'status', 'enabled'],
        ];
    }

    /**
     * Guess field => header mappings from the sheet's heading row.
     *
     * @param  array<int, string|null>  $headers
     * @return array<string, string>
     */
    public static function guessMappings(array $headers): array
    {
        $normalize = fn (string $value): string => strtolower(str_replace(['_', ' ', '-'], '', $value));
        $mappings = [];

        foreach (self::headerAliases() as $field => $aliases) {
            $allowed = array_map($normalize, $aliases);
            foreach ($headers as $header) {
                if ($header !== null && in_array($normalize((string) $header), $allowed, true)) {
                    $mappings[$field] = (string) $header;
                    break;
                }
            }
        }

        return $mappings;
    }

    public function collection(Collection $rows): void
    {
        $this->preloadLookups();

        $nameHeader = $this->mappings['name'] ?? 'name';

        $filteredRows = $rows->filter(fn ($row) => $row->filter()->isNotEmpty() && trim((string) ($row[$nameHeader] ?? '')) !== '');

        foreach ($filteredRows as $row) {
            try {
                $this->processRow($row);
            } catch (\Throwable $th) {
                $this->handleError($row, $th);
            }
        }

        $this->processedRows += $filteredRows->count();
        $this->updateProgress();
    }

    /**
     * @return array{created: int, updated: int, skipped: int, failed: int}
     */
    public function summary(): array
    {
        return [
            'created' => $this->createdCount,
            'updated' => $this->updatedCount,
            'skipped' => $this->skippedCount,
            'failed' => count($this->errors),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    private function processRow(Collection $row): void
    {
        $name = trim((string) $this->getMappedValue($row, 'name'));
        $categoryName = $this->trimOrNull($this->getMappedValue($row, 'category'));

        if ($categoryName === null) {
            throw new \InvalidArgumentException("Category is required for complaint \"{$name}\".");
        }
        if (mb_strlen($name) > 255) {
            throw new \InvalidArgumentException("Complaint name \"{$name}\" is longer than 255 characters.");
        }

        $category = $this->resolveCategory($categoryName);

        $data = [
            'tenant_id' => $this->tenantId,
            'complaint_category_id' => $category->id,
            'name' => $name,
        ];

        foreach (['arabic_name', 'description'] as $field) {
            if ($this->isMapped($field)) {
                $data[$field] = $this->trimOrNull($this->getMappedValue($row, $field));
            }
        }
        if ($this->isMapped('is_active')) {
            $data['is_active'] = $this->toBool($this->getMappedValue($row, 'is_active'));
        }

        $key = $this->complaintKey($category->id, $name);
        $existing = $this->complaintsByKey[$key] ?? null;

        if ($existing && ! $existing->trashed()) {
            if ($this->duplicateStrategy !== 'update') {
                $this->skippedCount++;

                return;
            }
            $existing->update($data + ['updated_by' => $this->userId]);
            $this->updatedCount++;

            return;
        }

        if ($existing) {
            $existing->restore();
            $existing->update($data + ['updated_by' => $this->userId]);
            $this->updatedCount++;

            return;
        }

        $this->complaintsByKey[$key] = Complaint::create($data + [
            'branch_id' => $this->branchId ?? 0,
            'created_by' => $this->userId,
        ]);
        $this->createdCount++;
    }

    /**
     * Load every complaint and category of the tenant once, so rows resolve from memory.
     */
    private function preloadLookups(): void
    {
        if ($this->categoriesByName !== null) {
            return;
        }

        $this->categoriesByName = [];
        ComplaintCategory::withTrashed()
            ->where('tenant_id', $this->tenantId)
            ->orderByRaw('deleted_at IS NULL DESC')
            ->get()
            ->each(function (ComplaintCategory $category): void {
                $this->categoriesByName[mb_strtolower(trim($category->name))] ??= $category;
            });

        $this->complaintsByKey = [];
        Complaint::withTrashed()
            ->where('tenant_id', $this->tenantId)
            ->orderByRaw('deleted_at IS NULL DESC')
            ->get()
            ->each(function (Complaint $complaint): void {
                $this->complaintsByKey[$this->complaintKey($complaint->complaint_category_id, $complaint->name)] ??= $complaint;
            });
    }

    /** Find a category by name (reviving a deleted one), creating it when new. */
    private function resolveCategory(string $name): ComplaintCategory
    {
        $key = mb_strtolower($name);
        $category = $this->categoriesByName[$key] ?? null;

        if ($category) {
            if ($category->trashed()) {
                $category->restore();
            }

            return $category;
        }

        return $this->categoriesByName[$key] = ComplaintCategory::create([
            'tenant_id' => $this->tenantId,
            'branch_id' => $this->branchId ?? 0,
            'name' => $name,
            'created_by' => $this->userId,
        ]);
    }

    private function complaintKey(int $categoryId, string $name): string
    {
        return $categoryId.'|'.mb_strtolower(trim($name));
    }

    private function getMappedValue(Collection $row, string $field): mixed
    {
        return $row[$this->mappings[$field] ?? $field] ?? null;
    }

    private function isMapped(string $field): bool
    {
        return ! empty($this->mappings[$field] ?? '');
    }

    private function trimOrNull(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    /** Blank means active — most sheets only flag the exceptions. */
    private function toBool(mixed $value): bool
    {
        if ($value === null || trim((string) $value) === '') {
            return true;
        }

        return ! in_array(strtolower(trim((string) $value)), ['0', 'no', 'n', 'false', 'inactive', 'disabled'], true);
    }

    private function handleError(Collection $row, \Throwable $th): void
    {
        $errorData = $row->toArray();
        $errorData['message'] = $th->getMessage();

        $this->errors[] = $errorData;

        Log::error('Complaint import error', $errorData);
    }

    private function updateProgress(): void
    {
        $progress = min(($this->processedRows / max($this->totalRows, 1)) * 100, 100);
        event(new FileImportProgress($this->userId, 'Complaint', $progress));
    }

    public function batchSize(): int
    {
        return 500;
    }

    public function chunkSize(): int
    {
        return 500;
    }

    public function __destruct()
    {
        if (! empty($this->errors)) {
            event(new FileImportCompleted($this->userId, 'Complaint', $this->errors));
        }
    }
}
