<?php

namespace App\Enums\RentOut;

/**
 * The fixed documents an owner signs at a sale's hand-over, next to the
 * checklist. Their wording is the same for every booking and is edited in
 * Settings → Rent Out Settings → Handover Guidelines; see App\Support\RentOutHandoverGuidelines.
 */
enum HandoverGuideline: string
{
    case BuildingRules = 'building_rules';
    case KeyHandoverForm = 'key_handover_form';

    /** The Key Handover Form's value before it was renamed; old links to it are redirected. */
    public const LEGACY_KEY_HANDOVER_FORM = 'owner_guidelines';

    /** @return list<string> every value a document URL accepts, the legacy one included */
    public static function routeValues(): array
    {
        return [...array_column(self::cases(), 'value'), self::LEGACY_KEY_HANDOVER_FORM];
    }

    public function label(): string
    {
        return match ($this) {
            self::BuildingRules => 'Building Rules',
            self::KeyHandoverForm => 'Key Handover Form',
        };
    }

    /** Font Awesome 4.3 icon. */
    public function icon(): string
    {
        return match ($this) {
            self::BuildingRules => 'fa-building-o',
            self::KeyHandoverForm => 'fa-key',
        };
    }

    /**
     * How the document is laid out: Building Rules is a bilingual booklet of
     * numbered rules; the Key Handover Form is a one-unit form, with
     * the property details, the key cards handed over and two signatures.
     */
    public function layout(): string
    {
        return match ($this) {
            self::BuildingRules => 'booklet',
            self::KeyHandoverForm => 'key_form',
        };
    }

    public function isKeyForm(): bool
    {
        return $this->layout() === 'key_form';
    }

    /**
     * Who signs it, in print order. The owner's signature completes the document.
     *
     * @return list<GuidelineSignatory>
     */
    public function signatories(): array
    {
        return $this->isKeyForm()
            ? [GuidelineSignatory::Representative, GuidelineSignatory::Owner]
            : [GuidelineSignatory::Owner];
    }

    /** The configurations row holding this document's wording, as JSON. */
    public function configKey(): string
    {
        return 'rent_out_guideline_'.$this->value;
    }

    /** Starter wording shipped with the app, offered by "Load sample" in Settings. */
    public function sampleFile(): string
    {
        return resource_path('data/rent-out-guideline-'.str_replace('_', '-', $this->value).'.sample.json');
    }
}
