<?php

namespace App\Livewire\Settings;

use App\Models\Account;
use App\Models\Configuration;
use App\Models\DocumentType;
use App\Models\RentOut;
use App\Services\PropertyAppointment\SlotService;
use App\Support\RentOutChecklistNotes;
use App\Support\RentOutHandoverTerms;
use App\Support\RentOutPrintSettings;
use App\Support\TenantCache;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithFileUploads;

class RentOutConfiguration extends Component
{
    use WithFileUploads;

    // Bond Paper / Letterhead Mode
    public $reservation_bond_paper_mode;

    public $reservation_logo_height;

    public $reservation_footer_height;

    // Bond Paper / Letterhead Mode for the Broker Agreement PDF only
    public $broker_bond_paper_mode;

    public $broker_logo_height;

    public $broker_footer_height;

    /** @var list<array{heading_en: string, heading_ar: string, text_en: string, text_ar: string}> */
    public array $broker_clauses = [];

    // Default charge pre-filled on a utility Connect service request for an occupied unit
    public $service_request_connect_amount;

    // Logo Uploads (temporary files)
    public $rental_reservation_logo_file;

    public $lease_reservation_logo_file;

    public $lease_residential_logo_file;

    public $rental_residential_logo_file;

    public $rent_out_agreement_footer_file;

    public $rent_out_agreement_images_files = [];

    public $lpo_header_image_file;

    // Existing uploaded paths (for preview)
    public $existing_rental_reservation_logo;

    public $existing_lease_reservation_logo;

    public $existing_lease_residential_logo;

    public $existing_rental_residential_logo;

    public $existing_rent_out_agreement_footer;

    public $existing_rent_out_agreement_images = [];

    public $existing_lpo_header_image;

    public $clear_agreement_images = false;

    // Mandatory documents (default required checklist for new rent-out / lease bookings)
    public array $mandatory_document_types = [];

    // Account heads offered as the Category on the rent-out Services tab
    public array $service_categories = [];

    // Handover checklist print headings + declarations, per agreement type / phase
    public array $checklist_notes = [];

    /**
     * Starter clauses offered by "Load Sample" on a booking's Checklist → Handover
     * Terms tab. Clauses are keyed by a throwaway id, not listed: their bodies use
     * the wire:ignore'd rich-text editor, which must stay bound to the same clause
     * when one above it is removed.
     *
     * @var array{heading_en: string, heading_ar: string, clauses: array<string, array{title_en: string, title_ar: string, body_en: string, body_ar: string}>}
     */
    public array $handover_sample = ['heading_en' => '', 'heading_ar' => '', 'clauses' => []];

    // Agreement wording, lessor details and colours, keyed by configuration key
    public array $print_settings = [];

    // Appointment slots held per employee (individual) or once for everyone (global)
    public string $appointment_slot_scope = SlotService::SLOT_SCOPE_INDIVIDUAL;

    // How long one appointment slot runs, in minutes
    public $appointment_slot_minutes;

    private array $configKeys = [
        'reservation_bond_paper_mode',
        'reservation_logo_height',
        'reservation_footer_height',
        'broker_bond_paper_mode',
        'broker_logo_height',
        'broker_footer_height',
        'service_request_connect_amount',
    ];

    private array $logoKeys = [
        'rental_reservation_logo_file' => 'rental_reservation_logo',
        'lease_reservation_logo_file' => 'lease_reservation_logo',
        'lease_residential_logo_file' => 'lease_residential_logo',
        'rental_residential_logo_file' => 'residential_lease_logo',
        'rent_out_agreement_footer_file' => 'rent_out_agreement_logo_footer',
        'lpo_header_image_file' => 'lpo_header_image',
    ];

