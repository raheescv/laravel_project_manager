<?php

namespace App\Livewire\RentOut\Guideline;

use App\Models\RentOut;
use App\Support\RentOutHandoverGuidelines;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * The "Key cards received" table of the Key Handover Form on the sign page,
 * filled in at the hand-over (quantity, reference) before the owner signs.
 * Stored on the booking (rent_outs.key_handover); the owner's signature freezes it.
 *
 * Rows are held in a map keyed by a throwaway id so removing one keeps every
 * other row bound to its own inputs.
 */
class KeyItems extends Component
{
    public int $rentOutId;

    /** rowKey => ['item_en', 'item_ar', 'qty', 'reference'] */
    public array $items = [];

    public bool $dirty = false;

    public function mount(int $rentOutId): void
    {
        $this->rentOutId = $rentOutId;
        $this->items = [];
        foreach (RentOutHandoverGuidelines::keyItems(RentOut::findOrFail($rentOutId)) as $item) {
            $this->items[$this->newKey()] = $item;
        }

        if ($this->items === []) {
            $this->addItem();
        }
    }

    public function updatedItems(): void
    {
        $this->dirty = true;
    }

    public function addItem(): void
    {
        $this->items[$this->newKey()] = RentOutHandoverGuidelines::emptyKeyItem();
        $this->dirty = true;
    }

    public function removeItem(string $key): void
    {
        unset($this->items[$key]);
        $this->dirty = true;
    }

    public function save(): void
    {
        abort_unless(Auth::user()?->can('rent out checklist.edit'), 403);

        $this->validate([
            'items' => 'array|max:30',
            'items.*.item_en' => 'nullable|string|max:255',
            'items.*.item_ar' => 'nullable|string|max:255',
            'items.*.qty' => 'nullable|integer|min:0|max:999',
            'items.*.reference' => 'nullable|string|max:255',
        ], [
            'items.*.qty.integer' => 'Quantity must be a whole number.',
            'items.*.qty.min' => 'Quantity cannot be negative.',
        ]);

        $saved = RentOutHandoverGuidelines::saveKeyItems(RentOut::findOrFail($this->rentOutId), array_values($this->items));

        $this->items = [];
        foreach ($saved as $item) {
            $this->items[$this->newKey()] = $item;
        }
        $this->dirty = false;

        $this->dispatch('success', message: 'Key cards saved.');
    }

    public function render()
    {
        return view('livewire.rent-out.guideline.key-items');
    }

    private function newKey(): string
    {
        return 'k'.Str::random(10);
    }
}
