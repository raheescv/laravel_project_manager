@if ($this->canExport)
    <button type="button" class="btn btn-outline-success d-inline-flex align-items-center"
        style="font-size: .7rem; padding: .2rem .5rem; border-radius: 4px;"
        wire:click="export" wire:loading.attr="disabled" wire:target="export" title="Export to Excel">
        <i class="fa fa-file-excel-o me-1" wire:loading.remove wire:target="export"></i>
        <i class="fa fa-spinner fa-spin me-1" wire:loading wire:target="export"></i> Export
    </button>
@endif