    public function mount()
    {
        foreach ($this->configKeys as $key) {
            $this->{$key} = Configuration::where('key', $key)->value('value');
        }

        // Set defaults
        $this->reservation_logo_height = $this->reservation_logo_height ?: 80;
        $this->reservation_footer_height = $this->reservation_footer_height ?: 30;
        $this->reservation_bond_paper_mode = $this->reservation_bond_paper_mode ?: 'no';
        $this->broker_logo_height = $this->broker_logo_height ?: 80;
        $this->broker_footer_height = $this->broker_footer_height ?: 50;
        $this->broker_bond_paper_mode = $this->broker_bond_paper_mode ?: 'no';
        $this->broker_clauses = RentOutPrintSettings::brokerClauses();

        // Load existing logo paths
        $this->existing_rental_reservation_logo = Configuration::where('key', 'rental_reservation_logo')->value('value');
        $this->existing_lease_reservation_logo = Configuration::where('key', 'lease_reservation_logo')->value('value');
        $this->existing_lease_residential_logo = Configuration::where('key', 'lease_residential_logo')->value('value');
        $this->existing_rental_residential_logo = Configuration::where('key', 'residential_lease_logo')->value('value');
        $this->existing_rent_out_agreement_footer = Configuration::where('key', 'rent_out_agreement_logo_footer')->value('value');
        $this->existing_lpo_header_image = Configuration::where('key', 'lpo_header_image')->value('value');

        $imagesJson = Configuration::where('key', 'rent_out_agreement_images')->value('value');
        $this->existing_rent_out_agreement_images = $imagesJson ? (json_decode($imagesJson, true) ?: []) : [];

        // Load mandatory document types
        $storedMandatory = Configuration::where('key', RentOut::MANDATORY_DOCUMENTS_CONFIG_KEY)->value('value');
        $this->mandatory_document_types = collect(explode(',', (string) $storedMandatory))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->values()
            ->toArray();

        $this->service_categories = RentOut::serviceCategoryIds();

        // Load checklist print headings / declarations
        $this->checklist_notes = RentOutChecklistNotes::all();

        $this->fillHandoverSample(RentOutHandoverTerms::sample());

        $this->print_settings = RentOutPrintSettings::stored();

        $this->appointment_slot_scope = SlotService::slotScope();
        $this->appointment_slot_minutes = SlotService::slotLengthMinutes();
    }

    public function applyColorPreset(int $index): void
    {
        $preset = RentOutPrintSettings::colorPresets()[$index] ?? null;
        if (! $preset) {
            return;
        }

        $this->print_settings[RentOutPrintSettings::PRIMARY_COLOR_KEY] = $preset['primary'];
        $this->print_settings[RentOutPrintSettings::SECONDARY_COLOR_KEY] = $preset['secondary'];
    }

    /** Restore one agreement type's heading + declaration to the shipped default. */
    public function resetChecklistNote(string $type): void
    {
        $defaults = RentOutChecklistNotes::defaults();
        if (! isset($defaults[$type])) {
            return;
        }

        $this->checklist_notes[$type] = $defaults[$type];

        // The declaration editor is wire:ignore'd, so it has to be told to re-read.
        $this->dispatch('rich-text:refresh', model: "checklist_notes.{$type}.declaration");
    }

