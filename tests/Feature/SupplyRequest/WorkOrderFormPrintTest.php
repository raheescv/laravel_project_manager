<?php

use App\Enums\Maintenance\MaintenanceComplaintStatus;
use App\Enums\Maintenance\MaintenanceStatus;
use App\Livewire\Maintenance\Complaint;
use App\Models\Maintenance;
use App\Models\MaintenanceComplaint;
use App\Models\SupplyRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/**
 * The Work Order Form print ported from the old accounts system: the supply
 * request print carries the linked maintenance details and its complaints,
 * and the maintenance complaint screen links to it.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    $this->user = $this->world->user;
    $this->actingAs($this->user);
    $tenantId = $this->world->tenant->id;
    $branchId = $this->world->branch->id;
    session(['branch_id' => $branchId]);

    $this->grant = function (string ...$names): void {
        foreach ($names as $name) {
            $this->user->givePermissionTo(Permission::findOrCreate($name, 'web'));
        }
    };

    $customerId = DB::table('accounts')->insertGetId([
        'tenant_id' => $tenantId, 'name' => 'Customer '.Str::random(6), 'account_type' => 'asset',
    ]);
    $groupId = DB::table('property_groups')->insertGetId(['tenant_id' => $tenantId, 'branch_id' => $branchId, 'name' => 'Group '.Str::random(6)]);
    $buildingId = DB::table('property_buildings')->insertGetId(['tenant_id' => $tenantId, 'branch_id' => $branchId, 'property_group_id' => $groupId, 'name' => 'Tower '.Str::random(6)]);
    $typeId = DB::table('property_types')->insertGetId(['tenant_id' => $tenantId, 'name' => 'Studio '.Str::random(6)]);
    $propertyId = DB::table('properties')->insertGetId([
        'tenant_id' => $tenantId, 'branch_id' => $branchId, 'property_group_id' => $groupId,
        'property_building_id' => $buildingId, 'property_type_id' => $typeId, 'number' => '8069', 'ownership' => 'Owner',
    ]);

    $categoryId = DB::table('complaint_categories')->insertGetId(['tenant_id' => $tenantId, 'branch_id' => $branchId, 'name' => 'Plumbing']);
    $complaintId = DB::table('complaints')->insertGetId(['tenant_id' => $tenantId, 'branch_id' => $branchId, 'complaint_category_id' => $categoryId, 'name' => 'Kitchen sink leak']);

    $this->supplyRequest = SupplyRequest::create([
        'tenant_id' => $tenantId, 'branch_id' => $branchId, 'date' => '2026-12-01', 'order_no' => 'WO-8069',
        'property_id' => $propertyId, 'type' => 'Add', 'created_by' => $this->user->id,
    ]);

    $this->maintenance = Maintenance::create([
        'tenant_id' => $tenantId, 'branch_id' => $branchId, 'property_id' => $propertyId, 'account_id' => $customerId,
        'date' => '2026-12-02', 'time' => '14:30:00', 'priority' => 'high', 'segment' => 'corrective',
        'contact_no' => '55512345', 'status' => MaintenanceStatus::Pending->value,
    ]);
    $this->maintenanceComplaint = MaintenanceComplaint::create([
        'tenant_id' => $tenantId, 'branch_id' => $branchId, 'maintenance_id' => $this->maintenance->id,
        'complaint_id' => $complaintId, 'status' => MaintenanceComplaintStatus::Pending->value,
        'supply_request_id' => $this->supplyRequest->id,
    ]);
});

it('needs the supply request print permission to open the print', function (string $mode): void {
    $this->get($this->world->url(route('supply-request::print', ['id' => $this->supplyRequest->id, 'mode' => $mode], false)))
        ->assertForbidden();
})->with(['Invoice', 'Work Order Form']);

it('prints the linked maintenance details and complaints on the work order form', function (): void {
    $supplyRequest = SupplyRequest::with([
        'items.product', 'property.building.group', 'paymentMode',
        'maintenanceComplaints.complaint.category', 'maintenanceComplaints.maintenance.customer',
    ])->find($this->supplyRequest->id);

    $html = view('supply-request.print', [
        'supplyRequest' => $supplyRequest,
        'maintenance' => $supplyRequest->maintenanceComplaints->first()->maintenance,
        'rentout' => null,
        'companyLogo' => '',
        'companyName' => 'Astra',
        'mode' => 'Work Order Form',
    ])->render();

    expect($html)
        ->toContain('Work Order Form')
        ->toContain('Maintenance Details')
        ->toContain($this->maintenance->customer->name)
        ->toContain('55512345')
        ->toContain('02:30 PM')
        ->toContain('Plumbing')
        ->toContain('Kitchen sink leak')
        ->toContain('WO-8069');
});

it('shows the work order form button on the complaint only with the print permission', function (): void {
    $printUrl = route('supply-request::print', ['id' => $this->supplyRequest->id, 'mode' => 'Work Order Form']);

    Livewire::test(Complaint::class, ['id' => $this->maintenanceComplaint->id])
        ->assertDontSeeHtml($printUrl);

    ($this->grant)('supply request.print');

    Livewire::test(Complaint::class, ['id' => $this->maintenanceComplaint->id])
        ->assertSeeHtml($printUrl);
});
