<?php

use App\Enums\RentOut\GuidelineSignatory;
use App\Enums\RentOut\HandoverGuideline;
use App\Livewire\RentOut\Guideline\KeyItems;
use App\Livewire\RentOut\Guideline\Sign;
use App\Livewire\RentOut\Tabs\ChecklistTab;
use App\Livewire\Settings\RentOutConfiguration;
use App\Livewire\Settings\RentOutGuidelines;
use App\Models\Account;
use App\Models\Property;
use App\Models\PropertyBuilding;
use App\Models\PropertyGroup;
use App\Models\PropertyType;
use App\Models\RentOut;
use App\Models\RentOutGuidelineSignature;
use App\Support\RentOutHandoverGuidelines;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/**
 * The fixed hand-over documents (Building Rules, Key Handover Form): worded once in
 * Settings, opened from a sale's Checklist tab and signed by the owner at the end.
 * A signature freezes the wording it was given against.
 */
const GUIDELINE_PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

beforeEach(function (): void {
    Storage::fake('public');

    $this->world = PosWorld::create();
    $this->user = $this->world->user;
    foreach (['rent out checklist.print', 'rent out checklist.edit'] as $permission) {
        $this->user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
    }
    $this->actingAs($this->user);

    $this->sale = guidelineBooking($this->world, 'lease');
});

function guidelineBooking(PosWorld $world, string $agreementType): RentOut
{
    $tenantId = $world->tenant->id;
    $group = PropertyGroup::firstOrCreate(['tenant_id' => $tenantId, 'name' => 'Marina']);
    $building = PropertyBuilding::firstOrCreate(['tenant_id' => $tenantId, 'name' => 'Tower A'], ['branch_id' => $world->branch->id, 'property_group_id' => $group->id]);
    $type = PropertyType::firstOrCreate(['tenant_id' => $tenantId, 'name' => 'Apartment']);
    $property = Property::create([
        'tenant_id' => $tenantId, 'branch_id' => $world->branch->id, 'property_group_id' => $group->id,
        'property_building_id' => $building->id, 'property_type_id' => $type->id, 'number' => uniqid('U'),
    ]);
    $owner = Account::create([
        'tenant_id' => $tenantId, 'account_type' => 'asset', 'name' => 'Leena Varghese '.uniqid(),
        'mobile' => '55512345', 'email' => 'leena@example.com', 'id_no' => '28435612345',
    ]);

    return RentOut::create([
        'tenant_id' => $tenantId, 'branch_id' => $world->branch->id, 'account_id' => $owner->id,
        'property_id' => $property->id, 'property_building_id' => $building->id, 'property_type_id' => $type->id,
        'property_group_id' => $group->id, 'agreement_type' => $agreementType, 'status' => 'booked',
        'start_date' => now()->toDateString(), 'end_date' => now()->addYear()->toDateString(),
        'created_by' => $world->user->id,
    ]);
}

function saveBuildingRulesSample(): array
{
    return RentOutHandoverGuidelines::save(HandoverGuideline::BuildingRules, RentOutHandoverGuidelines::shippedSample(HandoverGuideline::BuildingRules));
}

it('keeps plain text, drops empty clauses and refuses foreign image paths', function (): void {
    $content = RentOutHandoverGuidelines::normalize([
        'title_en' => '<b>Building Rules</b>',
        'header_image' => '../../.env',
        'footer_image' => 'rent_out_guidelines/footer.png',
        'clauses' => [
            ['title_en' => 'Balcony use', 'body_en' => "Line one\r\nLine two<script>x()</script>"],
            ['title_en' => '  ', 'body_ar' => ''],
        ],
    ]);

    expect($content['title_en'])->toBe('Building Rules')
        ->and($content['header_image'])->toBe('')
        ->and($content['footer_image'])->toBe('rent_out_guidelines/footer.png')
        ->and($content['clauses'])->toHaveCount(1)
        ->and($content['clauses'][0]['body_en'])->toBe("Line one\nLine twox()");
});

