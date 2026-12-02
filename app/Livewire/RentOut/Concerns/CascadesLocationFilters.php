<?php

namespace App\Livewire\RentOut\Concerns;

/**
 * Group → Building → Property filter cascade, resolved on the server.
 *
 * The views must send only the field the user changed. Calling
 * `$wire.set('filterBuilding', 5)` and `$wire.set('filterProperty', '')`
 * in the same tick drops the first update: Livewire 3's mergeQueuedUpdates()
 * checks `diffKey.startsWith(updateValue)`, and every key starts with ''.
 */
trait CascadesLocationFilters
{
    public function updatedFilterGroup(): void
    {
        $this->filterBuilding = '';
        $this->filterProperty = '';
    }

    public function updatedFilterBuilding(): void
    {
        $this->filterProperty = '';
    }
}
