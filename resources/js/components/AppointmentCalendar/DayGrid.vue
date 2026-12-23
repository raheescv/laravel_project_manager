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
                <div
                    v-for="column in columns"
                    :key="column.id"
                    class="sax-sh"
                    :class="{ 'drop-no': refused[column.id], 'drop-on': movesTo(column.id), away: !onDuty(column.id) }"
                >
                    <div v-if="menuOffers(column.id).length" class="sax-pop sax-shmenu">
                        <button type="button" class="sax-ibtn sm" :class="{ on: menuFor === column.id }" :title="`Duty for ${column.name}`" :aria-label="`Duty for ${column.name}`" @click.stop="menuFor = menuFor === column.id ? null : column.id">
                            <i class="fa fa-ellipsis-h"></i>
                        </button>
                        <div v-if="menuFor === column.id" class="sax-menu" @click.stop>
                            <div class="sax-menu-h"><b>{{ column.name.split(' ')[0] }} · {{ dayLabel(date, { weekday: 'short', day: 'numeric', month: 'short' }) }}</b></div>
                            <button v-for="offer in menuOffers(column.id)" :key="offer.key" type="button" class="sax-menu-item" :class="offer.tone" @click="choose(offer, column)">
                                <i class="fa" :class="offer.icon"></i>{{ offer.label }}
                            </button>
                        </div>
                    </div>
                    <span class="sax-av" :style="{ '--c': staffColour(column.id) }">{{ initials(column.name) }}</span>
                    <div class="sax-who">
                        <div class="sax-nm" :title="column.name">{{ column.name }}</div>
                        <div v-if="column.role" class="sax-rl">{{ column.role }}</div>
                        <div v-if="dutyLine(column.id)" class="sax-duty" :class="dutyLine(column.id).kind" :title="dutyLine(column.id).title">
                            <i class="fa" :class="dutyLine(column.id).icon"></i>{{ dutyLine(column.id).text }}
                        </div>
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
                    <span v-for="hour in hourList" :key="hour" :style="{ top: `calc(${hour - hours.start} * var(--hpx))` }">{{ hourLabel(hour) }}</span>
                </div>
                <div
                    v-for="column in columns"
                    :key="column.id"
                    class="sax-col"
                    :class="{ 'drop-no': refused[column.id], 'drop-on': movesTo(column.id) }"
                    :data-column="column.id"
                >
                    <div
                        v-for="band in bands[column.id]"
                        :key="`${band.kind}-${band.from}`"
                        class="sax-off"
                        :class="[band.kind, { tall: band.to - band.from >= 45 }]"
                        :style="{ top: lineAt(band.from), height: `calc(${(band.to - band.from) / 60} * var(--hpx))` }"
                        :title="`${band.label} · ${fromTo(band.from, band.to)}`"
                    >
                        <span>{{ band.label }}</span>
                    </div>
                    <template v-if="dropsOn(column.id)">
                        <div v-if="drag.mode === 'move'" class="sax-drop" :class="{ no: drag.reason }" :style="{ top: topOf(drag.from), height: drag.block.style.height }"></div>
                        <span class="sax-drop-tag" :class="{ no: drag.reason, extra: drag.extra }" :style="{ top: topOf(drag.from) }">{{ drag.reason || dropLabel(column) }}</span>
                    </template>
                    <button
                        v-for="block in blocks[column.id] ?? []"
                        :key="block.key"
                        type="button"
                        class="sax-ev"
                        :class="[block.status, isDragged(block) ? draggedSize : block.size, { elapsing: !!fillOf(block), movable: block.movable, dragging: isDragged(block), resizing: isResized(block), refused: isResized(block) && drag.reason, overtime: isResized(block) && drag.extra, noted: block.notes }]"
                        :style="cardStyle(block)"
                        :title="blockTitle(block, 'Drag to another employee or time, or its bottom edge to change when it ends')"
                        @pointerdown="start($event, block)"
                        @dragstart.prevent
                        @click="wasDragged() || $emit('open', block.id)"
                    >
                        <span class="t">{{ isDragged(block) ? fromTo(drag.from, drag.to) : block.time }}</span>
                        <span class="c">{{ block.customer }}</span>
                        <span class="s">{{ block.services }}</span>
                        <span v-if="block.notes && block.size !== 'xs'" class="n"><span>{{ block.notes }}</span></span>
                        <i v-if="block.notes" class="fa fa-comment-o n-i" aria-label="Has a note"></i>
                        <span v-if="(isDragged(block) ? draggedSize : block.size) === ''" class="sax-pill" :class="block.status">{{ block.label }}</span>
                        <span v-if="block.movable" class="sax-grip" title="Drag to change when it ends" @pointerdown.stop="start($event, block, 'resize')"></span>
                    </button>
                </div>
                <template v-if="showNow">
                    <div class="sax-now" :style="{ top: nowTop }"></div>
                    <span class="sax-nowtag" :style="{ top: nowTop }">{{ clock(nowMinutes) }}</span>
                </template>
            </div>
        </div>
        <div v-if="columns.length && !appointments.length" class="sax-quiet">No bookings on this day</div>
    </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { ACTIVE, appointmentDate, blockTitle, clock, dayLabel, elapsedFill, fromTo, hourLabel, initials, lastOf, layoutLanes, lengthOf, minutesOf, offStretches, RELEASED, salonHours, span, staffColour, STATUS, windowOf } from './calendar.js'
