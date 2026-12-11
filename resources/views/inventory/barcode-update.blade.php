<x-app-layout>
    @push('head')
        <meta name="branch-id" content="{{ session('branch_id') }}">
        <meta name="selected-inventory-ids" content='@json($selectedInventoryIds ?? [])'>
        <meta name="barcode-prefix" content="{{ $barcodePrefix }}">
    @endpush
    <div class="content__header content__boxed overlapping">
        <div class="content__wrap">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('inventory::index') }}">Inventory</a></li>
                    <li class="breadcrumb-item active" aria-current="page">Barcode Update</li>
                </ol>
            </nav>
            <h1 class="page-title mb-0 mt-2">Barcode Update</h1>
            <p class="lead">
                Give inventory items new barcodes
            </p>
        </div>
    </div>
    <div class="content__boxed">
        <div class="content__wrap">
            <div class="card mb-3 p-1">
                <div id="barcode-update-page"></div>
            </div>
        </div>
    </div>
    @push('scripts')
        @vite('resources/js/inventory-barcode-update.js')
    @endpush
</x-app-layout>