it('ships the building rules sample as 22 points in seven sections', function (): void {
    saveBuildingRulesSample();

    $print = RentOutHandoverGuidelines::forPrint($this->sale->fresh(), HandoverGuideline::BuildingRules);

    expect(collect($print['sections'])->sum(fn ($section) => count($section['clauses'])))->toBe(22)
        ->and($print['sections'])->toHaveCount(7)
        ->and($print['sections'][0]['title_en'])->toBe('')
        ->and($print['sections'][1]['title_en'])->toBe('Safety & balcony protection')
        ->and($print['sections'][1]['clauses'][0]['no'])->toBe('03')
        ->and($print['sections'][6]['clauses'][0]['no'])->toBe('22')
        ->and($print['cover']['owner_name'])->toStartWith('Leena Varghese')
        ->and($print['cover']['id_no'])->toBe('28435612345');

    expect(RentOutHandoverGuidelines::hasSample(HandoverGuideline::KeyHandoverForm))->toBeTrue();
});

it('lets the owner sign and keeps the signed wording when settings change later', function (): void {
    saveBuildingRulesSample();

    Livewire::test(Sign::class, ['rentOutId' => $this->sale->id, 'document' => 'building_rules'])
        ->set('signature', GUIDELINE_PNG)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('property::rent_out::guideline::sign', [$this->sale->id, 'building_rules']));

    $signature = RentOutGuidelineSignature::where('rent_out_id', $this->sale->id)->sole();
    expect($signature->document)->toBe(HandoverGuideline::BuildingRules)
        ->and($signature->signed_by)->toBe($this->user->id)
        ->and($signature->content['clauses'])->toHaveCount(22);
    Storage::disk('public')->assertExists($signature->signature_path);

    RentOutHandoverGuidelines::save(HandoverGuideline::BuildingRules, ['clauses' => [['title_en' => 'Revised rule']]]);

    $print = RentOutHandoverGuidelines::forPrint($this->sale->fresh(), HandoverGuideline::BuildingRules);
    expect($print['sections'][0]['clauses'][0]['title_en'])->toBe('Purpose and application');
});

it('clears the owner signature so the document can be signed again', function (): void {
    saveBuildingRulesSample();
    Livewire::test(Sign::class, ['rentOutId' => $this->sale->id, 'document' => 'building_rules'])
        ->set('signature', GUIDELINE_PNG)
        ->call('save');
    $path = RentOutGuidelineSignature::sole()->signature_path;

    Livewire::test(Sign::class, ['rentOutId' => $this->sale->id, 'document' => 'building_rules', 'signatureUrl' => '/storage/'.$path])
        ->assertSee('Clear signature')
        ->call('clear')
        ->assertRedirect();

    expect(RentOutGuidelineSignature::count())->toBe(0);
    Storage::disk('public')->assertMissing($path);
});

it('refuses to sign a document that is not set up', function (): void {
    RentOutHandoverGuidelines::save(HandoverGuideline::KeyHandoverForm, []);

    Livewire::test(Sign::class, ['rentOutId' => $this->sale->id, 'document' => 'key_handover_form'])
        ->set('signature', GUIDELINE_PNG)
        ->call('save')
        ->assertHasErrors('signature');

    expect(RentOutGuidelineSignature::count())->toBe(0);
});

it('needs the checklist edit permission to sign', function (): void {
    saveBuildingRulesSample();
    $this->user->revokePermissionTo('rent out checklist.edit');

    Livewire::test(Sign::class, ['rentOutId' => $this->sale->id, 'document' => 'building_rules'])
        ->set('signature', GUIDELINE_PNG)
        ->call('save')
        ->assertForbidden();
});

it('shows the document with a signature pad on the sign page', function (): void {
    saveBuildingRulesSample();

    $this->get($this->world->url(route('property::rent_out::guideline::sign', [$this->sale->id, 'building_rules'], false)))
        ->assertSuccessful()
        ->assertSee('Zero tolerance for falling objects')
        ->assertSee('حظر إلقاء الأجسام')
        ->assertSee('Awaiting owner signature')
        ->assertSee('Sign &amp; Submit', false);
});

it('has no guideline documents on a rental', function (): void {
    saveBuildingRulesSample();
    $rental = guidelineBooking($this->world, 'rental');

    $this->get($this->world->url(route('property::rent_out::guideline::sign', [$rental->id, 'building_rules'], false)))->assertNotFound();
    $this->get($this->world->url(route('print::rentout::guideline', [$rental->id, 'building_rules'], false)))->assertNotFound();
});

