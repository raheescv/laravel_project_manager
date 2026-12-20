<template>
    <div ref="scroller" class="sax-scroll">
        <div class="sax-grid is-week" :style="{ '--n': 7, '--hours': hours.end - hours.start }">
            <div class="sax-hrow">
                <div class="sax-corner"><i class="fa fa-clock-o"></i></div>
                <button
                    v-for="day in days"
                    :key="day"
                    type="button"
                    class="sax-dh"
                    :class="{ today: day === today, 'drop-no': refused[day], 'drop-on': movesTo(day) }"
                    title="Open this day"
                    @click="$emit('pick-day', day)"
                >
                    <small>{{ dayLabel(day, { weekday: 'short' }) }}</small>
                    <b>{{ Number(day.slice(8, 10)) }}</b>
                    <em :class="{ shut: closedLabel(day) }">{{ perDay[day].length ? `${perDay[day].length} booked` : closedLabel(day) || '—' }}</em>
                </button>
            </div>

            <div class="sax-brow">
                <div class="sax-gut">
                    <span v-for="hour in hourList" :key="hour" :style="{ top: `calc(${hour - hours.start} * var(--hpx))` }">{{ hourLabel(hour) }}</span>
                </div>
                <div
                    v-for="day in days"
                    :key="day"
                    class="sax-col"
                    :class="{ today: day === today, 'drop-no': refused[day], 'drop-on': movesTo(day) }"
                    :data-column="day"
                >
                    <div
                        v-for="band in bands[day]"
                        :key="`${band.kind}-${band.from}`"
                        class="sax-off"
                        :class="[band.kind, { tall: band.to - band.from >= 45 }]"
                        :style="{ top: lineAt(band.from), height: `calc(${(band.to - band.from) / 60} * var(--hpx))` }"
                        :title="`${band.label} · ${fromTo(band.from, band.to)}`"
                    >
                        <span>{{ band.label }}</span>
                    </div>
                    <template v-if="dropsOn(day)">
                        <div class="sax-drop" :class="{ no: drag.reason }" :style="{ top: topOf(drag.from), height: drag.block.style.height }"></div>
                        <span class="sax-drop-tag" :class="{ no: drag.reason }" :style="{ top: topOf(drag.from) }">{{ drag.reason || dropLabel(day) }}</span>
                    </template>
                    <button
                        v-for="block in perDay[day]"
                        :key="block.id"
                        type="button"
                        class="sax-ev"
                        :class="[block.status, block.size, { elapsing: !!fillOf(day, block), movable: block.movable, dragging: isDragged(block) }]"
                        :style="isDragged(block) ? { ...block.style, transform: `translate(${drag.x}px, ${drag.y}px)` } : { ...block.style, ...fillOf(day, block) }"
                        :title="blockTitle(block, 'Drag to another day or time')"
                        @pointerdown="start($event, block)"
                        @dragstart.prevent
                        @click="wasDragged() || $emit('open', block.id)"
                    >
                        <span class="t">{{ isDragged(block) ? fromTo(drag.from, drag.to) : block.time }}</span>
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
import { computed, ref } from 'vue'
import { ACTIVE, appointmentDate, blockTitle, dayLabel, elapsedFill, fromTo, hourLabel, initials, layoutLanes, lengthOf, minutesOf, offStretches, salonHours, staffColour, STATUS } from './calendar.js'
import { useBookingDrag } from './useBookingDrag.js'

const props = defineProps({
    days: { type: Array, required: true },
    appointments: { type: Array, required: true },
    hours: { type: Object, required: true },
    today: { type: String, required: true },
    nowMinutes: { type: Number, required: true },
    /** Whether bookings may be dragged to another day or time. */
    movable: { type: Boolean, default: false },
    /** (block, day, from) => why the booking cannot start on that day at that minute, or ''. */
    whyNotOn: { type: Function, default: () => '' },
    /** The salon's days by date ({ open, close, holiday }). */
    salonDays: { type: Object, default: () => ({}) },
    /** Each employee's day by date, as on the day grid. */
    duty: { type: Object, default: () => ({}) },
    /** With one employee picked in the staff filter: shade their duty, not only the salon's hours. */
    onlyStaff: { type: Number, default: null },
})
const emit = defineEmits(['open', 'pick-day', 'move'])

