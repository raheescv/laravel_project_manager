<?php

namespace App\Actions\RentOut\Guideline;

use App\Enums\RentOut\GuidelineSignatory;
use App\Enums\RentOut\HandoverGuideline;
use App\Models\RentOut;
use App\Models\RentOutGuidelineSignature;
use App\Models\User;
use App\Support\RentOutHandoverGuidelines;
use Illuminate\Support\Facades\Storage;

/**
 * A signatory (the owner, or on the key form the handover representative) signs a
 * hand-over guideline document. The row keeps a copy of the wording and the cover
 * exactly as signed, so a later edit in Settings never changes what was signed.
 */
class SignAction
{
    /** @return array{success: bool, message: string, data?: RentOutGuidelineSignature} */
    public function execute(int $rentOutId, HandoverGuideline $document, string $signature, ?int $userId, GuidelineSignatory $role = GuidelineSignatory::Owner): array
    {
        try {
            $rentOut = RentOut::with(['account', 'property', 'building', 'group', 'type', 'guidelineSignatures'])->findOrFail($rentOutId);

            if (! RentOutHandoverGuidelines::appliesTo($rentOut)) {
                throw new \RuntimeException('Hand-over guidelines are signed on a sale only.');
            }

            $content = RentOutHandoverGuidelines::stored($document);
            if ($content['clauses'] === []) {
                throw new \RuntimeException($document->label().' have not been set up yet — add them in Settings → Rent Out Settings → Handover Guidelines.');
            }

            if (! in_array($role, $document->signatories(), true)) {
                throw new \RuntimeException($document->label().' is not signed by the '.strtolower($role->label()).'.');
            }

            if (! preg_match('#^data:image/png;base64,([A-Za-z0-9+/= ]+)$#', $signature, $matches)) {
                throw new \RuntimeException('The signature could not be read — please sign again.');
            }

            $previous = RentOutHandoverGuidelines::signatureFor($rentOut, $document, $role);

            $path = "rent-out-checklists/{$rentOut->id}/guidelines/{$document->value}_{$role->value}_".time().'.png';
            Storage::disk('public')->put($path, base64_decode(str_replace(' ', '+', $matches[1])));

            $cover = RentOutHandoverGuidelines::cover($rentOut, $document);
            $signerName = $role === GuidelineSignatory::Owner ? $cover['owner_name'] : User::find($userId)?->name;

            $row = RentOutGuidelineSignature::updateOrCreate(
                ['rent_out_id' => $rentOut->id, 'document' => $document->value, 'role' => $role->value],
                [
                    'tenant_id' => $rentOut->tenant_id,
                    'signer_name' => $signerName ?: null,
                    'signature_path' => $path,
                    'content' => $content,
                    'cover' => $cover,
                    'signed_by' => $userId,
                    'signed_at' => now(),
                ]
            );

            if ($previous && $previous->signature_path !== $path) {
                Storage::disk('public')->delete($previous->signature_path);
            }

            return ['success' => true, 'message' => $document->label().' signed by the '.strtolower($role->label()).'.', 'data' => $row];
        } catch (\Throwable $th) {
            return ['success' => false, 'message' => $th->getMessage()];
        }
    }
}
