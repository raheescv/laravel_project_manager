<x-app-layout>
    <div class="content__header content__boxed overlapping">
        <div class="content__wrap">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('users::employee::index') }}">Employee</a></li>
                    <li class="breadcrumb-item active" aria-current="page">Service Staff</li>
                </ol>
            </nav>
            <h1 class="page-title mb-0 mt-2">Service Staff</h1>
            <p class="lead">
                Which employees do the services of each main category
            </p>
        </div>
    </div>
    <div class="content__boxed">
        <div class="content__wrap">
            <div class="card mb-3">
                @livewire('user.service-staff.table')
            </div>
        </div>
    </div>
</x-app-layout>
