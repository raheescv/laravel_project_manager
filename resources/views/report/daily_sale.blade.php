<x-app-layout>
    <div class="content__header content__boxed overlapping">
        <div class="content__wrap">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li>
                    <li class="breadcrumb-item" aria-current="page">Report</li>
                    <li class="breadcrumb-item active" aria-current="page">Daily Sale</li>
                </ol>
            </nav>
            <h1 class="page-title mb-0 mt-2">Daily Sale Report</h1>
            <p class="lead">
                Sales, item quantity and mode of payment for each user or branch
            </p>
        </div>
    </div>
    <div class="content__boxed">
        <div class="content__wrap">
            @livewire('report.sale.daily-sale-report')
        </div>
    </div>
</x-app-layout>
