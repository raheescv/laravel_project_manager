{{-- Chrome's running footer: printed on every page, styles must be inline. --}}
<div style="box-sizing: border-box; width: 100%; padding: 0 10mm; font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 8px; color: #555; -webkit-print-color-adjust: exact;"><div style="display: flex; justify-content: space-between; padding-top: 4px; border-top: 1px solid #dce8f0;">
    <span>
        Ref: <strong style="color: #1e3a5f;">{{ $rentOut->reference_no ?: '-' }}</strong>
        @if ($rentOut->property?->number)
            &nbsp;&bull;&nbsp; Unit: <strong style="color: #1e3a5f;">{{ $rentOut->property->number }}</strong>
        @endif
        @if ($rentOut->building?->name)
            &nbsp;&bull;&nbsp; {{ $rentOut->building->name }}
        @endif
    </span>
    <span style="color: #999;">Computer generated document &bull; {{ systemDate($generatedAt) }} {{ $generatedAt->format('h:i A') }}</span>
    <span>Page <strong class="pageNumber" style="color: #1e3a5f;"></strong> of <strong class="totalPages" style="color: #1e3a5f;"></strong></span>
</div></div>
