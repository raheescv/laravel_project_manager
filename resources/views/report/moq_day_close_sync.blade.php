<x-app-layout>
    <div class="content__header content__boxed overlapping">
        <div class="content__wrap">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li>
                    <li class="breadcrumb-item">Report</li>
                    <li class="breadcrumb-item active" aria-current="page">MOQ Day Close Sync</li>
                </ol>
            </nav>
            <h1 class="page-title mb-0 mt-2">MOQ Day Close Sync Report</h1>
            <p class="lead">
                Revenue sent to MOQ for each business day, with MOQ's response.
            </p>
        </div>
    </div>
    <div class="content__boxed">
        <div class="content__wrap">
            @livewire('report.moq-day-close-sync-report')
        </div>
    </div>
</x-app-layout>
