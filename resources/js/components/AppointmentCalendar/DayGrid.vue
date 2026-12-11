<template>
    <div ref="scroller" class="sax-scroll">
        <div v-if="!columns.length" class="sax-empty">
            <i class="fa fa-users"></i>
            <b>No staff to show</b>
            <span>Add employees to this branch, or clear the staff filter.</span>
        </div>
        <div v-else class="sax-grid" :style="{ '--n': columns.length, '--hours': hours.end - hours.start }">
            <div class="sax-hrow">
                <div class="sax-corner"><i class="fa fa-clock-o"></i></div>
                <div v-for="column in columns" :key="column.id" class="sax-sh">
                    <span class="sax-av" :style="{ '--c': staffColour(column.id) }">{{ initials(column.name) }}</span>
                    <div class="sax-who">
                        <div class="sax-nm" :title="column.name">{{ column.name }}</div>
                        <div v-if="column.role" class="sax-rl">{{ column.role }}</div>
                        <div class="sax-mt">
                            <span>{{ stats[column.id].count }} {{ stats[column.id].count === 1 ? 'appt' : 'appts' }}</span>
                            <span v-if="stats[column.id].minutes">· {{ span(stats[column.id].minutes) }}</span>
                        </div>
                        <div class="sax-mix">
                            <i v-for="part in stats[column.id].mix" :key="part.key" :class="part.key" :style="{ flex: part.count }"></i>
                        </div>
                    </div>
                </div>
            </div>

            <div class="sax-brow">
                <div class="sax-gut">
                    <span v-for="hour in hourList" :key="hour" :style="{ top: `calc(${hour - hours.start} * var(--hpx))` }">{{ pad(hour) }}:00</span>
                </div>
                <div v-for="column in columns" :key="column.id" class="sax-col">
                    <button
                        v-for="block in blocks[column.id] ?? []"
                        :key="block.key"
                        type="button"
                        class="sax-ev"
                        :class="[block.status, block.size]"
                        :style="block.style"
                        :title="`${block.customer} — ${block.services}`"
                        @click="$emit('open', block.id)"
                    >
                        <span class="t">{{ block.time }}</span>
                        <span class="c">{{ block.customer }}</span>
                        <span class="s">{{ block.services }}</span>
                        <span v-if="block.size === ''" class="sax-pill" :class="block.status">{{ block.label }}</span>
                    </button>
                </div>
                <template v-if="showNow">
                    <div class="sax-now" :style="{ top: nowTop }"></div>
                    <span class="sax-nowtag" :style="{ top: nowTop }">{{ hm(nowMinutes) }}</span>
                </template>
            </div>
        </div>
        <div v-if="columns.length && !appointments.length" class="sax-quiet">No bookings on this day</div>
    </div>
</template>

<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { appointmentDate, hm, initials, layoutLanes, lengthOf, minutesOf, pad, RELEASED, span, staffColour, STATUS } from './calendar.js'

const props = defineProps({
    columns: { type: Array, required: true },
    appointments: { type: Array, required: true },
    allAppointments: { type: Array, required: true },
    date: { type: String, required: true },
    today: { type: String, required: true },
    hours: { type: Object, required: true },
    nowMinutes: { type: Number, required: true },
})
defineEmits(['open'])

const scroller = ref(null)
const isToday = computed(() => props.date === props.today)
const hourList = computed(() => Array.from({ length: props.hours.end - props.hours.start }, (_, i) => props.hours.start + i))
const showNow = computed(() => isToday.value && props.nowMinutes >= props.hours.start * 60 && props.nowMinutes <= props.hours.end * 60)
const nowTop = computed(() => `calc(${(props.nowMinutes - props.hours.start * 60) / 60} * var(--hpx))`)

/** Start and end minutes of an appointment on the shown day. */
const windowOf = (appointment) => {
    const from = appointmentDate(appointment) < props.date ? props.hours.start * 60 : minutesOf(appointment.start)
    return { from, to: Math.min(props.hours.end * 60, minutesOf(appointment.start) + lengthOf(appointment)) }
}

/** Bookings per staff column, laid out side by side where they overlap. */
const blocks = computed(() => {
    const byColumn = {}
    props.appointments.forEach((appointment) => {
        const perEmployee = new Map()
        appointment.items.forEach((item) => {
            if (!perEmployee.has(item.employee_id)) perEmployee.set(item.employee_id, [])
            perEmployee.get(item.employee_id).push(item.name)
        })
        const { from, to } = windowOf(appointment)
        const status = STATUS[appointment.status] ?? STATUS.pending
        perEmployee.forEach((services, employeeId) => {
            ;(byColumn[employeeId] ??= []).push({
                key: `${appointment.id}-${employeeId}`,
                id: appointment.id,
                from,
                to,
                status: status.key,
                label: status.label,
                time: `${hm(from)} – ${hm(minutesOf(appointment.start) + lengthOf(appointment))}`,
                customer: appointment.customer.name || 'Walk-in',
                services: services.join(' · '),
            })
        })
    })
    Object.keys(byColumn).forEach((columnId) => {
        byColumn[columnId] = layoutLanes(byColumn[columnId]).map((block) => {
            const minutes = block.to - block.from
            return {
                ...block,
                size: minutes <= 30 ? 'xs' : minutes < 90 ? 'sm' : '',
                style: {
                    top: `calc(${(block.from - props.hours.start * 60) / 60} * var(--hpx) + 2px)`,
                    height: `calc(${minutes / 60} * var(--hpx) - 4px)`,
                    left: `calc(${(block.lane / block.lanes) * 100}% + 4px)`,
                    width: `calc(${100 / block.lanes}% - 8px)`,
                },
            }
        })
    })
    return byColumn
})

/** Header numbers per staff member: bookings that still hold their time today. */
const stats = computed(() => {
    const result = {}
    props.columns.forEach((column) => (result[column.id] = { count: 0, minutes: 0, parts: { fn: 0, cf: 0, bk: 0 } }))
    props.allAppointments
        .filter((appointment) => !RELEASED.includes(appointment.status))
        .forEach((appointment) => {
            const key = STATUS[appointment.status]?.key ?? 'bk'
            new Set(appointment.items.map((item) => item.employee_id)).forEach((employeeId) => {
                const row = result[employeeId]
                if (!row) return
                row.count += 1
                row.minutes += lengthOf(appointment)
                row.parts[key] += 1
            })
        })
    Object.values(result).forEach((row) => {
        row.mix = ['fn', 'cf', 'bk'].filter((key) => row.parts[key]).map((key) => ({ key, count: row.parts[key] }))
    })
    return result
})

/** Scroll the day so the current time (or the first booking) is in view. */
function scrollToFocus() {
    const element = scroller.value
    if (!element) return
    const hourPx = parseFloat(getComputedStyle(element).getPropertyValue('--hpx')) || 64
    const first = props.appointments.length ? Math.min(...props.appointments.map((a) => windowOf(a).from)) : 9 * 60
    const focus = isToday.value ? Math.max(props.hours.start * 60, props.nowMinutes - 90) : first - 30
    element.scrollTop = Math.max(0, ((focus - props.hours.start * 60) / 60) * hourPx)
}

/** Re-focus once per shown day, when its bookings arrive, not on every later change. */
let focusedDate = null
watch(
    () => [props.date, props.appointments],
    () => {
        if (focusedDate === props.date || (!props.appointments.length && props.date !== props.today)) return
        focusedDate = props.date
        nextTick(scrollToFocus)
    }
)
onMounted(() => {
    focusedDate = props.date
    nextTick(scrollToFocus)
})
</script>
