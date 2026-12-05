<?php

namespace App\Actions\RentOut\Guideline;

use App\Enums\RentOut\GuidelineSignatory;
use App\Enums\RentOut\HandoverGuideline;
use App\Models\RentOutGuidelineSignature;
use Illuminate\Support\Facades\Storage;

/**
 * Wipe one signature under a guideline document, image and signed copy together.
 * Without the owner's, the document prints the current wording until signed again.
 */
class ClearSignatureAction
{
    /** @return array{success: bool, message: string} */
    public function execute(int $rentOutId, HandoverGuideline $document, GuidelineSignatory $role = GuidelineSignatory::Owner): array
    {
        try {
            $signature = RentOutGuidelineSignature::query()
                ->where('rent_out_id', $rentOutId)
                ->where('document', $document->value)
                ->where('role', $role->value)
                ->firstOrFail();

            Storage::disk('public')->delete($signature->signature_path);
            $signature->delete();

            return ['success' => true, 'message' => 'Signature cleared'];
        } catch (\Throwable $th) {
            return ['success' => false, 'message' => $th->getMessage()];
        }
    }
}