it('renders the PDF markup with the owner signature and cover details', function (): void {
    saveBuildingRulesSample();
    Livewire::test(Sign::class, ['rentOutId' => $this->sale->id, 'document' => 'building_rules'])
        ->set('signature', GUIDELINE_PNG)
        ->call('save');
    $sale = $this->sale->fresh(['account', 'property', 'building', 'guidelineSignatures']);
    $print = RentOutHandoverGuidelines::forPrint($sale, HandoverGuideline::BuildingRules);

    $html = view('print.rentout.guideline', [
        ...$print,
        'interactive' => false,
        'headerImage' => null,
        'footerImage' => null,
        'hasPageHeader' => false,
        'companyLogo' => null,
        'signatureSrc' => RentOutHandoverGuidelines::imageDataUri($print['signature']->signature_path),
    ])->render();

    expect($html)
        ->toContain('Governance and amendments')
        ->toContain('28435612345')
        ->toContain('data:image/png;base64,')
        ->toContain('Signed digitally');
});

it('puts a button per document on a sale checklist tab', function (): void {
    Livewire::test(ChecklistTab::class, ['rentOutId' => $this->sale->id])
        ->assertSee('Building Rules')
        ->assertSee(route('property::rent_out::guideline::sign', [$this->sale->id, 'building_rules']))
        ->assertSee('Key Handover Form')
        ->assertSee(route('property::rent_out::guideline::sign', [$this->sale->id, 'key_handover_form']));

    // A document emptied in Settings is withdrawn: its button stays, greyed out.
    RentOutHandoverGuidelines::save(HandoverGuideline::KeyHandoverForm, []);

    Livewire::test(ChecklistTab::class, ['rentOutId' => $this->sale->id])
        ->assertSee('Key Handover Form')
        ->assertDontSee(route('property::rent_out::guideline::sign', [$this->sale->id, 'key_handover_form']));
});

it('loads the sample, uploads artwork and saves from settings', function (): void {
    Livewire::test(RentOutGuidelines::class)
        ->assertSet('saved', false)
        ->call('loadSample')
        ->set('headerFile', UploadedFile::fake()->image('header.png', 2480, 610))
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('saved', true);

    $stored = RentOutHandoverGuidelines::stored(HandoverGuideline::BuildingRules);
    expect($stored['clauses'])->toHaveCount(22)
        ->and($stored['header_image'])->toStartWith('rent_out_guidelines/');
    Storage::disk('public')->assertExists($stored['header_image']);
    expect(RentOutHandoverGuidelines::imageHeightMm($stored['header_image']))->toBe(51.7);
});

it('reorders, highlights and lists key cards on the key handover form separately', function (): void {
    $component = Livewire::test(RentOutGuidelines::class)
        ->call('switchDocument', 'key_handover_form')
        ->assertSee('Key cards')
        ->assertSee('Highlight')
        ->assertSee('Header artwork');

    expect($component->get('form')['clauses'])->toHaveCount(5);

    $last = array_key_last($component->get('form')['clauses']);
    $component->set("form.clauses.{$last}.title_en", 'Closing')
        ->set("form.clauses.{$last}.highlight", true)
        ->call('moveClause', $last, -1)
        ->call('addItem');
    $item = array_key_last($component->get('form')['items']);
    $component->set("form.items.{$item}.item_en", 'Parking remote')
        ->set("form.items.{$item}.item_ar", 'جهاز التحكم بالموقف')
        ->call('save')
        ->assertHasNoErrors();

    $stored = RentOutHandoverGuidelines::stored(HandoverGuideline::KeyHandoverForm);
    expect(array_column($stored['clauses'], 'title_en'))->toBe(['Receipt of keys', 'Security and authorized use', 'Loss and replacement', 'Closing', 'Building rules and soft handover'])
        ->and($stored['clauses'][3]['highlight'])->toBeTrue()
        ->and(array_column($stored['items'], 'item_en'))->toBe(['Apartment key card', 'Parking remote'])
        ->and(RentOutHandoverGuidelines::isSaved(HandoverGuideline::BuildingRules))->toBeFalse();
});

