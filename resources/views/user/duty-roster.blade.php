{{-- Employee → Duty Roster: a Vue app (resources/js/duty-roster.js) fed by the config below.
     A week per page; edits stay a draft until "Save roster". --}}
<x-app-layout>
    <div class="content__boxed">
        <div class="content__wrap pt-3 pb-3">
            <div id="duty-roster-app" data-config='@json($config)'></div>
        </div>
    </div>

    @push('scripts')
        @vite('resources/js/duty-roster.js')
    @endpush
</x-app-layout>
