{{-- Salon appointment calendar: a Vue app (resources/js/appointment-calendar.js) fed by the config below.
     The Livewire booking modal stays on the page for full edits (the calendar's "Edit" button opens it). --}}
<x-app-layout>
    <div class="content__boxed">
        <div class="content__wrap pt-3 pb-3">
            <div id="appointment-calendar-app" data-config='@json($config)'></div>
        </div>
    </div>

    @can('appointment.edit')
        <x-appointment.booking-modal />
        <x-account.customer-modal />
    @else
        @can('appointment.create')
            <x-account.customer-modal />
        @endcan
    @endcan

    @push('scripts')
        @can('appointment.edit')
            <x-select.employeeSelect />
            <x-select.customerSelect />
            <x-select.productSelect />
        @endcan
        @vite('resources/js/appointment-calendar.js')
    @endpush
</x-app-layout>