it('uses the shipped sheet and artwork until the tenant saves its own copy', function (): void {
    $content = RentOutHandoverGuidelines::stored(HandoverGuideline::BuildingRules);

    expect(RentOutHandoverGuidelines::isSaved(HandoverGuideline::BuildingRules))->toBeFalse()
        ->and(RentOutHandoverGuidelines::isReady(HandoverGuideline::BuildingRules))->toBeTrue()
        ->and($content['clauses'])->toHaveCount(22)
        ->and($content['header_image'])->toBe('rent_out_guidelines/sample/building-rules-header.png')
        ->and(RentOutHandoverGuidelines::imageHeightMm($content['footer_image']))->toBe(22.9);
    Storage::disk('public')->assertExists($content['header_image']);

    Livewire::test(ChecklistTab::class, ['rentOutId' => $this->sale->id])
        ->assertSee(route('property::rent_out::guideline::sign', [$this->sale->id, 'building_rules']));

    // Saving an emptied document withdraws it.
    RentOutHandoverGuidelines::save(HandoverGuideline::BuildingRules, []);
    expect(RentOutHandoverGuidelines::isReady(HandoverGuideline::BuildingRules))->toBeFalse();
});

it('is edited from a section of Rent Out Settings', function (): void {
    Livewire::test(RentOutConfiguration::class)
        ->assertSee('Handover Guidelines')
        ->assertSee('Building Rules')
        ->assertSeeLivewire(RentOutGuidelines::class);

    $this->user->revokePermissionTo('rent out checklist.edit');

    Livewire::test(RentOutConfiguration::class)
        ->assertDontSeeLivewire(RentOutGuidelines::class);
});

it('takes the handover representative and the owner signatures on the key form', function (): void {
    Livewire::test(Sign::class, ['rentOutId' => $this->sale->id, 'document' => 'key_handover_form', 'role' => 'representative'])
        ->set('signature', GUIDELINE_PNG)
        ->call('save')
        ->assertHasNoErrors();
    Livewire::test(Sign::class, ['rentOutId' => $this->sale->id, 'document' => 'key_handover_form', 'role' => 'owner'])
        ->set('signature', GUIDELINE_PNG)
        ->call('save')
        ->assertHasNoErrors();

    $signatures = RentOutGuidelineSignature::where('rent_out_id', $this->sale->id)->get()->keyBy(fn ($row) => $row->role->value);
    expect($signatures)->toHaveCount(2)
        ->and($signatures['representative']->signer_name)->toBe($this->user->name)
        ->and($signatures['owner']->signer_name)->toStartWith('Leena Varghese');

    $print = RentOutHandoverGuidelines::forPrint($this->sale->fresh(), HandoverGuideline::KeyHandoverForm);
    expect($print['signatures']['representative']?->id)->toBe($signatures['representative']->id)
        ->and($print['signature']?->id)->toBe($signatures['owner']->id);
});

it('has only the owner sign the building rules', function (): void {
    Livewire::test(Sign::class, ['rentOutId' => $this->sale->id, 'document' => 'building_rules', 'role' => 'representative'])
        ->set('signature', GUIDELINE_PNG)
        ->call('save')
        ->assertHasErrors('signature');

    expect(RentOutGuidelineSignature::count())->toBe(0);
});

