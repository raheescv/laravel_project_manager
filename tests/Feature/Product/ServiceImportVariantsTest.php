<?php

use App\Events\FileImportCompleted;
use App\Events\FileImportProgress;
use App\Exports\Templates\ServiceImportTemplate;
use App\Imports\ServiceImport;
use App\Livewire\Service\Import;
use App\Models\Category;
use App\Models\Product;
use App\Support\VariantSetup;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;
use Tests\Support\PosWorld;

/**
 * The service import knows the variant setup's layer names: the mapping screen
 * labels and auto-maps them, the template carries them, and rows sharing a
 * name with their own design / size become one service family.
 */
beforeEach(function (): void {
    Queue::fake();
    Event::fake([FileImportProgress::class, FileImportCompleted::class]);
    Storage::fake('public');
    $this->world = PosWorld::create();
    $this->actingAs($this->world->user);
    session(['branch_id' => $this->world->branch->id]);

    $this->styling = Category::create(['name' => 'Hair Styling']);
    VariantSetup::saveForCategory($this->styling->id, ['size_option' => 'Hair Length', 'sizes' => ['Short', 'Long']]);
});

function importServiceRows(PosWorld $world, array $rows, string $strategy = 'skip', array $mappings = []): void
{
    $path = tempnam(sys_get_temp_dir(), 'service-import-').'.csv';
    $handle = fopen($path, 'w');
    foreach ($rows as $row) {
        fputcsv($handle, $row);
    }
    fclose($handle);

    $mappings = $mappings ?: array_combine($rows[0], $rows[0]);
    Excel::import(new ServiceImport($world->user->id, count($rows) - 1, $world->branch->id, $mappings, $strategy), $path);
    @unlink($path);
}

it('labels and auto-maps the variant columns with the setup layer names', function (): void {
    VariantSetup::save(['option' => 'Style', 'size_option' => 'Hair Length']);
    $file = UploadedFile::fake()->createWithContent('services.csv', "name,style,hair_length,cost\nBraids,Box,Short,50\n");

    Livewire::test(Import::class)
        ->assertSet('availableFields.design', 'Style (first variant layer)')
        ->assertSet('availableFields.size', 'Hair Length (size column)')
        ->set('file', $file)
        ->assertSet('mappings.design', 'style')
        ->assertSet('mappings.size', 'hair_length');
});

it('adds a sample family for a category setup to the template', function (): void {
    $template = new ServiceImportTemplate();
    $headings = $template->headings();
    $length = array_search('hair_length', $headings, true);
    $name = array_search('name', $headings, true);
    $category = array_search('main_category', $headings, true);
    $rows = array_values(array_filter($template->array(), fn (array $row) => $row[$name] === 'Sample Hair Styling'));

    expect($length)->not->toBeFalse()
        ->and(array_map(fn (array $row) => [$row[$category], $row[$length]], $rows))->toBe([['Hair Styling', 'Short'], ['Hair Styling', 'Long']]);
});

it('imports rows sharing a name as one service family named from the category setup', function (): void {
    importServiceRows($this->world, [
        ['name', 'main_category', 'hair_length', 'price'],
        ['Braids Style', 'Hair Styling', 'Short', '50'],
        ['Braids Style', 'Hair Styling', 'Long', '80'],
        ['Blow Dry', 'Hair Styling', '', '30'],
    ], mappings: ['name' => 'name', 'main_category' => 'main_category', 'size' => 'hair_length', 'price' => 'price']);

    $head = Product::where('type', 'service')->whereNull('parent_id')->where('name', 'Braids Style')->sole();
    $long = Product::where('parent_id', $head->id)->sole();

    expect($head->size)->toBe('Short')
        ->and($head->variant_size_option)->toBe('Hair Length')
        ->and((float) $head->mrp)->toBe(50.0)
        ->and($long->only(['type', 'size', 'main_category_id']))->toBe(['type' => 'service', 'size' => 'Long', 'main_category_id' => $this->styling->id])
        ->and((float) $long->mrp)->toBe(80.0)
        ->and(Product::where('name', 'Blow Dry')->sole()->size)->toBeNull();
});

