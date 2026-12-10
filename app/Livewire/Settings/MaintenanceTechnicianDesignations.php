<?php

namespace App\Livewire\Settings;

use App\Models\Designation;
use App\Support\MaintenanceOptions;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Settings → Maintenance Settings: which designations count as technicians.
 * Every maintenance "Technician" picker lists only employees holding one of
 * them; with none chosen every user is offered, as before.
 *
 * A tap toggles a designation and saves at once.
 */
class MaintenanceTechnicianDesignations extends Component
{
    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function toggle(int $designationId): void
    {
        $this->authorizeAccess();
        abort_unless(Designation::whereKey($designationId)->exists(), 404);

        $selected = MaintenanceOptions::technicianDesignationIds();
        $selected = in_array($designationId, $selected, true)
            ? array_values(array_diff($selected, [$designationId]))
            : [...$selected, $designationId];

        MaintenanceOptions::saveTechnicianDesignationIds($selected);
    }

    public function clear(): void
    {
        $this->authorizeAccess();
        MaintenanceOptions::saveTechnicianDesignationIds([]);
    }

    public function render(): View
    {
        return view('livewire.settings.maintenance-technician-designations', [
            'designations' => Designation::query()
                ->withCount(['employees' => fn ($query) => $query->where('type', 'employee')->where('is_active', true)])
                ->orderBy('order_no')
                ->orderBy('name')
                ->get(['id', 'name']),
            'selected' => MaintenanceOptions::technicianDesignationIds(),
        ]);
    }

    private function authorizeAccess(): void
    {
        abort_unless(auth()->user()?->can('maintenance.assign'), 403);
    }
}
