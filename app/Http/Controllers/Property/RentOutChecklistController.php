<?php

namespace App\Http\Controllers\Property;

use App\Enums\RentOut\HandoverGuideline;
use App\Http\Controllers\Controller;
use App\Models\RentOut;
use App\Services\CompanyLogoResolver;
use App\Support\RentOutHandoverGuidelines;

class RentOutChecklistController extends Controller
{
    public function print($id)
    {
        $rentOut = RentOut::with([
            'account',
            'group',
            'building',
            'property',
            'type',
            'checklistLines.item',
            'checklistSignatures',
            'fixtureAreas.entries',
            'facilityCoordinator',
            'leasingCoordinator',
        ])->findOrFail($id);

        return view('rentout-checklist.print', compact('rentOut'));
    }

    /** A hand-over guideline document on screen, signed by the owner at its end. */
    public function guideline(int $id, string $document)
    {
        if ($document === HandoverGuideline::LEGACY_KEY_HANDOVER_FORM) {
            return redirect()->route('property::rent_out::guideline::sign', [$id, HandoverGuideline::KeyHandoverForm->value], 301);
        }

        $guideline = HandoverGuideline::from($document);
        $rentOut = RentOut::with(['account', 'property', 'building', 'group', 'type', 'guidelineSignatures'])->findOrFail($id);
        abort_unless(RentOutHandoverGuidelines::appliesTo($rentOut), 404);

        $print = RentOutHandoverGuidelines::forPrint($rentOut, $guideline);
        if ($print['content']['clauses'] === []) {
            return redirect()->back()->with('error', $guideline->label().' is not set up yet — add its points in Settings → Rent Out Settings → Handover Guidelines.');
        }

        return view('rentout-checklist.guideline', [
            ...$print,
            'rentOut' => $rentOut,
            'headerImage' => RentOutHandoverGuidelines::imageUrl($print['content']['header_image']),
            'footerImage' => RentOutHandoverGuidelines::imageUrl($print['content']['footer_image']),
            'companyLogo' => CompanyLogoResolver::dataUri(),
            'signatureSrc' => RentOutHandoverGuidelines::imageUrl($print['signature']?->signature_path),
            'signatureSrcs' => array_map(fn ($signature) => RentOutHandoverGuidelines::imageUrl($signature?->signature_path), $print['signatures']),
        ]);
    }
}
