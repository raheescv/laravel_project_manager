<x-app-layout>
    <div class="content__header content__boxed overlapping">
        <div class="content__wrap">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('kitchen-production::index') }}">Kitchen Production</a></li>
                    <li class="breadcrumb-item active" aria-current="page">View</li>
                </ol>
            </nav>
            <h1 class="page-title mb-0 mt-2">Kitchen Production</h1>
            <p class="lead">Production entry details</p>
        </div>
    </div>
    <div class="content__boxed">
        <div class="content__wrap">
            @livewire('kitchen-production.view', ['table_id' => $id])
        </div>
    </div>
</x-app-layout>
