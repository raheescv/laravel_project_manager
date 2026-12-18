<template>
    <div class="sax-scroll">
        <div class="sax-grid is-week" :style="{ '--n': 7, '--hours': hours.end - hours.start }">
            <div class="sax-hrow">
                <div class="sax-corner"><i class="fa fa-clock-o"></i></div>
                <button
                    v-for="day in days"
                    :key="day"
                    type="button"
                    class="sax-dh"
                    :class="{ today: day === today }"
                    title="Open this day"
                    @click="$emit('pick-day', day)"
                >
                    <small>{{ dayLabel(day, { weekday: 'short' }) }}</small>
                    <b>{{ Number(day.slice(8, 10)) }}</b>
                    <em>{{ perDay[day].length ? `${perDay[day].length} booked` : '—' }}</em>
                </button>
            </div>

            <div class="sax-brow">
                <div class="sax-gut">
                    <span v-for="hour in hourList" :key="hour" :style="{ top: `calc(${hour - hours.start} * var(--hpx))` }">{{ hourLabel(hour) }}</span>
                </div>
                <div v-for="day in days" :key="day" class="sax-col" :class="{ today: day === today }">
                    <button
                        v-for="block in perDay[day]"
                        :key="block.id"
                        type="button"
                        class="sax-ev"
                        :class="[block.status, block.size]"
                        :style="block.style"
                        :title="blockTitle(block)"
                        @click="$emit('open', block.id)"
                    >
                        <span class="t">{{ block.time }}</span>
                        <span class="c">{{ block.customer }}</span>
                        <span class="sax-faces">
                            <span v-for="member in block.staff" :key="member.id" class="sax-av xs" :style="{ '--c': staffColour(member.id) }" :title="member.name">{{ initials(member.name) }}</span>
                        </span>
                    </button>
                    <template v-if="day === today && showNow">
                        <div class="sax-now in-col" :style="{ top: nowTop }"></div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { appointmentDate, blockTitle, dayLabel, fromTo, hourLabel, initials, layoutLanes, lengthOf, minutesOf, staffColour, STATUS } from './calendar.js'

const props = defineProps({
    days: { type: Array, required: true },
    appointments: { type: Array, required: true },
    hours: { type: Object, required: true },
    today: { type: String, required: true },
    nowMinutes: { type: Number, required: true },
})
defineEmits(['open', 'pick-day'])

const hourList = computed(() => Array.from({ length: props.hours.end - props.hours.start }, (_, i) => props.hours.start + i))
const showNow = computed(() => props.nowMinutes >= props.hours.start * 60 && props.nowMinutes <= props.hours.end * 60)
const nowTop = computed(() => `calc(${(props.nowMinutes - props.hours.start * 60) / 60} * var(--hpx))`)

/** One block per appointment per day, with the faces of the staff working on it. */
const perDay = computed(() => {
    const result = Object.fromEntries(props.days.map((day) => [day, []]))
    props.appointments.forEach((appointment) => {
        const day = appointmentDate(appointment)
        if (!result[day]) return
        const from = minutesOf(appointment.start)
        const to = Math.min(props.hours.end * 60, from + Math.max(20, lengthOf(appointment)))
        const staff = new Map()
        appointment.items.forEach((item) => staff.set(item.employee_id, { id: item.employee_id, name: item.employee || 'Staff' }))
        const status = STATUS[appointment.status] ?? STATUS.pending
        result[day].push({
            id: appointment.id,
            from,
            to,
            status: status.key,
            time: fromTo(from, from + lengthOf(appointment)),
            customer: appointment.customer.name || 'Walk-in',
            services: appointment.items.map((item) => item.name).join(' · '),
            notes: (appointment.notes ?? '').trim(),
            staff: [...staff.values()].slice(0, 3),
        })
    })
    Object.keys(result).forEach((day) => {
        result[day] = layoutLanes(result[day]).map((block) => {
            const minutes = block.to - block.from
            return {
                ...block,
                size: minutes <= 30 ? 'xs' : 'sm',
                style: {
                    top: `calc(${(block.from - props.hours.start * 60) / 60} * var(--hpx) + 2px)`,
                    height: `calc(${minutes / 60} * var(--hpx) - 4px)`,
                    left: `calc(${(block.lane / block.lanes) * 100}% + 3px)`,
                    width: `calc(${100 / block.lanes}% - 6px)`,
                },
            }
        })
    })
    return result
})
</script>
