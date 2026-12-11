<?php

namespace App\Livewire\Settings;

use App\Models\Category;
use App\Models\Product;
use App\Support\VariantSetup;
use Livewire\Component;

/**
 * Settings → Product → "Variant Setup": the layer names, their usual values
 * and colours yes / no that every new product family starts from — one setup
 * for all products, and any category can have its own (a salon's "Hair
 * Coloring" in Short / Medium / Long / Extra Long).
 */
class VariantConfiguration extends Component
{
    /** '' edits the setup for all products; a category id edits that category's. */
    public string $scope = '';

    public string $newCategory = '';

    public string $option = Product::DEFAULT_VARIANT_OPTION;

    /** @var array<int, string> */
    public array $designs = [];

    public string $sizeOption = Product::DEFAULT_SIZE_OPTION;

    /** @var array<int, string> */
    public array $sizes = [];

    public bool $colours = false;

    public string $newDesign = '';

    public string $newSize = '';

    public function mount(): void
    {
        $this->loadSetup(VariantSetup::current());
    }

    /** Open the setup for all products ('') or for one category. */
    public function selectScope(string $scope): void
    {
        $categories = VariantSetup::categories();
        if ($scope !== '' && ! isset($categories[(int) $scope])) {
            return;
        }
        $this->scope = $scope;
        $this->loadSetup($scope === '' ? VariantSetup::current() : $categories[(int) $scope]);
    }

    /** Start a category's own setup; it is kept once saved. */
    public function addCategory(): void
    {
        $category = $this->newCategory !== '' ? Category::find((int) $this->newCategory) : null;
        $this->newCategory = '';
        if (! $category) {
            return;
        }
        $this->scope = (string) $category->id;
        $this->loadSetup(VariantSetup::categories()[$category->id] ?? VariantSetup::clean([]));
    }

    public function removeCategory(): void
    {
        abort_unless(auth()->user()?->can('configuration.settings'), 403);
        if ($this->scope === '') {
            return;
        }
        VariantSetup::removeCategory((int) $this->scope);
        $this->selectScope('');
        $this->dispatch('success', ['message' => 'Category setup removed. Its products use the setup for all products.']);
    }

    public function addDesign(): void
    {
        $this->designs = $this->withAdded($this->designs, $this->newDesign);
        $this->newDesign = '';
    }

    public function addSize(): void
    {
        $this->sizes = $this->withAdded($this->sizes, $this->newSize);
        $this->newSize = '';
    }

    public function removeDesign(int $index): void
    {
        unset($this->designs[$index]);
        $this->designs = array_values($this->designs);
    }

    public function removeSize(int $index): void
    {
        unset($this->sizes[$index]);
        $this->sizes = array_values($this->sizes);
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->can('configuration.settings'), 403);
        $this->addDesign();
        $this->addSize();
        $data = [
            'option' => $this->option,
            'designs' => $this->designs,
            'size_option' => $this->sizeOption,
            'sizes' => $this->sizes,
            'colours' => $this->colours,
        ];
        if ($this->scope === '') {
            $this->loadSetup(VariantSetup::save($data));
            $this->dispatch('success', ['message' => 'Variant setup saved. New product families start from it.']);

            return;
        }
        $category = Category::find((int) $this->scope);
        if (! $category) {
            $this->selectScope('');

            return;
        }
        $this->loadSetup(VariantSetup::saveForCategory($category->id, $data));
        $this->dispatch('success', ['message' => 'Saved. New families in '.$category->name.' start from this setup.']);
    }

    /**
     * Load a setup into the form.
     *
     * @param  array{option: string, designs: array<int, string>, size_option: string, sizes: array<int, string>, colours: bool}  $setup
     */
    private function loadSetup(array $setup): void
    {
        $this->option = $setup['option'];
        $this->designs = $setup['designs'];
        $this->sizeOption = $setup['size_option'];
        $this->sizes = $setup['sizes'];
        $this->colours = $setup['colours'];
        $this->newDesign = '';
        $this->newSize = '';
    }

    /**
     * Typed values are added one by one, or several at once split by commas ("S, M, L").
     *
     * @param  array<int, string>  $list
     * @return array<int, string>
     */
    private function withAdded(array $list, string $typed): array
    {
        $known = array_map(fn (string $value) => Product::normaliseVariantValue($value), $list);
        foreach (explode(',', $typed) as $value) {
            $value = VariantSetup::cleanValue($value);
            if ($value === '' || in_array(Product::normaliseVariantValue($value), $known, true) || count($list) >= VariantSetup::MAX_VALUES) {
                continue;
            }
            $list[] = $value;
            $known[] = Product::normaliseVariantValue($value);
        }

        return $list;
    }

    public function render()
    {
        $categories = Category::query()->orderBy('name')->get(['id', 'name', 'parent_id']);
        $names = $categories->pluck('name', 'id');
        $label = fn (Category $category) => $category->parent_id && isset($names[$category->parent_id])
            ? $names[$category->parent_id].' › '.$category->name
            : $category->name;
        $labels = $categories->mapWithKeys(fn (Category $category) => [$category->id => $label($category)]);
        $configured = array_keys(VariantSetup::categories());

        return view('livewire.settings.variant-configuration', [
            'optionChoices' => Product::SUGGESTED_VARIANT_OPTIONS,
            'sizeChoices' => Product::SUGGESTED_SIZE_OPTIONS,
            'scopes' => collect($configured)
                ->filter(fn (int $id) => isset($labels[$id]))
                ->mapWithKeys(fn (int $id) => [$id => $labels[$id]])
                ->sort()
                ->all(),
            'addable' => $labels->except($configured)->except($this->scope === '' ? [] : [(int) $this->scope])->sort()->all(),
            'scopeLabel' => $this->scope === '' ? 'All products' : ($labels[(int) $this->scope] ?? ''),
            'isNewScope' => $this->scope !== '' && ! in_array((int) $this->scope, $configured, true),
        ]);
    }
}
