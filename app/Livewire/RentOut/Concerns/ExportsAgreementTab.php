<?php

namespace App\Livewire\RentOut\Concerns;

use App\Enums\RentOut\AgreementType;
use App\Exports\RentOut\AgreementTabExport;
use App\Models\RentOut;
use Livewire\Attributes\Computed;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Excel download for an agreement management tab. The tab names its file and
 * supplies headings and rows; access follows the agreement's export permission
 * (rent out.export / rent out lease.export), like the Payment and Terms tabs.
 */
trait ExportsAgreementTab
{
    /** Short name used in the file name, e.g. "services". */
    abstract protected function exportSlug(): string;

    /** @return list<string> */
    abstract protected function exportHeadings(): array;

    /** @return list<list<mixed>> */
    abstract protected function exportRows(): array;

    public function export(): BinaryFileResponse
    {
        abort_unless($this->canExport, 403);

        return Excel::download(
            new AgreementTabExport($this->exportHeadings(), $this->exportRows()),
            'agreement-'.$this->rentOutId.'-'.$this->exportSlug().'-'.now()->format('Y-m-d').'.xlsx',
        );
    }

    #[Computed]
    public function canExport(): bool
    {
        $isLease = RentOut::whereKey($this->rentOutId)->value('agreement_type') === AgreementType::Lease;

        return auth()->user()?->can($isLease ? 'rent out lease.export' : 'rent out.export') ?? false;
    }
}
