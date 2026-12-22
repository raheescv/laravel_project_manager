<?php

use App\Events\FileImportCompleted;
use App\Events\FileImportProgress;
use App\Exports\Templates\ComplaintImportTemplate;
use App\Imports\ComplaintImport;
use App\Jobs\ImportComplaintsJob;
use App\Livewire\Settings\Complaint\Import;
use App\Models\Complaint;
use App\Models\ComplaintCategory;
use App\Services\TenantService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\PosWorld;

beforeEach(function (): void {
    Event::fake([FileImportProgress::class, FileImportCompleted::class]);

    $this->world = PosWorld::create();
    app(TenantService::class)->setCurrentTenant($this->world->tenant);

    foreach (['complaint.view', 'complaint.import'] as $permission) {
        $this->world->user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $this->actingAs($this->world->user);

    $this->mappings = ['category' => 'category', 'name' => 'name', 'arabic_name' => 'arabic_name', 'description' => 'description', 'is_active' => 'is_active'];
});

function runComplaintImport(PosWorld $world, array $mappings, array $rows, string $strategy = 'skip'): ComplaintImport
{
    $import = new ComplaintImport($world->user->id, count($rows), $world->tenant->id, $world->branch->id, $mappings, $strategy);
    $import->collection(collect($rows)->map(fn (array $row) => collect($row)));

    return $import;
}

it('creates complaints and their missing categories once', function (): void {
    $import = runComplaintImport($this->world, $this->mappings, [
        ['category' => 'CMP Plumbing', 'name' => 'Water Leakage', 'arabic_name' => 'تسرب المياه', 'description' => 'Pipe leak', 'is_active' => 'yes'],
        ['category' => 'cmp plumbing ', 'name' => 'Blocked Drain', 'arabic_name' => '', 'description' => '', 'is_active' => 'no'],
    ]);

    expect($import->summary())->toBe(['created' => 2, 'updated' => 0, 'skipped' => 0, 'failed' => 0]);

    $category = ComplaintCategory::where('name', 'CMP Plumbing')->sole();
    $complaints = Complaint::where('complaint_category_id', $category->id)->orderBy('name')->get();

    expect($complaints->pluck('name')->all())->toBe(['Blocked Drain', 'Water Leakage'])
        ->and($complaints[0]->is_active)->toBeFalse()
        ->and($complaints[0]->arabic_name)->toBeNull()
        ->and($complaints[1]->arabic_name)->toBe('تسرب المياه')
        ->and($complaints[1]->branch_id)->toBe($this->world->branch->id)
        ->and($complaints[1]->created_by)->toBe($this->world->user->id);
});

it('skips or updates existing complaints matched by name and category', function (string $strategy, string $expectedDescription, array $expectedSummary): void {
    $category = ComplaintCategory::create(['tenant_id' => $this->world->tenant->id, 'branch_id' => $this->world->branch->id, 'name' => 'CMP Electrical']);
    Complaint::create(['tenant_id' => $this->world->tenant->id, 'branch_id' => $this->world->branch->id, 'complaint_category_id' => $category->id, 'name' => 'Power Failure', 'description' => 'Old']);

    $import = runComplaintImport($this->world, $this->mappings, [
        ['category' => 'CMP ELECTRICAL', 'name' => 'power failure', 'arabic_name' => '', 'description' => 'New', 'is_active' => ''],
    ], $strategy);

    expect($import->summary())->toBe($expectedSummary)
        ->and(Complaint::where('complaint_category_id', $category->id)->count())->toBe(1)
        ->and(Complaint::where('complaint_category_id', $category->id)->sole()->description)->toBe($expectedDescription);
})->with([
    'skip' => ['skip', 'Old', ['created' => 0, 'updated' => 0, 'skipped' => 1, 'failed' => 0]],
    'update' => ['update', 'New', ['created' => 0, 'updated' => 1, 'skipped' => 0, 'failed' => 0]],
]);

it('restores a deleted complaint instead of creating a second copy', function (): void {
    $category = ComplaintCategory::create(['tenant_id' => $this->world->tenant->id, 'branch_id' => $this->world->branch->id, 'name' => 'CMP AC']);
    $deleted = Complaint::create(['tenant_id' => $this->world->tenant->id, 'branch_id' => $this->world->branch->id, 'complaint_category_id' => $category->id, 'name' => 'AC Not Cooling']);
    $deleted->delete();

    runComplaintImport($this->world, $this->mappings, [
        ['category' => 'CMP AC', 'name' => 'AC Not Cooling', 'arabic_name' => '', 'description' => '', 'is_active' => ''],
    ]);

    expect(Complaint::withTrashed()->where('complaint_category_id', $category->id)->count())->toBe(1)
        ->and($deleted->fresh()->trashed())->toBeFalse();
});

it('reports a row without a category and keeps importing the rest', function (): void {
    $import = runComplaintImport($this->world, $this->mappings, [
        ['category' => '', 'name' => 'Orphan Complaint', 'arabic_name' => '', 'description' => '', 'is_active' => ''],
        ['category' => 'CMP Doors', 'name' => 'Door Lock Broken', 'arabic_name' => '', 'description' => '', 'is_active' => ''],
    ]);

    expect($import->summary())->toBe(['created' => 1, 'updated' => 0, 'skipped' => 0, 'failed' => 1])
        ->and($import->errors()[0]['message'])->toBe('Category is required for complaint "Orphan Complaint".')
        ->and(Complaint::where('name', 'Orphan Complaint')->exists())->toBeFalse();
});

it('guesses mappings from common header spellings', function (): void {
    expect(ComplaintImport::guessMappings(['complaint_type', 'complaint', 'arabic', 'details', 'status']))
        ->toBe(['category' => 'complaint_type', 'name' => 'complaint', 'arabic_name' => 'arabic', 'description' => 'details', 'is_active' => 'status']);
});

it('walks the advanced import from upload to a queued job', function (): void {
    Storage::fake('public');
    Queue::fake();

    $csv = UploadedFile::fake()->createWithContent('complaints.csv', implode("\n", [
        'Complaint Type,Complaint,Details',
        'Plumbing,Water Leakage,Pipe leak',
    ]));

    Livewire::test(Import::class)
        ->set('file', $csv)
        ->assertHasNoErrors()
        ->assertSet('step', 2)
        ->assertSet('mappings.category', 'complaint_type')
        ->assertSet('mappings.name', 'complaint')
        ->assertSet('mappings.description', 'details')
        ->set('mappings.category', '')
        ->call('goToStep', 3)
        ->assertHasErrors('mappings.category')
        ->set('mappings.category', 'complaint_type')
        ->call('goToStep', 3)
        ->assertSet('step', 3)
        ->assertSee('Water Leakage')
        ->set('duplicateStrategy', 'update')
        ->call('save')
        ->assertSet('step', 4);

    Queue::assertPushed(ImportComplaintsJob::class, function (ImportComplaintsJob $job) {
        [$path, $branchId, $strategy] = (fn () => [$this->filePath, $this->branchId, $this->duplicateStrategy])->call($job);

        return Storage::disk('public')->exists($path) && $strategy === 'update' && $branchId === session('branch_id');
    });
});

it('downloads the sample from the import page', function (): void {
    Excel::fake();

    Livewire::test(Import::class)->call('sample');

    Excel::assertDownloaded('complaint_import_sample.xlsx', fn (ComplaintImportTemplate $export) => $export->headings() === ['category', 'name', 'arabic_name', 'description', 'is_active']);
});

it('opens the import page only for users who may import', function (): void {
    $this->get($this->world->url('/settings/complaint/import'))->assertOk()->assertSee('Complaint Import');

    $this->world->user->revokePermissionTo('complaint.import');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->get($this->world->url('/settings/complaint/import'))->assertForbidden();
});

it('imports a stored sheet through the job and removes the file', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('temp-imports/complaints.csv', implode("\n", [
        'category,name,arabic_name,description,is_active',
        'CMP Job Category,Job Complaint,,From the job,yes',
    ]));

    (new ImportComplaintsJob($this->world->user->id, 'temp-imports/complaints.csv', $this->world->tenant->id, $this->world->branch->id, $this->mappings))->handle();
    app(TenantService::class)->setCurrentTenant($this->world->tenant);

    expect(Complaint::where('name', 'Job Complaint')->sole()->category->name)->toBe('CMP Job Category')
        ->and(Storage::disk('public')->exists('temp-imports/complaints.csv'))->toBeFalse();
    Event::assertDispatched(FileImportProgress::class, fn (FileImportProgress $event) => $event->type === 'Complaint' && (int) $event->progress === 100);
});
