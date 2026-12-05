<?php

use App\Livewire\Settings\RentOutConfiguration;
use App\Models\Account;
use App\Models\Configuration;
use App\Models\RentOut;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\PosWorld;

/**
 * Settings → Rent Out is a section console: a nav rail where every section
 * reports its own status, and one save bar that applies all of them.
 */
beforeEach(function (): void {
    $this->world = PosWorld::create();
    session(['branch_id' => $this->world->branch->id]);
    $this->actingAs($this->world->user);
});

it('lists every section with its status in the nav', function (): void {
    Configuration::updateOrCreate(['key' => 'rental_reservation_logo'], ['value' => 'rent_out_logos/rental.png']);

    Livewire::test(RentOutConfiguration::class)
        ->assertSeeInOrder(['Mandatory Documents', 'Service Heads', 'Checklist Notes', 'Print Layout', 'Agreement Logos', 'Annex Pages', 'LPO Header'])
        ->assertSee('1 of 5 set')
        ->assertSee('Logos shown')
        ->assertSee('All sections saved')
        ->assertSeeHtml('rent_out_logos/rental.png');
});

it('renders the segmented tab track, setup ring and section headers', function (): void {
    Livewire::test(RentOutConfiguration::class)
        ->assertSeeHtml('class="rtx-rail"')
        ->assertSeeHtml('class="rtx-ring"')
        ->assertSeeHtml('class="rtx-hero"')
        ->assertSeeHtml('class="rtx-group-head"')
        ->assertSee('sections configured');
});

it('maps service heads that limit the rent-out service category dropdown', function (): void {
    $tenantId = $this->world->user->tenant_id;
    $maintenance = Account::create(['tenant_id' => $tenantId, 'name' => 'Maintenance Fees', 'account_type' => 'income']);
    Account::create(['tenant_id' => $tenantId, 'name' => 'Parking Fees', 'account_type' => 'income']);
    Account::create(['tenant_id' => $tenantId, 'name' => 'Abdalla Almallah', 'account_type' => 'asset', 'model' => 'customer']);

    Livewire::test(RentOutConfiguration::class)
        ->assertSee('Not mapped')
        ->assertSee('Maintenance Fees')
        ->assertDontSeeHtml('>Abdalla Almallah<')
        ->set('service_categories', [(string) $maintenance->id])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('1 mapped');

    expect(RentOut::serviceCategoryIds())->toBe([$maintenance->id]);

    $names = collect((new Account())->getDropDownList(['rent_out_service' => 1])['items'])->pluck('name');
    expect($names->all())->toBe(['Maintenance Fees']);

    $unfiltered = collect((new Account())->getDropDownList(['query' => 'Fees'])['items'])->pluck('name');
    expect($unfiltered)->toContain('Parking Fees');
});

it('offers every account while no service heads are mapped', function (): void {
    Account::create(['tenant_id' => $this->world->user->tenant_id, 'name' => 'Parking Fees', 'account_type' => 'income']);

    $names = collect((new Account())->getDropDownList(['rent_out_service' => 1, 'query' => 'Parking'])['items'])->pluck('name');

    expect($names)->toContain('Parking Fees');
});

it('previews a newly picked logo before it is saved', function (): void {
    Storage::fake('public');

    Livewire::test(RentOutConfiguration::class)
        ->set('lpo_header_image_file', UploadedFile::fake()->image('header.png'))
        ->assertSee('Applies on save')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Set');

    expect(Configuration::where('key', 'lpo_header_image')->value('value'))->toStartWith('rent_out_logos/');
});

it('flags the section whose upload failed validation', function (): void {
    Storage::fake('public');

    Livewire::test(RentOutConfiguration::class)
        ->set('rental_reservation_logo_file', UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'))
        ->call('save')
        ->assertHasErrors('rental_reservation_logo_file')
        ->assertSee('Needs attention');
});

it('opens the settings page with the main navigation collapsed', function (): void {
    expect(view('settings.index')->render())
        ->toContain('class="root mn--min tm--expanded-hd"')
        ->toContain('data-settings-search')
        ->toContain('data-bs-target="#tabsWorkingDay"');
});

it('keeps the main navigation expanded on other pages', function (): void {
    expect((string) $this->blade('<x-app-layout>Body</x-app-layout>'))
        ->toContain('class="root mn--max tm--expanded-hd"');
});

it('saves the appointment slot duration', function (): void {
    expect(App\Services\PropertyAppointment\SlotService::slotLengthMinutes())->toBe(120);

    Livewire::test(RentOutConfiguration::class)
        ->assertSet('appointment_slot_minutes', 120)
        ->set('appointment_slot_minutes', 60)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('1 hr');

    expect(App\Services\PropertyAppointment\SlotService::slotLengthMinutes())->toBe(60);

    Livewire::test(RentOutConfiguration::class)
        ->assertSet('appointment_slot_minutes', 60)
        ->set('appointment_slot_minutes', 5)
        ->call('save')
        ->assertHasErrors(['appointment_slot_minutes' => 'min'])
        ->set('appointment_slot_minutes', '')
        ->call('save')
        ->assertHasErrors(['appointment_slot_minutes' => 'required']);

    expect(App\Services\PropertyAppointment\SlotService::slotLengthMinutes())->toBe(60);
});

it('switches appointment slots between individual and global', function (): void {
    expect(App\Services\PropertyAppointment\SlotService::slotScope())->toBe('individual');

    Livewire::test(RentOutConfiguration::class)
        ->assertSee('Individual slot')
        ->set('appointment_slot_scope', 'global')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Global slot');

    expect(App\Services\PropertyAppointment\SlotService::slotsAreGlobal())->toBeTrue();

    Livewire::test(RentOutConfiguration::class)
        ->assertSet('appointment_slot_scope', 'global')
        ->set('appointment_slot_scope', 'sideways')
        ->call('save')
        ->assertHasErrors(['appointment_slot_scope' => 'in']);

    expect(App\Services\PropertyAppointment\SlotService::slotsAreGlobal())->toBeTrue();
});

it('edits the handover terms sample that Load Sample fills a booking with', function (): void {
    $component = Livewire::test(RentOutConfiguration::class)
        ->assertSee('Handover Terms Sample')
        ->assertSee('4 clauses');

    $component->call('addHandoverSampleClause');
    $newKey = array_key_last($component->get('handover_sample')['clauses']);

    $component
        ->set("handover_sample.clauses.{$newKey}.title_en", 'Access Cards')
        ->set("handover_sample.clauses.{$newKey}.body_en", '<p>Two access cards are handed over.</p>')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('5 clauses');

    $sample = App\Support\RentOutHandoverTerms::sample();
    expect($sample['clauses'])->toHaveCount(5);
    expect($sample['clauses'][4]['title_en'])->toBe('Access Cards');

    $firstKey = array_key_first($component->get('handover_sample')['clauses']);
    $component->call('removeHandoverSampleClause', $firstKey)
        ->call('save')
        ->assertSee('4 clauses');

    expect(App\Support\RentOutHandoverTerms::sample()['clauses'][0]['title_en'])->toBe('Electrical Appliances & Electronics');

    $component->call('restoreShippedHandoverSample')->call('save');
    expect(App\Support\RentOutHandoverTerms::sample()['clauses'][0]['title_en'])->toBe('Furniture');
});