it('gives an existing plain service its size and adds the rest as variants, even when skipping duplicates', function (): void {
    $braids = $this->world->product;
    $braids->update(['type' => 'service', 'name' => 'Braids Style', 'size' => null, 'color' => null, 'main_category_id' => $this->styling->id]);

    importServiceRows($this->world, [
        ['name', 'main_category', 'size', 'price'],
        ['Braids Style', 'Hair Styling', 'Short', '50'],
        ['Braids Style', 'Hair Styling', 'Long', '80'],
        ['Braids Style', 'Hair Styling', 'Long', '90'],
    ]);

    expect($braids->fresh()->size)->toBe('Short')
        ->and($braids->fresh()->variant_size_option)->toBe('Hair Length')
        ->and(Product::where('parent_id', $braids->id)->pluck('size')->all())->toBe(['Long'])
        ->and((float) Product::where('parent_id', $braids->id)->value('mrp'))->toBe(80.0);
});

it('updates the family member the row design and size point at', function (): void {
    importServiceRows($this->world, [
        ['name', 'main_category', 'size', 'price'],
        ['Braids Style', 'Hair Styling', 'Short', '50'],
        ['Braids Style', 'Hair Styling', 'Long', '80'],
    ]);
    importServiceRows($this->world, [
        ['name', 'main_category', 'size', 'price'],
        ['Braids Style', 'Hair Styling', 'long', '95'],
    ], 'update');

    $head = Product::whereNull('parent_id')->where('name', 'Braids Style')->sole();
    expect((float) $head->mrp)->toBe(50.0)
        ->and((float) Product::where('parent_id', $head->id)->sole()->mrp)->toBe(95.0);
});

it('reports its progress as a service import, the type the service import page listens for', function (): void {
    importServiceRows($this->world, [
        ['name', 'main_category', 'price'],
        ['Blow Dry', 'Hair Styling', '30'],
    ]);

    Event::assertDispatched(FileImportProgress::class, fn (FileImportProgress $event) => $event->type === 'Service' && (int) $event->progress === 100);
});

it('restores a deleted family head, never a deleted variant that would point at it', function (): void {
    importServiceRows($this->world, [
        ['name', 'main_category', 'size', 'price'],
        ['Braids Style', 'Hair Styling', 'Short', '50'],
        ['Braids Style', 'Hair Styling', 'Long', '80'],
    ]);
    $head = Product::whereNull('parent_id')->where('name', 'Braids Style')->sole();
    $long = Product::where('parent_id', $head->id)->sole();
    $long->delete();
    $head->delete();

    importServiceRows($this->world, [
        ['name', 'main_category', 'size', 'price'],
        ['Braids Style', 'Hair Styling', 'Long', '90'],
    ]);

    expect(Product::where('name', 'Braids Style')->get(['id', 'parent_id'])->toArray())->toBe([['id' => $head->id, 'parent_id' => null]])
        ->and($long->fresh()->trashed())->toBeTrue();
});

it('rebuilds the whole family around a variant whose head was deleted', function (): void {
    $rows = [
        ['name', 'main_category', 'size', 'price'],
        ['Braids Style', 'Hair Styling', 'Short', '50'],
        ['Braids Style', 'Hair Styling', 'Medium', '60'],
        ['Braids Style', 'Hair Styling', 'Long', '80'],
    ];
    importServiceRows($this->world, $rows);
    $head = Product::whereNull('parent_id')->where('name', 'Braids Style')->sole();
    $long = Product::where('parent_id', $head->id)->where('size', 'Long')->sole();
    Product::where('parent_id', $head->id)->where('size', 'Medium')->delete();
    $head->delete();

    importServiceRows($this->world, $rows);

    $family = Product::where('name', 'Braids Style')->orderBy('id')->get();
    expect($head->fresh()->trashed())->toBeFalse()
        ->and($family->pluck('size')->sort()->values()->all())->toBe(['Long', 'Medium', 'Short'])
        ->and($family->where('id', '!=', $head->id)->pluck('parent_id')->unique()->all())->toBe([$head->id])
        ->and($long->fresh()->parent_id)->toBe($head->id);
});