import { useBookingDrag } from './useBookingDrag.js'

const props = defineProps({
    columns: { type: Array, required: true },
    appointments: { type: Array, required: true },
    allAppointments: { type: Array, required: true },
    date: { type: String, required: true },
    today: { type: String, required: true },
    hours: { type: Object, required: true },
    nowMinutes: { type: Number, required: true },
    /** Whether bookings may be dragged to another employee or time. */
    movable: { type: Boolean, default: false },
    /** (block, staffId, from) => why the booking cannot go to that employee and start minute, or ''. */
    whyNotTo: { type: Function, default: () => '' },
    /** (block) => why a card stretched to block.to runs into time off (extra hours), or ''. */
    extraOf: { type: Function, default: () => '' },
    /** The salon's day ({ open, close, holiday }), undefined until it is known. */
    salonDay: { type: Object, default: undefined },
    /** Each employee's day by date: { [staffId]: { [date]: { kind, label, from, to, rest, once } } }. */
    duty: { type: Object, default: () => ({}) },
    /** What the column menu may offer: { markOff: bool, url: (date) => roster page, or null }. */
    roster: { type: Object, default: () => ({}) },
})
const emit = defineEmits(['open', 'move', 'resize', 'mark-off', 'off-days'])

const scroller = ref(null)
const { drag, start, wasDragged } = useBookingDrag({
    scroller,
    hours: () => props.hours,
    whyNotTo: (...move) => props.whyNotTo(...move),
    extraOf: (block) => props.extraOf(block),
    onDrop: (block, staffId, from) => emit('move', { block, staffId, from }),
    onResize: (block, to, extra) => emit('resize', { block, to, overtime: !!extra }),
})
const isDragged = (block) => drag.value?.block.key === block.key
const isResized = (block) => isDragged(block) && drag.value.mode === 'resize'

const dropsOn = (columnId) => !!drag.value?.changed && drag.value.over === columnId
const movesTo = (columnId) => dropsOn(columnId) && drag.value.mode === 'move' && !drag.value.reason
const topOf = (minutes) => `calc(${(minutes - props.hours.start * 60) / 60} * var(--hpx) + 2px)`
const heightOf = (minutes) => `calc(${minutes / 60} * var(--hpx) - 4px)`
const sizeOf = (minutes) => (minutes <= 30 ? 'xs' : minutes < 90 ? 'sm' : '')

/** Today, the part of a card the current time has already passed. */
const fillOf = (block) => (isToday.value ? elapsedFill(block, props.nowMinutes) : null)

/** The dragged card follows the pointer, or grows and shrinks with its bottom edge. */
function cardStyle(block) {
    if (!isDragged(block)) return { ...block.style, ...fillOf(block) }
    if (drag.value.mode === 'resize') return { ...block.style, ...fillOf(block), height: heightOf(Math.max(drag.value.to - block.from, SHORTEST_CARD)) }
    return { ...block.style, transform: `translate(${drag.value.x}px, ${drag.value.y}px)` }
}
const draggedSize = computed(() => (drag.value ? sizeOf(Math.max(drag.value.to - drag.value.from, SHORTEST_CARD)) : ''))

