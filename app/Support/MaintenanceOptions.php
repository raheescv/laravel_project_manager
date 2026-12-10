<?php

namespace App\Support;

use App\Models\Configuration;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who the maintenance screens offer as a technician. Settings → Maintenance
 * Settings picks the designations; with none chosen every user is offered,
 * as before the setting existed.
 */
class MaintenanceOptions
{
    public const TECHNICIAN_DESIGNATIONS = 'maintenance_technician_designations';

    private const MEMO = 'maintenance-options.memo';

    /** @return list<int> designations whose employees can be picked as technicians; empty means every user */
    public static function technicianDesignationIds(): array
    {
        if (! app()->bound(self::MEMO)) {
            $stored = json_decode((string) Configuration::where('key', self::TECHNICIAN_DESIGNATIONS)->value('value'), true);
            app()->instance(self::MEMO, array_values(array_unique(array_map('intval', array_filter((array) $stored, 'is_numeric')))));
        }

        return app(self::MEMO);
    }

    /**
     * The technicians offered by a server-rendered picker. Users already assigned
     * ($keepIds) stay listed so a saved choice still shows after the setting changes.
     *
     * @param  array<int, int|string|null>  $keepIds
     * @return Collection<int, User>
     */
    public static function technicians(array $keepIds = []): Collection
    {
        $designationIds = self::technicianDesignationIds();
        $keepIds = array_values(array_filter(array_map('intval', $keepIds)));

        return User::query()
            ->when($designationIds, fn ($query) => $query->where(fn ($inner) => $inner
                ->where(fn ($technician) => $technician->where('type', 'employee')->whereIn('designation_id', $designationIds)->active())
                ->when($keepIds, fn ($kept) => $kept->orWhereIn('id', $keepIds))))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /** The users::list URL the TomSelect technician pickers load from, already narrowed to the chosen designations. */
    public static function technicianListUrl(): string
    {
        $designationIds = self::technicianDesignationIds();

        return route('users::list', $designationIds ? ['type' => 'employee', 'designation_ids' => implode(',', $designationIds)] : []);
    }

    /** @param list<int> $designationIds */
    public static function saveTechnicianDesignationIds(array $designationIds): void
    {
        Configuration::updateOrCreate(['key' => self::TECHNICIAN_DESIGNATIONS], ['value' => json_encode(array_values($designationIds))]);
        app()->forgetInstance(self::MEMO);
    }
}
