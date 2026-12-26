@php
    $unitLabel = fn ($rentOut) => $rentOut?->property?->number ? 'Unit ' . $rentOut->property->number : ($rentOut ? 'Agreement #' . $rentOut->id : '');
    $fromPlace = implode(' · ', array_filter([$fromRentOut?->building?->name, $fromRentOut?->property?->number ? 'Unit ' . $fromRentOut->property->number : null]));
    $targetContext = fn ($target) => implode(' · ', array_filter([
        $target->group?->name,
        $target->building?->name,
        $target->type?->name,
        $target->property?->number ? 'Unit ' . $target->property->number : null,
    ])) ?: 'Property';
@endphp
<div x-data="{
        labels: @js($categoryLabels),
        money(value) { return (parseFloat(value) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
    }">
    {{-- Header --}}
    <div class="tpx-hd">
        <span class="tpx-ico"><i class="fa fa-exchange"></i></span>
        <div class="flex-grow-1 min-w-0">
            <h6 class="tpx-title">Transfer Payment</h6>
            @if ($fromRentOut)
                <div class="tpx-from text-truncate">
                    <i class="fa fa-building-o"></i> From <b>{{ $fromPlace ?: $unitLabel($fromRentOut) }}</b>
                    @if ($fromRentOut->customer?->name)
                        <span class="text-truncate">· {{ $fromRentOut->customer->name }}</span>
                    @endif
                </div>
            @endif
        </div>
        <button type="button" class="btn-close btn-sm" data-bs-dismiss="modal" aria-label="Close"></button>
    </div>

    <div class="tpx-grid">
        {{-- Details --}}
        <div class="tpx-main">
            <div class="tpx-field">
                <div class="tpx-label"><i class="fa fa-building"></i> Transfer to <span class="req">*</span></div>

                @if ($selectedTarget)
                    <div class="tpx-picked">
                        <span class="tpx-tile"><i class="fa fa-check"></i></span>
                        <div class="flex-grow-1 min-w-0">
                            <div class="t text-truncate">{{ $targetContext($selectedTarget) }}</div>
                            <div class="s text-truncate">
                                @if ($selectedTarget->customer?->name)<i class="fa fa-user me-1"></i>{{ $selectedTarget->customer->name }} · @endif#{{ $selectedTarget->id }}
                            </div>
                        </div>
                        @if ($selectedTargetUrl)
                            <a href="{{ $selectedTargetUrl }}" target="_blank" rel="noopener" class="tpx-icon-btn" title="Open this agreement in a new tab">
                                <i class="fa fa-external-link"></i>
                            </a>
                        @endif
                        <button type="button" class="tpx-icon-btn danger" wire:click="clearTarget" title="Change">
                            <i class="fa fa-times"></i>
                        </button>
                    </div>
                @else
                    <div class="tpx-search">
                        <i class="fa fa-search"></i>
                        <input type="text" class="form-control" wire:model.live.debounce.300ms="search"
                            placeholder="Search by unit, customer name or agreement #...">
                    </div>
                    <div class="tpx-results">
                        @forelse ($targets as $target)
                            @php
                                $context = $targetContext($target);
                                $customer = $target->customer?->name;
                            @endphp
                            <button type="button" class="tpx-result"
                                wire:click="selectTarget({{ $target->id }}, @js('#' . $target->id . ' · ' . $context . ($customer ? ' · ' . $customer : '')))">
                                <span class="tpx-tile"><i class="fa fa-building-o"></i></span>
                                <span class="flex-grow-1 min-w-0">
                                    <span class="t d-block text-truncate">{{ $context }}</span>
                                    @if ($customer)
                                        <span class="s d-block text-truncate"><i class="fa fa-user me-1"></i>{{ $customer }}</span>
                                    @endif
                                </span>
                                <span class="tpx-hash">#{{ $target->id }}</span>
                            </button>
                        @empty
                            <div class="tpx-empty">
                                <i class="fa fa-search me-1"></i>
                                {{ $search !== '' ? 'No matching properties' : 'No other properties found' }}
                            </div>
                        @endforelse
                    </div>
                @endif
                @error('form.to_rent_out_id') <span class="tpx-error">{{ $message }}</span> @enderror
            </div>

            <div class="tpx-field">
                <div class="tpx-label"><i class="fa fa-tag"></i> Transferring <span class="req">*</span></div>
                <select class="form-select @error('form.category') is-invalid @enderror" wire:model="form.category">
                    <option value="">Select what is transferred...</option>
                    <option value="{{ \App\Actions\RentOut\Payment\TransferTransactionAction::CATEGORY_PAYMENT_TERM }}">Payment Term</option>
                    @if ($serviceCategories->isNotEmpty())
                        <optgroup label="Services">
                            @foreach ($serviceCategories as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </optgroup>
                    @endif
                </select>
                @error('form.category') <span class="tpx-error">{{ $message }}</span> @enderror
            </div>

            <div class="tpx-field">
                <div class="tpx-label"><i class="fa fa-calendar"></i> Date <span class="req">*</span></div>
                <input type="date" class="form-control @error('form.date') is-invalid @enderror" wire:model="form.date">
                @error('form.date') <span class="tpx-error">{{ $message }}</span> @enderror
            </div>

            <div class="tpx-field">
                <div class="tpx-label"><i class="fa fa-comment-o"></i> Remark</div>
                <textarea class="form-control" wire:model="form.remark" rows="2" placeholder="Reason for the transfer..."></textarea>
            </div>
        </div>

        {{-- Amount + posting preview --}}
        <div class="tpx-side">
            <div class="tpx-field">
                <div class="tpx-label"><i class="fa fa-money"></i> Amount <span class="req">*</span></div>
                <label class="tpx-amount @error('form.amount') is-invalid @enderror mb-0">
                    <i class="fa fa-money"></i>
                    <input type="number" step="0.01" min="0.01" placeholder="0.00" wire:model="form.amount">
                </label>
                @error('form.amount') <span class="tpx-error">{{ $message }}</span> @enderror
            </div>

            <div class="tpx-field">
                <div class="tpx-label"><i class="fa fa-book"></i> What will be posted</div>
                <div class="tpx-ledger">
                    <div class="tpx-leg out">
                        <span class="dot"><i class="fa fa-arrow-up"></i></span>
                        <div class="min-w-0">
                            <div class="nm text-truncate">{{ $unitLabel($fromRentOut) }}</div>
                            <div class="cap">Transfer Out · this ledger</div>
                        </div>
                        <span class="v">&minus; <span x-text="money($wire.form.amount)">0.00</span></span>
                    </div>
                    <div class="tpx-leg in">
                        <span class="dot"><i class="fa fa-arrow-down"></i></span>
                        <div class="min-w-0">
                            <div class="nm text-truncate">{{ $selectedTarget ? $unitLabel($selectedTarget) : 'Target unit' }}</div>
                            <div class="cap">Transfer In · target ledger</div>
                        </div>
                        <span class="v">+ <span x-text="money($wire.form.amount)">0.00</span></span>
                    </div>
                    <div class="tpx-ledger-foot">
                        <i class="fa fa-tag me-1"></i>
                        <span x-show="labels[$wire.form.category]">Counts under <b x-text="labels[$wire.form.category]"></b> on both units</span>
                        <span x-show="! labels[$wire.form.category]">Pick what is being transferred</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Footer --}}
    <div class="tpx-ft">
        <button type="button" class="btn btn-tpx btn-tpx-ghost" data-bs-dismiss="modal">
            <i class="fa fa-times me-1"></i> Close
        </button>
        <button type="button" class="btn btn-tpx btn-tpx-brand" wire:click="transfer" wire:loading.attr="disabled" wire:target="transfer">
            <span wire:loading.remove wire:target="transfer"><i class="fa fa-exchange me-1"></i> Transfer <span x-text="money($wire.form.amount)">0.00</span></span>
            <span wire:loading wire:target="transfer"><i class="fa fa-spinner fa-spin me-1"></i> Transferring...</span>
        </button>
    </div>
</div>