    public function save()
    {
        // TODO(C7): review save authz — writes app Configuration; tab gated by 'rent out.view' in settings/index.blade. Candidate: 'configuration.settings' or 'rent out.edit' (ambiguous, not gated to avoid deny-all).
        $this->validate([
            'rental_reservation_logo_file' => 'nullable|image|max:2048',
            'lease_reservation_logo_file' => 'nullable|image|max:2048',
            'lease_residential_logo_file' => 'nullable|image|max:2048',
            'rental_residential_logo_file' => 'nullable|image|max:2048',
            'rent_out_agreement_footer_file' => 'nullable|image|max:2048',
            'rent_out_agreement_images_files.*' => 'nullable|image|max:2048',
            'lpo_header_image_file' => 'nullable|image|max:2048',
            'print_settings.'.RentOutPrintSettings::PRIMARY_COLOR_KEY => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'print_settings.'.RentOutPrintSettings::SECONDARY_COLOR_KEY => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'print_settings.lessor_email' => 'nullable|email|max:255',
            'print_settings.*' => 'nullable|string|max:2000',
            'appointment_slot_scope' => 'required|in:'.SlotService::SLOT_SCOPE_INDIVIDUAL.','.SlotService::SLOT_SCOPE_GLOBAL,
            'appointment_slot_minutes' => 'required|integer|min:15|max:720',
            'service_request_connect_amount' => 'nullable|numeric|min:0',
            'broker_bond_paper_mode' => 'required|in:yes,no',
            'broker_logo_height' => 'nullable|integer|min:0|max:400',
            'broker_footer_height' => 'nullable|integer|min:0|max:300',
            'broker_clauses' => 'array|max:30',
            'broker_clauses.*.heading_en' => 'nullable|string|max:255',
            'broker_clauses.*.heading_ar' => 'nullable|string|max:255',
            'broker_clauses.*.text_en' => 'nullable|string|max:3000',
            'broker_clauses.*.text_ar' => 'nullable|string|max:3000',
            'handover_sample.heading_en' => 'nullable|string|max:255',
            'handover_sample.heading_ar' => 'nullable|string|max:255',
            'handover_sample.clauses' => 'array|max:30',
            'handover_sample.clauses.*.title_en' => 'nullable|string|max:255',
            'handover_sample.clauses.*.title_ar' => 'nullable|string|max:255',
            'handover_sample.clauses.*.body_en' => 'nullable|string|max:20000',
            'handover_sample.clauses.*.body_ar' => 'nullable|string|max:20000',
        ], [
            'print_settings.*.regex' => 'Enter a colour as #RRGGBB, e.g. #1b7bbc.',
            'print_settings.lessor_email.email' => 'Enter a valid lessor email address.',
            'appointment_slot_minutes.required' => 'Set how long one appointment slot runs.',
            'appointment_slot_minutes.min' => 'A slot must be at least 15 minutes.',
            'appointment_slot_minutes.max' => 'A slot can be at most 12 hours (720 minutes).',
            'handover_sample.clauses.max' => 'The handover terms sample can hold at most 30 clauses.',
            'handover_sample.clauses.*.*.max' => 'A handover terms sample clause is too long.',
        ]);

        // Save text config keys
        foreach ($this->configKeys as $key) {
            Configuration::updateOrCreate(['key' => $key], ['value' => $this->{$key}]);
        }

        // Save mandatory document types
        $mandatory = collect($this->mandatory_document_types)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->implode(',');
        Configuration::updateOrCreate(
            ['key' => RentOut::MANDATORY_DOCUMENTS_CONFIG_KEY],
            ['value' => $mandatory]
        );

        Configuration::updateOrCreate(
            ['key' => RentOut::SERVICE_CATEGORIES_CONFIG_KEY],
            ['value' => collect($this->service_categories)->map(fn ($id) => (int) $id)->filter()->unique()->implode(',')]
        );

        Configuration::updateOrCreate(['key' => SlotService::SLOT_SCOPE_KEY], ['value' => $this->appointment_slot_scope]);
        Configuration::updateOrCreate(['key' => SlotService::SLOT_MINUTES_KEY], ['value' => (string) (int) $this->appointment_slot_minutes]);
        TenantCache::forget(SlotService::SLOT_MINUTES_KEY);

        foreach (RentOutPrintSettings::keys() as $key) {
            Configuration::updateOrCreate(['key' => $key], ['value' => trim((string) ($this->print_settings[$key] ?? ''))]);
        }

        RentOutPrintSettings::saveBrokerClauses($this->broker_clauses);
        $this->broker_clauses = RentOutPrintSettings::brokerClauses();

        // Save checklist print headings / declarations (blanks fall back to defaults)
        RentOutChecklistNotes::save($this->checklist_notes);
        $this->checklist_notes = RentOutChecklistNotes::all();

        // Re-read so the editors show the sanitised, blank-clauses-dropped sample.
        $this->fillHandoverSample(RentOutHandoverTerms::saveSample([
            ...$this->handover_sample,
            'clauses' => array_values($this->handover_sample['clauses']),
        ]));
        $this->dispatch('rich-text:refresh');

        // Save logo uploads
        foreach ($this->logoKeys as $property => $configKey) {
            if ($this->{$property}) {
                $path = $this->{$property}->store('rent_out_logos', 'public');
                Configuration::updateOrCreate(['key' => $configKey], ['value' => $path]);
            }
        }

        // Handle agreement images
        if ($this->clear_agreement_images) {
            Configuration::updateOrCreate(['key' => 'rent_out_agreement_images'], ['value' => json_encode([])]);
            $this->existing_rent_out_agreement_images = [];
            $this->clear_agreement_images = false;
        }

        if (! empty($this->rent_out_agreement_images_files)) {
            $images = [];
            foreach ($this->rent_out_agreement_images_files as $file) {
                $images[] = $file->store('rent_out_logos', 'public');
            }
            Configuration::updateOrCreate(['key' => 'rent_out_agreement_images'], ['value' => json_encode($images)]);
            $this->existing_rent_out_agreement_images = $images;
        }

        // Refresh existing logo previews
        $this->existing_rental_reservation_logo = Configuration::where('key', 'rental_reservation_logo')->value('value');
        $this->existing_lease_reservation_logo = Configuration::where('key', 'lease_reservation_logo')->value('value');
        $this->existing_lease_residential_logo = Configuration::where('key', 'lease_residential_logo')->value('value');
        $this->existing_rental_residential_logo = Configuration::where('key', 'residential_lease_logo')->value('value');
        $this->existing_rent_out_agreement_footer = Configuration::where('key', 'rent_out_agreement_logo_footer')->value('value');
        $this->existing_lpo_header_image = Configuration::where('key', 'lpo_header_image')->value('value');

        // Reset file inputs
        $this->reset([
            'rental_reservation_logo_file',
            'lease_reservation_logo_file',
            'lease_residential_logo_file',
            'rental_residential_logo_file',
            'rent_out_agreement_footer_file',
            'rent_out_agreement_images_files',
            'lpo_header_image_file',
        ]);

        $this->dispatch('success', message: 'Rent Out configuration saved successfully.');
        Artisan::call('optimize:clear');
    }