/** "Move to Sabina", "16:30 – 17:30", or "Sabina · 16:30 – 17:30" when both change. */
function dropLabel(column) {
    const { block, from, to, mode } = drag.value
    const name = column.name.split(' ')[0]
    if (mode === 'resize') return drag.value.extra ? `Until ${clock(to)} · extra hours` : `Until ${clock(to)}`
    if (from === block.from) return `Move to ${name}`
    return column.id === block.staffId ? fromTo(from, to) : `${name} · ${fromTo(from, to)}`
}

/** While a card is moved: the columns that cannot take it at the time it is held at. */
const draggedBlock = computed(() => (drag.value?.mode === 'move' ? drag.value.block : null))
const draggedFrom = computed(() => drag.value?.from ?? null)
const refused = computed(() =>
    draggedBlock.value ? Object.fromEntries(props.columns.map((column) => [column.id, !!props.whyNotTo(draggedBlock.value, column.id, draggedFrom.value)])) : {}
)

const lineAt = (minutes) => `calc(${(minutes - props.hours.start * 60) / 60} * var(--hpx))`

/** One employee's day as the roster has it, or undefined for someone who is not on it. */
const stateOf = (staffId) => props.duty[staffId]?.[props.date]

/** Whether the employee works at some point of the shown day. */
const onDuty = (staffId) => {
    const state = stateOf(staffId)
    return !props.salonDay || !state || state.kind === 'on'
}

/** Per column, the dark stretches in which nobody can book them: salon closed, off, off duty, on a break. */
const bands = computed(() =>
    Object.fromEntries(props.columns.map((column) => [column.id, offStretches(props.salonDay, stateOf(column.id), props.hours.start * 60, props.hours.end * 60)]))
)

/** Under the name: the shift ("10:00 – 18:00", break in the title), or why they are away. */
function dutyLine(staffId) {
    const state = stateOf(staffId)
    if (!props.salonDay || !state) return null
    if (state.kind !== 'on') return { kind: 'away', icon: state.kind === 'closed' ? 'fa-lock' : 'fa-moon-o', text: state.label, title: state.label }
    const rest = state.rest ? `Break ${fromTo(state.rest[0], state.rest[1])}` : ''
    return { kind: state.once ? 'once' : '', icon: 'fa-clock-o', text: fromTo(state.from, state.to), title: [state.once ? 'Changed for this day' : state.label, rest].filter(Boolean).join(' · ') }
}

/** The column menu: off today (or back on duty), off for several days, and the roster page. */
const menuFor = ref(null)
function menuOffers(staffId) {
    const state = stateOf(staffId)
    const known = !!props.salonDay && !!state
    const offers = []
    if (props.roster.markOff && known && state.kind !== 'closed') {
        offers.push(
            state.kind === 'off' && state.once
                ? { key: 'back', icon: 'fa-sun-o', label: 'Back on duty this day', mark: { off: false } }
                : state.kind === 'on' && { key: 'off', icon: 'fa-moon-o', label: 'Mark off this day', tone: 'warn', mark: { off: true } }
        )
    }
    if (props.roster.markOff && known) offers.push({ key: 'days', icon: 'fa-calendar', label: 'Off for several days…', days: true })
    if (props.roster.url) offers.push({ key: 'roster', icon: 'fa-th', label: 'Open duty roster', href: props.roster.url(props.date) })
    return offers.filter(Boolean)
}
function choose(offer, column) {
    menuFor.value = null
    if (offer.href) window.location.href = offer.href
    else if (offer.days) emit('off-days', column)
    else emit('mark-off', { staffId: column.id, from: props.date, to: props.date, ...offer.mark })
}
const closeMenu = () => (menuFor.value = null)

const isToday = computed(() => props.date === props.today)
const hourList = computed(() => Array.from({ length: props.hours.end - props.hours.start }, (_, i) => props.hours.start + i))
const showNow = computed(() => isToday.value && props.nowMinutes >= props.hours.start * 60 && props.nowMinutes <= props.hours.end * 60)
const nowTop = computed(() => `calc(${(props.nowMinutes - props.hours.start * 60) / 60} * var(--hpx))`)

