<x-app-layout>
    <div class="content__header content__boxed overlapping">
        <div class="content__wrap">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('student::index') }}">Students</a></li>
                    <li class="breadcrumb-item active" aria-current="page">Pre-orders</li>
                </ol>
            </nav>
            <h1 class="page-title mb-0 mt-2">Pre-orders</h1>
            <p class="lead">Every meal served on a paid pre-order, by day and student — download the client summary as Excel or PDF</p>
        </div>
    </div>
    <div class="content__boxed">
        <div class="content__wrap">
            @livewire('report.student.pre-order-report')
        </div>
    </div>
</x-app-layout>