const scroller = ref(null)
const { drag, start, wasDragged } = useBookingDrag({
    scroller,
    hours: () => props.hours,
    keyOf: String,
    whyNotTo: (...move) => props.whyNotOn(...move),
    onDrop: (block, day, from) => emit('move', { block, day, from }),
})
const isDragged = (block) => drag.value?.block.key === block.key
const dropsOn = (day) => !!drag.value?.changed && drag.value.over === day
const movesTo = (day) => dropsOn(day) && !drag.value.reason
const topOf = (minutes) => `calc(${(minutes - props.hours.start * 60) / 60} * var(--hpx) + 2px)`
/** On today's column, the part of a booking the current time has already passed. */
const fillOf = (day, block) => (day === props.today ? elapsedFill(block, props.nowMinutes) : null)

/** "Move to Tue 22", "16:30 – 17:30", or "Tue 22 · 16:30 – 17:30" when both change. */
function dropLabel(day) {
    const { block, from, to } = drag.value
    const name = dayLabel(day, { weekday: 'short', day: 'numeric' })
    if (from === block.from) return `Move to ${name}`
    return day === block.column ? fromTo(from, to) : `${name} · ${fromTo(from, to)}`
}

/** While a booking is dragged: the days it cannot start on at the time it is held at. */
const draggedBlock = computed(() => drag.value?.block ?? null)
const draggedFrom = computed(() => drag.value?.from ?? null)
const refused = computed(() => (draggedBlock.value ? Object.fromEntries(props.days.map((day) => [day, !!props.whyNotOn(draggedBlock.value, day, draggedFrom.value)])) : {}))

const lineAt = (minutes) => `calc(${(minutes - props.hours.start * 60) / 60} * var(--hpx))`

/** Per day, the dark stretches: the salon closed, or the one shown employee off duty. */
const bands = computed(() =>
    Object.fromEntries(
        props.days.map((day) => [day, offStretches(props.salonDays[day], props.onlyStaff ? props.duty[props.onlyStaff]?.[day] : undefined, props.hours.start * 60, props.hours.end * 60)])
    )
)

/** "Closed", a holiday's name, or the one shown employee's day off; '' on a working day. */
function closedLabel(day) {
    if (!props.salonDays[day]) return ''
    if (!salonHours(props.salonDays[day])) return props.salonDays[day].holiday || 'Closed'
    const state = props.onlyStaff ? props.duty[props.onlyStaff]?.[day] : null
    return state && state.kind !== 'on' ? state.label : ''
}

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
        const to = from + lengthOf(appointment)
        const staff = new Map()
        appointment.items.forEach((item) => staff.set(item.employee_id, { id: item.employee_id, name: item.employee || 'Staff' }))
        const status = STATUS[appointment.status] ?? STATUS.pending
        result[day].push({
            key: appointment.id,
            id: appointment.id,
            appointment,
            column: day,
            movable: props.movable && ACTIVE.includes(appointment.status),
            from,
            to,
            status: status.key,
            time: fromTo(from, to),
            customer: appointment.customer.name || 'Walk-in',
            services: appointment.items.map((item) => item.name).join(' · '),
            notes: (appointment.notes ?? '').trim(),
            staff: [...staff.values()].slice(0, 3),
        })
    })
    Object.keys(result).forEach((day) => {
        const shown = result[day].map((block) => ({ block, from: block.from, to: Math.min(props.hours.end * 60, Math.max(block.to, block.from + 20)) }))
        result[day] = layoutLanes(shown).map(({ block, from, to, lane, lanes }) => {
            const minutes = to - from
            return {
                ...block,
                size: minutes <= 30 ? 'xs' : 'sm',
                style: {
                    top: topOf(block.from),
                    height: `calc(${minutes / 60} * var(--hpx) - 4px)`,
                    left: `calc(${(lane / lanes) * 100}% + 3px)`,
                    width: `calc(${100 / lanes}% - 6px)`,
                },
            }
        })
    })
    return result
})
</script>
