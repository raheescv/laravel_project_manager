<?php

namespace App\Livewire\Settings;

use App\Models\Product;
use App\Support\VariantSetup;
use Livewire\Component;

/**
 * Settings → Product → "Variant Setup": the layer names, their usual values
 * and colours yes / no that every new product family starts from.
 */
class VariantConfiguration extends Component
{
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
        $setup = VariantSetup::current();
        $this->option = $setup['option'];
        $this->designs = $setup['designs'];
        $this->sizeOption = $setup['size_option'];
        $this->sizes = $setup['sizes'];
        $this->colours = $setup['colours'];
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
        $setup = VariantSetup::save([
            'option' => $this->option,
            'designs' => $this->designs,
            'size_option' => $this->sizeOption,
            'sizes' => $this->sizes,
            'colours' => $this->colours,
        ]);
        $this->option = $setup['option'];
        $this->designs = $setup['designs'];
        $this->sizeOption = $setup['size_option'];
        $this->sizes = $setup['sizes'];
        $this->dispatch('success', ['message' => 'Variant setup saved. New product families start from it.']);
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
        return view('livewire.settings.variant-configuration', [
            'optionChoices' => Product::SUGGESTED_VARIANT_OPTIONS,
            'sizeChoices' => Product::SUGGESTED_SIZE_OPTIONS,
        ]);
    }
}
