<?php

namespace App\Imports;

use App\Actions\Product\ProductPrice\CreateAction;
use App\Actions\Product\ProductPrice\UpdateAction;
use App\Actions\Product\UpdateAction as ProductUpdateAction;
use App\Events\FileImportCompleted;
use App\Events\FileImportProgress;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Support\VariantSetup;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class ServiceImport implements ToCollection, WithBatchInserts, WithChunkReading, WithHeadingRow
{
    private $processedRows = 0;

    private $errors = [];

    /** @var array<int, Product> family heads loaded in full, for the rows that become their variants */
    private array $heads = [];

    public function __construct(private $userId, private $totalRows, private $branchId = null, private array $mappings = [], private string $duplicateStrategy = 'skip') {}

    public function collection(Collection $rows)
    {
        foreach ($rows as $value) {
            try {
                // Use mappings if provided, otherwise use direct column access
                $productRow = [];
                if (! empty($this->mappings)) {
                    foreach ($this->mappings as $internalField => $excelHeader) {
                        if ($excelHeader && isset($value[$excelHeader])) {
                            $productRow[$internalField] = $value[$excelHeader];
                        }
                    }
                } else {
                    $productRow = $value->toArray();
                }

                $name = $productRow['name'] ?? $value['name'] ?? null;
                if (! $name) {
                    continue;
                }
                if (array_key_exists('design', $productRow)) {
                    $productRow['variant_value'] = trim((string) $productRow['design']) ?: null;
                    unset($productRow['design']);
                }
                if (array_key_exists('size', $productRow)) {
                    $productRow['size'] = trim((string) $productRow['size']) ?: null;
                }

                $data = Product::constructData($productRow, $this->userId);
                $data['name'] = trim($data['name']);
                $data['mrp'] = $productRow['price'] ?? $value['price'] ?? $productRow['mrp'] ?? 0;
                $data['code'] = $data['code'] ?? rand(999, 9999);
                $data['status'] = $data['status'] ?? 'active';
                $data['type'] = 'service';
                $data['cost'] = $productRow['price'] ?? $value['price'] ?? $productRow['cost'] ?? 0;
                $home_service = $productRow['home_service'] ?? $value['home_service'] ?? 0;

                $productName = $data['name'];

                // Filter by type when checking for existing services: a product may
                // legitimately share a name with a service. A variant family shares
                // one name, so the row's design + size picks the member.
                $candidates = Product::where('type', 'service')->where('name', $productName)->orderByRaw('parent_id IS NOT NULL')->orderBy('id')->get();
                $exists = $this->findExisting($candidates, $data);
                if ($exists && $this->hasVariantFields($data) && ! $this->hasVariantFields($exists->toArray())) {
                    $this->nameLayersFromSetup($exists)->update([
                        'variant_value' => $data['variant_value'] ?? null,
                        'size' => $data['size'] ?? null,
                        'updated_by' => $this->userId,
                    ]);
                }

                $model = $exists;
                if ($exists) {
                    if ($this->duplicateStrategy === 'update') {
                        $response = (new ProductUpdateAction())->execute($data, $exists->id, $this->userId);
                        if (! $response['success']) {
                            throw new \Exception($response['message'], 1);
                        }
                        $model = $exists->refresh();
                    }
                } elseif ($head = $this->familyHeadFor($candidates, $data)) {
                    $model = Product::create(array_merge($data, $head->only(Product::VARIANT_SHARED_FIELDS), ['parent_id' => $head->id]));
                    Inventory::selfCreateByProduct($model, $this->userId, $quantity = 0, $this->branchId);
                } else {
                    // Only a deleted head or plain service comes back: a restored variant would point at a deleted head.
                    $trashedExists = Product::onlyTrashed()->where('type', 'service')->whereNull('parent_id')->firstWhere('name', $data['name']);
                    if ($trashedExists) {
                        $trashedExists->restore();
                        $trashedExists->update($data);
                        $model = $trashedExists;
                    } else {
                        $model = Product::create($data);
                    }
                    Inventory::selfCreateByProduct($model, $this->userId, $quantity = 0, $this->branchId);
                }
                if ($home_service) {
                    $priceCheck = ProductPrice::where('product_id', $model->id)->where('price_type', 'home_service')->first();
                    $priceData = [
                        'product_id' => $model->id,
                        'price_type' => 'home_service',
                        'amount' => $home_service,
                    ];
                    if ($priceCheck) {
                        $response = (new UpdateAction())->execute($priceData, $priceCheck->id);
                    } else {
                        $response = (new CreateAction())->execute($priceData);
                    }
                    if (! $response['success']) {
                        throw new \Exception($response['message'], 1);
                    }
                }
            } catch (\Throwable $th) {
                $this->handleError($value, $th);
            }
        }
        $this->processedRows += count($rows);
        $progress = ($this->processedRows / $this->totalRows) * 100;
        event(new FileImportProgress($this->userId, 'Service', $progress));
    }

    /**
     * The service a row points at: with no design / size, the family's head; else the
     * member with the same design + size, or a plain service (no design, no size) that
     * takes the row's. Null means the row is new.
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, Product>  $candidates  head first
     * @param  array<string, mixed>  $data
     */
    private function findExisting($candidates, array $data): ?Product
    {
        if ($candidates->isEmpty()) {
            return null;
        }
        if (! $this->hasVariantFields($data)) {
            return $candidates->first();
        }
        $match = $candidates->first(fn (Product $candidate) => $this->variantKey($candidate->toArray()) === $this->variantKey($data));
        if ($match) {
            return $match;
        }
        $only = $candidates->count() === 1 ? $candidates->first() : null;

        return $only && ! $this->hasVariantFields($only->toArray()) ? $only : null;
    }

    /**
     * The family a new row with a design or size joins: the head of the services that already carry its name.
     *
     * @param  \Illuminate\Database\Eloquent\Collection<int, Product>  $candidates
     * @param  array<string, mixed>  $data
     */
    private function familyHeadFor($candidates, array $data): ?Product
    {
        if ($candidates->isEmpty() || ! $this->hasVariantFields($data)) {
            return null;
        }
        $headId = (int) ($candidates->first()->parent_id ?: $candidates->first()->id);
        if (! isset($this->heads[$headId])) {
            $head = Product::where('type', 'service')->find($headId);
            if (! $head) {
                return null;
            }
            $this->heads[$headId] = $this->nameLayersFromSetup($head);
        }

        return $this->heads[$headId];
    }

    /** A head starting its family here takes the layer names of its category's variant setup (else the one for all products), unless it has its own. */
    private function nameLayersFromSetup(Product $head): Product
    {
        if ($head->variant_option !== null || $head->variant_size_option !== null || Product::where('parent_id', $head->id)->exists()) {
            return $head;
        }
        $setup = VariantSetup::forProduct($head);
        $names = array_filter([
            'variant_option' => $setup['option'] === Product::DEFAULT_VARIANT_OPTION ? null : $setup['option'],
            'variant_size_option' => $setup['size_option'] === Product::DEFAULT_SIZE_OPTION ? null : $setup['size_option'],
        ]);
        if ($names) {
            $head->update($names + ['updated_by' => $this->userId]);
        }

        return $head;
    }

    /** @param  array<string, mixed>  $data */
    private function hasVariantFields(array $data): bool
    {
        return trim((string) ($data['variant_value'] ?? '')) !== '' || trim((string) ($data['size'] ?? '')) !== '';
    }

    /** @param  array<string, mixed>  $data */
    private function variantKey(array $data): string
    {
        return Product::normaliseVariantValue($data['variant_value'] ?? null).'|'.Product::normaliseVariantValue($data['size'] ?? null);
    }

    private function handleError($value, \Throwable $th): void
    {
        $errorData = $value->toArray();
        $errorData['message'] = $th->getMessage();
        $errorData['file'] = $th->getFile();
        $errorData['line'] = $th->getLine();

        $this->errors[] = $errorData;

        Log::error('Service import error', $errorData);
    }

    public function batchSize(): int
    {
        return 1000;
    }

    public function __destruct()
    {
        if ($this->errors) {
            event(new FileImportCompleted($this->userId, 'Product', $this->errors));
        }
    }

    public function chunkSize(): int
    {
        return 1000;
    }
}
