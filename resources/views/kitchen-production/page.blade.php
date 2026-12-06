{{-- Kitchen Production entry: a Vue app (resources/js/kitchen-production.js) fed by the config below. --}}
<x-app-layout>
    <div class="content__boxed">
        <div class="content__wrap pt-3">
            <nav aria-label="breadcrumb" class="mb-2">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Home</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('kitchen-production::index') }}">Kitchen Production</a></li>
                    <li class="breadcrumb-item active" aria-current="page">{{ $id ? 'Edit' : 'New Entry' }}</li>
                </ol>
            </nav>
            <div id="kitchen-production-app" data-config='@json($config)'></div>
        </div>
    </div>
    @push('scripts')
        @vite('resources/js/kitchen-production.js')
    @endpush
</x-app-layout>
