<?php

namespace App\Enums\RentOut;

/** Who signs a hand-over guideline document (see HandoverGuideline::signatories()). */
enum GuidelineSignatory: string
{
    case Representative = 'representative';
    case Owner = 'owner';

    public function label(): string
    {
        return match ($this) {
            self::Representative => 'Handover representative',
            self::Owner => 'Owner / Recipient',
        };
    }

    public function labelAr(): string
    {
        return match ($this) {
            self::Representative => 'ممثل فريق التسليم',
            self::Owner => 'المالك / المستلم',
        };
    }
}
