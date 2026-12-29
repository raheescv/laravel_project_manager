<x-app-layout>
    <div class="content__header content__boxed overlapping">
        <div class="content__wrap">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li>
                    <li class="breadcrumb-item active" aria-current="page">API Clients</li>
                </ol>
            </nav>
            <h1 class="page-title mb-0 mt-2">API Clients</h1>
            <p class="lead">
                Let an outside website read the units of the projects you choose
            </p>
        </div>
    </div>
    <div class="content__boxed">
        <div class="content__wrap">
            @livewire('settings.api-client.table')
        </div>
    </div>
</x-app-layout>
