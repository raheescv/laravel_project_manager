<x-app-layout>
    <div class="content__header content__boxed overlapping">
        <div class="content__wrap">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('settings::index') }}">Settings</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('settings::complaint::index') }}">Complaints</a></li>
                    <li class="breadcrumb-item active" aria-current="page">Advanced Import</li>
                </ol>
            </nav>
            <h1 class="page-title mb-0 mt-2">Complaint Import</h1>
            <p class="lead">
                Bulk import complaint types from Excel or CSV with column mapping, a preview, duplicate handling and automatic category creation.
            </p>
        </div>
    </div>
    <div class="content__boxed">
        <div class="content__wrap">
            @livewire('settings.complaint.import')
        </div>
    </div>
</x-app-layout>
