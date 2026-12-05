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
    case OwnerGuidelines = 'owner_guidelines';

    public function label(): string
    {
        return match ($this) {
            self::BuildingRules => 'Building Rules',
            self::OwnerGuidelines => 'Owner Guidelines',
        };
    }

    /** Font Awesome 4.3 icon. */
    public function icon(): string
    {
        return match ($this) {
            self::BuildingRules => 'fa-building-o',
            self::OwnerGuidelines => 'fa-book',
        };
    }

    /**
     * How the document is laid out: Building Rules is a bilingual booklet of
     * numbered rules; Owner Guidelines is the one-unit Key Handover Form, with
     * the property details, the key cards handed over and two signatures.
     */
    public function layout(): string
    {
        return match ($this) {
            self::BuildingRules => 'booklet',
            self::OwnerGuidelines => 'key_form',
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
