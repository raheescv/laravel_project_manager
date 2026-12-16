<template>
    <div class="sax-scroll sax-agenda">
        <div class="sax-hello">
            <div>
                <h2>{{ greeting }}, {{ firstName }}</h2>
                <p>
                    {{ held.length }} {{ held.length === 1 ? 'appointment' : 'appointments' }} {{ date === today ? 'today' : 'on ' + dayLabel(date, { weekday: 'long', day: 'numeric', month: 'short' }) }}
                    <template v-if="bookedMinutes"> · {{ span(bookedMinutes) }} booked</template>
                </p>
            </div>
            <span class="sax-privacy"><i class="fa fa-eye-slash"></i>Customer phone numbers are hidden in your view</span>
        </div>

        <div class="sax-tiles">
            <div class="sax-tile"><small>Total</small><b>{{ held.length }}</b></div>
            <div class="sax-tile bk"><small>Booked</small><b>{{ tally.bk }}</b></div>
            <div class="sax-tile cf"><small>Confirmed</small><b>{{ tally.cf }}</b></div>
            <div class="sax-tile fn"><small>Finished</small><b>{{ tally.fn }}</b></div>
        </div>

        <div v-if="!rows.length" class="sax-empty">
            <i class="fa fa-calendar"></i>
            <b>No appointments</b>
            <span>Nothing booked for you on this day.</span>
        </div>

        <div v-for="row in rows" :key="row.id" class="sax-tl" :class="[row.status, { live: row.live }]" @click="$emit('open', row.id)">
            <div class="tm">
                <b>{{ row.time }}</b><span>{{ span(row.minutes) }}</span>
            </div>
            <div class="rail"><span class="dot"></span></div>
            <div class="tc">
                <div v-if="row.live" class="sax-live">In the chair now</div>
                <div class="tc-h">
                    <div>
                        <div class="c">{{ row.customer }}</div>
                        <div class="hid"><i class="fa fa-lock"></i>Contact hidden</div>
                    </div>
                    <span class="sax-pill" :class="row.status">{{ row.label }}</span>
                </div>
                <ul class="svl">
                    <li v-for="item in row.items" :key="item.id">
                        <i class="fa fa-scissors"></i><span>{{ item.name }}</span><em>{{ row.items.length > 1 ? `${timeRange(item)} · ` : '' }}{{ item.minutes }} min</em>
                    </li>
                </ul>
                <div class="tc-f">
                    <span><i class="fa fa-clock-o"></i> {{ row.range }}</span>
                    <button
                        v-if="can.edit && row.next"
                        type="button"
                        class="sax-mini"
                        :class="row.next.key"
                        @click.stop="$emit('status', { id: row.id, status: row.next.status })"
                    >
                        <i class="fa" :class="row.next.icon"></i>{{ row.next.label }}
                    </button>
                    <span v-else-if="row.status === 'fn'" class="sax-pill fn">Done</span>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { pageConfig } from './api.js'
import { clock, dayLabel, fromTo, lengthOf, minutesOf, RELEASED, span, STATUS, timeRange } from './calendar.js'

const props = defineProps({
    viewer: { type: Object, required: true },
    date: { type: String, required: true },
    appointments: { type: Array, required: true },
    allAppointments: { type: Array, required: true },
    nowMinutes: { type: Number, required: true },
    can: { type: Object, required: true },
})
defineEmits(['open', 'status'])

const today = pageConfig.today
const NEXT = {
    pending: { status: 'confirmed', key: 'cf', label: 'Confirm', icon: 'fa-check' },
    confirmed: { status: 'completed', key: 'fn', label: 'Finish', icon: 'fa-flag-checkered' },
}

const firstName = computed(() => props.viewer.name.split(' ')[0])
const greeting = computed(() => (props.nowMinutes < 12 * 60 ? 'Good morning' : props.nowMinutes < 17 * 60 ? 'Good afternoon' : 'Good evening'))
const held = computed(() => props.allAppointments.filter((a) => !RELEASED.includes(a.status)))
const bookedMinutes = computed(() => held.value.reduce((sum, a) => sum + lengthOf(a), 0))
const tally = computed(() => {
    const result = { bk: 0, cf: 0, fn: 0 }
    held.value.forEach((a) => (result[STATUS[a.status].key] += 1))
    return result
})

const rows = computed(() =>
    props.appointments.map((appointment) => {
        const from = minutesOf(appointment.start)
        const minutes = lengthOf(appointment)
        const status = STATUS[appointment.status] ?? STATUS.pending
        return {
            id: appointment.id,
            time: clock(from),
            range: fromTo(from, from + minutes),
            minutes,
            status: status.key,
            label: status.label,
            customer: appointment.customer.name || 'Walk-in',
            items: appointment.items,
            next: NEXT[appointment.status] ?? null,
            live: props.date === today && props.nowMinutes >= from && props.nowMinutes < from + minutes && !RELEASED.includes(appointment.status),
        }
    })
)
</script>