/** A card is at least this many minutes tall, so a five-minute service can still be read and tapped. */
const SHORTEST_CARD = 20
/** Dragging a card's bottom edge up never leaves its last service shorter than this. */
const SHORTEST_SERVICE = 5

/**
 * Bookings per staff column, each at the time that employee works on it.
 * Services one after another for the same client share a card; overlapping
 * cards are laid out side by side.
 */
const blocks = computed(() => {
    const byColumn = {}
    props.appointments.forEach((appointment) => {
        const cards = []
        appointment.items.forEach((item) => {
            const { from, to } = windowOf(item, props.date)
            const before = cards.findLast((card) => card.staffId === item.employee_id)
            if (before && from <= before.to) {
                before.items.push(item)
                before.to = Math.max(before.to, to)
            } else {
                cards.push({ staffId: item.employee_id, items: [item], from, to })
            }
        })
        const status = STATUS[appointment.status] ?? STATUS.pending
        cards.forEach(({ staffId, items, from, to }) => {
            ;(byColumn[staffId] ??= []).push({
                key: `${appointment.id}-${items[0].id}`,
                id: appointment.id,
                appointment,
                staffId,
                column: staffId,
                items,
                movable: props.movable && ACTIVE.includes(appointment.status) && appointmentDate(appointment) === props.date,
                from,
                to,
                status: status.key,
                label: status.label,
                time: fromTo(from, to),
                customer: appointment.customer.name || 'Walk-in',
                services: items.map((item) => item.name).join(' · '),
                shortestTo: windowOf(lastOf(items, props.date), props.date).from + SHORTEST_SERVICE,
                notes: (appointment.notes ?? '').trim(),
            })
        })
    })
    Object.keys(byColumn).forEach((columnId) => {
        const cards = byColumn[columnId].map((block) => ({ block, from: block.from, to: Math.min(props.hours.end * 60, Math.max(block.to, block.from + SHORTEST_CARD)) }))
        byColumn[columnId] = layoutLanes(cards).map(({ block, from, to, lane, lanes }) => {
            const minutes = to - from
            return {
                ...block,
                size: sizeOf(minutes),
                style: {
                    top: topOf(block.from),
                    height: heightOf(minutes),
                    left: `calc(${(lane / lanes) * 100}% + 4px)`,
                    width: `calc(${100 / lanes}% - 8px)`,
                },
            }
        })
    })
    return byColumn
})

/** Header numbers per staff member: bookings that still hold their time today. */
const stats = computed(() => {
    const result = {}
    props.columns.forEach((column) => (result[column.id] = { count: 0, minutes: 0, parts: { fn: 0, ip: 0, ar: 0, cf: 0, bk: 0 } }))
    props.allAppointments
        .filter((appointment) => !RELEASED.includes(appointment.status))
        .forEach((appointment) => {
            const key = STATUS[appointment.status]?.key ?? 'bk'
            new Set(appointment.items.map((item) => item.employee_id)).forEach((employeeId) => {
                const row = result[employeeId]
                if (!row) return
                row.count += 1
                row.minutes += appointment.items.filter((item) => item.employee_id === employeeId).reduce((sum, item) => sum + lengthOf(item), 0)
                row.parts[key] += 1
            })
        })
    Object.values(result).forEach((row) => {
        row.mix = ['fn', 'ip', 'ar', 'cf', 'bk'].filter((key) => row.parts[key]).map((key) => ({ key, count: row.parts[key] }))
    })
    return result
})

/** Scroll the day so the current time (or the first booking) is in view. */
function scrollToFocus() {
    const element = scroller.value
    if (!element) return
    const hourPx = parseFloat(getComputedStyle(element).getPropertyValue('--hpx')) || 64
    const first = props.appointments.length ? Math.min(...props.appointments.map((a) => minutesOf(a.start))) : (salonHours(props.salonDay)?.open ?? 9 * 60) + 30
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
    document.addEventListener('click', closeMenu)
})
onBeforeUnmount(() => document.removeEventListener('click', closeMenu))
</script>
