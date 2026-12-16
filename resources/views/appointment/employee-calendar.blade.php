{{-- Salon appointment calendar: a Vue app (resources/js/appointment-calendar.js) fed by the config below.
     New bookings, edits and added services all use its booking sheet; "New client" opens the customer modal. --}}
<x-app-layout>
    <div class="content__boxed">
        <div class="content__wrap pt-3 pb-3">
            <div id="appointment-calendar-app" data-config='@json($config)'></div>
        </div>
    </div>

    @canany(['appointment.create', 'appointment.edit'])
        <x-account.customer-modal />
    @endcanany

    @push('scripts')
        @vite('resources/js/appointment-calendar.js')
    @endpush
</x-app-layout>