    public function addHandoverSampleClause(): void
    {
        $this->handover_sample['clauses']['c'.Str::random(12)] = RentOutHandoverTerms::emptyClause();
    }

    public function removeHandoverSampleClause(string $key): void
    {
        unset($this->handover_sample['clauses'][$key]);
    }

    /** Replace the form with the sample shipped with the app — nothing is stored until Save. */
    public function restoreShippedHandoverSample(): void
    {
        $this->fillHandoverSample(RentOutHandoverTerms::shippedSample());
        $this->dispatch('rich-text:refresh');
    }

    public function addBrokerClause(): void
    {
        $this->broker_clauses[] = ['heading_en' => '', 'heading_ar' => '', 'text_en' => '', 'text_ar' => ''];
    }

    public function removeBrokerClause(int $index): void
    {
        unset($this->broker_clauses[$index]);
        $this->broker_clauses = array_values($this->broker_clauses);
    }

    public function moveBrokerClause(int $index, int $direction): void
    {
        $target = $index + $direction;
        if (! isset($this->broker_clauses[$index], $this->broker_clauses[$target])) {
            return;
        }

        [$this->broker_clauses[$index], $this->broker_clauses[$target]] = [$this->broker_clauses[$target], $this->broker_clauses[$index]];
    }

    /** @param  array{heading_en: string, heading_ar: string, clauses: list<array<string, string>>}  $terms */
    private function fillHandoverSample(array $terms): void
    {
        $clauses = [];
        foreach ($terms['clauses'] as $clause) {
            $clauses['c'.Str::random(12)] = $clause;
        }

        $this->handover_sample = [
            'heading_en' => $terms['heading_en'],
            'heading_ar' => $terms['heading_ar'],
            'clauses' => $clauses,
        ];
    }

    public function render()
    {
        return view('livewire.settings.rent-out-configuration', [
            'documentTypes' => DocumentType::orderBy('name')->pluck('name', 'id'),
            'serviceHeadOptions' => Account::query()
                ->where(fn ($query) => $query->where('account_type', 'income')->orWhereIn('id', $this->service_categories))
                ->orderBy('name')
                ->pluck('name', 'id'),
            'checklistTokens' => RentOutChecklistNotes::tokenHelp(),
            'checklistDefaults' => RentOutChecklistNotes::defaults(),
            'printTextDefaults' => RentOutPrintSettings::textDefaults(),
            'lessorFields' => RentOutPrintSettings::lessorKeys(),
            'brokerFields' => RentOutPrintSettings::brokerKeys(),
            'colorPresets' => RentOutPrintSettings::colorPresets(),
        ]);
    }
}
