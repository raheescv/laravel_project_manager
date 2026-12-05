<?php

namespace App\Livewire\RentOut\Guideline;

use App\Actions\RentOut\Guideline\ClearSignatureAction;
use App\Actions\RentOut\Guideline\SignAction;
use App\Enums\RentOut\GuidelineSignatory;
use App\Enums\RentOut\HandoverGuideline;
use Livewire\Component;

/**
 * One signatory's pad at the end of a hand-over guideline document on the sign
 * page (property::rent_out::guideline::sign) — the owner, or on the key form also
 * the handover representative.
 */
class Sign extends Component
{
    public $signature;

    public int $rentOutId;

    public string $document;

    public string $role = 'owner';

    public ?string $signatureUrl = null;

    public function mount(int $rentOutId, string $document, ?string $signatureUrl = null, string $role = 'owner'): void
    {
        $this->rentOutId = $rentOutId;
        $this->document = HandoverGuideline::from($document)->value;
        $this->role = GuidelineSignatory::from($role)->value;
        $this->signatureUrl = $signatureUrl;
    }

    public function save()
    {
        abort_unless(auth()->user()?->can('rent out checklist.edit'), 403);
        $this->validate(['signature' => 'required|string'], ['signature.required' => 'Please sign in the box first.']);

        $response = (new SignAction())->execute($this->rentOutId, HandoverGuideline::from($this->document), $this->signature, auth()->id(), GuidelineSignatory::from($this->role));
        if (! $response['success']) {
            $this->addError('signature', $response['message']);

            return;
        }

        return redirect($this->pageUrl());
    }

    public function clear()
    {
        abort_unless(auth()->user()?->can('rent out checklist.edit'), 403);

        $response = (new ClearSignatureAction())->execute($this->rentOutId, HandoverGuideline::from($this->document), GuidelineSignatory::from($this->role));
        if (! $response['success']) {
            $this->addError('signature', $response['message']);

            return;
        }

        return redirect($this->pageUrl());
    }

    public function render()
    {
        return view('livewire.rent-out.guideline.sign');
    }

    private function pageUrl(): string
    {
        return route('property::rent_out::guideline::sign', [$this->rentOutId, $this->document]);
    }
}
