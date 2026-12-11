{{-- Settings → Product → Variant Setup: the starting point of every new product family's Variants tab. --}}
<div class="card shadow-sm border-0 mt-3" x-data x-on:keydown.enter="if ($event.target.tagName === 'INPUT') { $event.preventDefault() }">
    <div class="card-header bg-primary text-white py-2">
        <h5 class="mb-0 text-white"><i class="fa fa-th me-1"></i> Variant Setup</h5>
    </div>
    <form wire:submit="save">
        <div class="card-body p-3">
            <p class="text-body-secondary small mb-3">Set up variants once. A product with no variants starts its Variants tab from its category's setup, else from the one for all products: the layer names, these values ready on the grid, and colours on or off. Each product can still rename a layer or add its own values.</p>

            {{-- Which setup is being edited: all products, or one category's own --}}
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3 pb-3 border-bottom">
                <span class="small fw-medium text-body-secondary me-1">Setup for</span>
                <button type="button" @class(['btn btn-sm rounded-pill', 'btn-primary' => $scope === '', 'btn-outline-secondary' => $scope !== '']) wire:click="selectScope('')">
                    <i class="fa fa-cubes me-1"></i>All products
                </button>
                @foreach ($scopes as $categoryId => $categoryLabel)
                    <button type="button" @class(['btn btn-sm rounded-pill', 'btn-primary' => $scope === (string) $categoryId, 'btn-outline-secondary' => $scope !== (string) $categoryId]) wire:click="selectScope('{{ $categoryId }}')" wire:key="variant-scope-{{ $categoryId }}">
                        <i class="fa fa-folder-o me-1"></i>{{ $categoryLabel }}
                    </button>
                @endforeach
                @if ($isNewScope)
                    <span class="btn btn-sm rounded-pill btn-primary disabled"><i class="fa fa-folder-o me-1"></i>{{ $scopeLabel }} <em class="fw-normal">· not saved</em></span>
                @endif
                @if ($addable)
                    <select class="form-select form-select-sm w-auto ms-auto" wire:model="newCategory" wire:change="addCategory" aria-label="Add a category setup">
                        <option value="">+ Setup for a category…</option>
                        @foreach ($addable as $categoryId => $categoryLabel)
                            <option value="{{ $categoryId }}">{{ $categoryLabel }}</option>
                        @endforeach
                    </select>
                @endif
            </div>
            @if ($scope !== '')
                <div class="alert alert-info py-2 px-3 small d-flex flex-wrap align-items-center gap-2">
                    <span class="flex-grow-1"><i class="fa fa-info-circle me-1"></i> New families in <strong>{{ $scopeLabel }}</strong> start from this setup instead of the one for all products.</span>
                    @unless ($isNewScope)
                        <button type="button" class="btn btn-sm btn-outline-danger" wire:click="removeCategory" wire:confirm="Remove the variant setup of {{ $scopeLabel }}? Its products go back to the setup for all products.">
                            <i class="fa fa-trash-o me-1"></i>Remove
                        </button>
                    @endunless
                </div>
            @endif
            <div class="row g-3">
                @foreach ([
                    ['n' => 1, 'name' => 'option', 'choices' => $optionChoices, 'values' => $designs, 'model' => 'newDesign', 'add' => 'addDesign', 'remove' => 'removeDesign', 'hint' => 'asked first', 'example' => 'e.g. Floral, Plain'],
                    ['n' => 2, 'name' => 'sizeOption', 'choices' => $sizeChoices, 'values' => $sizes, 'model' => 'newSize', 'add' => 'addSize', 'remove' => 'removeSize', 'hint' => 'then', 'example' => 'e.g. S, M, L, XL'],
                ] as $layer)
                    <div class="col-12 col-md-6" wire:key="variant-layer-{{ $layer['n'] }}">
                        <div class="border rounded-3 p-3 h-100">
                            <label class="form-label fw-medium small mb-1" for="variant_layer_{{ $layer['n'] }}">Layer {{ $layer['n'] }} name <span class="text-body-secondary fw-normal">· {{ $layer['hint'] }}</span></label>
                            <input type="text" id="variant_layer_{{ $layer['n'] }}" class="form-control form-control-sm" wire:model="{{ $layer['name'] }}" list="variant_layer_choices_{{ $layer['n'] }}" maxlength="40">
                            <datalist id="variant_layer_choices_{{ $layer['n'] }}">
                                @foreach ($layer['choices'] as $choice)
                                    <option value="{{ $choice }}"></option>
                                @endforeach
                            </datalist>

                            <label class="form-label fw-medium small mt-3 mb-1">Values</label>
                            <div class="d-flex flex-wrap gap-1 mb-2">
                                @forelse ($layer['values'] as $index => $value)
                                    <span class="badge rounded-pill text-bg-light border d-inline-flex align-items-center gap-1 fw-medium" wire:key="variant-value-{{ $layer['n'] }}-{{ md5($value) }}">
                                        {{ $value }}
                                        <button type="button" class="btn btn-link btn-sm p-0 text-body-secondary lh-1" wire:click="{{ $layer['remove'] }}({{ $index }})" title="Remove"><i class="fa fa-times"></i></button>
                                    </span>
                                @empty
                                    <span class="text-body-secondary small">None yet. Leave empty if each product has its own.</span>
                                @endforelse
                            </div>
                            <div class="input-group input-group-sm">
                                <input type="text" class="form-control" wire:model="{{ $layer['model'] }}" wire:keydown.enter="{{ $layer['add'] }}" placeholder="{{ $layer['example'] }}">
                                <button type="button" class="btn btn-outline-primary" wire:click="{{ $layer['add'] }}"><i class="fa fa-plus me-1"></i>Add</button>
                            </div>
                        </div>
                    </div>
                @endforeach
                <div class="col-12">
                    <label class="form-label fw-medium small mb-1" for="variant_colours">Products Come In Colours</label>
                    <select id="variant_colours" class="form-select form-select-sm" wire:model.boolean="colours">
                        <option value="0">No: packs, drinks, food</option>
                        <option value="1">Yes: clothes, shoes, bags</option>
                    </select>
                    <small class="form-text text-muted">Colours are picked per product, from the colours already used.</small>
                </div>
            </div>
        </div>
        <div class="card-footer bg-light text-end py-2 px-3">
            <button type="submit" class="btn btn-primary btn-sm px-3">
                <i class="fa fa-save me-1"></i>Save {{ $scope === '' ? 'Variant Setup' : $scopeLabel . ' Setup' }}
            </button>
        </div>
    </form>
</div>