it('records the key cards on the booking and freezes them when the owner signs', function (): void {
    $component = Livewire::test(KeyItems::class, ['rentOutId' => $this->sale->id]);
    $first = array_key_first($component->get('items'));
    expect($component->get('items')[$first]['item_en'])->toBe('Apartment key card');

    $component->set("items.{$first}.qty", '2')
        ->set("items.{$first}.reference", 'AC-1506-01, AC-1506-02')
        ->assertSet('dirty', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('dirty', false);

    expect($this->sale->fresh()->key_handover['items'][0])->toMatchArray(['qty' => '2', 'reference' => 'AC-1506-01, AC-1506-02']);

    Livewire::test(Sign::class, ['rentOutId' => $this->sale->id, 'document' => 'key_handover_form'])
        ->set('signature', GUIDELINE_PNG)
        ->call('save');
    RentOutHandoverGuidelines::saveKeyItems($this->sale->fresh(), [['item_en' => 'Changed later', 'qty' => '9']]);

    $print = RentOutHandoverGuidelines::forPrint($this->sale->fresh(), HandoverGuideline::KeyHandoverForm);
    expect($print['cover']['key_items'][0]['reference'])->toBe('AC-1506-01, AC-1506-02');
});

it('rejects a negative key card quantity', function (): void {
    $component = Livewire::test(KeyItems::class, ['rentOutId' => $this->sale->id]);
    $first = array_key_first($component->get('items'));

    $component->set("items.{$first}.qty", '-1')
        ->call('save')
        ->assertHasErrors("items.{$first}.qty");
});

it('renders the key handover form with property details, key cards and both signatures', function (): void {
    $this->sale->property->update(['kahramaa' => 'KM-77881', 'btu_number' => 'BTU-4410']);
    RentOutHandoverGuidelines::saveKeyItems($this->sale, [['item_en' => 'Apartment key card', 'item_ar' => 'بطاقة دخول الوحدة', 'qty' => '2', 'reference' => 'AC-1506']]);
    Livewire::test(Sign::class, ['rentOutId' => $this->sale->id, 'document' => 'key_handover_form', 'role' => 'representative'])
        ->set('signature', GUIDELINE_PNG)
        ->call('save');

    $sale = $this->sale->fresh(['account', 'property', 'building', 'group', 'type', 'guidelineSignatures']);
    $print = RentOutHandoverGuidelines::forPrint($sale, HandoverGuideline::KeyHandoverForm);
    $html = view('print.rentout.guideline', [
        ...$print,
        'interactive' => false,
        'headerImage' => null,
        'footerImage' => null,
        'hasPageHeader' => true,
        'companyLogo' => null,
        'signatureSrc' => null,
        'signatureSrcs' => ['representative' => GUIDELINE_PNG, 'owner' => null],
    ])->render();

    expect($html)
        ->toContain('Key Handover Form')
        ->toContain('Owner &amp; unit information')
        ->toContain('Tower A')
        ->toContain('Marina')
        ->toContain('Apartment')
        ->toContain('KM-77881')
        ->toContain('BTU-4410')
        ->toContain('AC-1506')
        ->toContain('<strong>QAR 300 per lost key or access card</strong>')
        ->toContain('is-hl')
        ->toContain(GuidelineSignatory::Representative->label())
        ->toContain($this->user->name)
        ->toContain(GUIDELINE_PNG);
});

it('opens the key form sign page with the key cards table and two pads', function (): void {
    $this->get($this->world->url(route('property::rent_out::guideline::sign', [$this->sale->id, 'key_handover_form'], false)))
        ->assertSuccessful()
        ->assertSee('Key Handover Form')
        ->assertSee('Save key cards')
        ->assertSee('Handover representative signs in the box')
        ->assertSee('Owner / Recipient signs in the box');
});

it('gives the key handover form its own header and footer artwork', function (): void {
    $keyForm = RentOutHandoverGuidelines::stored(HandoverGuideline::KeyHandoverForm);
    $rules = RentOutHandoverGuidelines::stored(HandoverGuideline::BuildingRules);

    expect(HandoverGuideline::KeyHandoverForm->label())->toBe('Key Handover Form')
        ->and(HandoverGuideline::KeyHandoverForm->value)->toBe('key_handover_form')
        ->and($keyForm['header_image'])->toBe('rent_out_guidelines/sample/key-handover-header.png')
        ->and($keyForm['footer_image'])->toBe('rent_out_guidelines/sample/key-handover-footer.png')
        ->and($keyForm['header_image'])->not->toBe($rules['header_image']);
    Storage::disk('public')->assertExists([$keyForm['header_image'], $keyForm['footer_image']]);

    $this->get($this->world->url(route('property::rent_out::guideline::sign', [$this->sale->id, 'key_handover_form'], false)))
        ->assertSuccessful()
        ->assertSee('key-handover-header.png')
        ->assertSee('key-handover-footer.png')
        ->assertDontSee('<table class="kf-band">', false);
});

it('redirects old owner_guidelines links to the key handover form', function (): void {
    $this->get($this->world->url(route('property::rent_out::guideline::sign', [$this->sale->id, 'owner_guidelines'], false)))
        ->assertRedirect(route('property::rent_out::guideline::sign', [$this->sale->id, 'key_handover_form']));
    $this->get($this->world->url(route('print::rentout::guideline', [$this->sale->id, 'owner_guidelines'], false)))
        ->assertRedirect(route('print::rentout::guideline', [$this->sale->id, 'key_handover_form']));
});
