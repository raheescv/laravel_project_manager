import { ref, watch } from 'vue'

/** Status keys of the page: Blue booked, Green confirmed, Violet checked in, Teal in progress, Orange finished, grey for released ones. */
export const STATUS = {
    pending: { key: 'bk', label: 'Booked', icon: 'fa-calendar' },
    confirmed: { key: 'cf', label: 'Confirmed', icon: 'fa-check' },
    arrived: { key: 'ar', label: 'Checked in', icon: 'fa-sign-in' },
    'in progress': { key: 'ip', label: 'In progress', icon: 'fa-play-circle' },
    completed: { key: 'fn', label: 'Finished', icon: 'fa-flag-checkered' },
    cancelled: { key: 'xx', label: 'Cancelled', icon: 'fa-ban' },
    'no response': { key: 'xx', label: 'No response', icon: 'fa-ban' },
}

export const RELEASED = ['cancelled', 'no response']

/** The client is in the shop: checked in, then being served. */
export const CHECKED_IN = ['arrived', 'in progress']

/** Still to be served: services can be added, the booking edited and dragged. */
export const ACTIVE = ['pending', 'confirmed', ...CHECKED_IN]

/** Status keys in visit order, for counters that want every live status (released left out). */
export const LIVE_KEYS = ['bk', 'cf', 'ar', 'ip', 'fn']

/** The main step forward from each status; `short` is the label where room is tight. */
export const NEXT = {
    pending: { status: 'confirmed', key: 'cf', label: 'Confirm booking', short: 'Confirm', icon: 'fa-check' },
    confirmed: { status: 'arrived', key: 'ar', label: 'Check in', short: 'Check in', icon: 'fa-sign-in' },
    arrived: { status: 'in progress', key: 'ip', label: 'Start service', short: 'Start', icon: 'fa-play' },
    'in progress': { status: 'completed', key: 'fn', label: 'Mark as finished', short: 'Finish', icon: 'fa-flag-checkered' },
}

/** Legend chips; "cancelled" stands for both released statuses and starts hidden. */
export const LEGEND = [
    { key: 'bk', label: 'Booked', statuses: ['pending'] },
    { key: 'cf', label: 'Confirmed', statuses: ['confirmed'] },
    { key: 'ar', label: 'Checked in', statuses: ['arrived'] },
    { key: 'ip', label: 'In progress', statuses: ['in progress'] },
    { key: 'fn', label: 'Finished', statuses: ['completed'] },
    { key: 'xx', label: 'Cancelled', statuses: RELEASED },
]

const AVATAR_COLOURS = ['#7c3aed', '#db2777', '#0891b2', '#a16207', '#475569', '#9f1239', '#4f46e5', '#0f766e', '#b45309', '#6d28d9', '#be123c', '#0369a1']

export const staffColour = (id) => AVATAR_COLOURS[Math.abs(Number(id) || 0) % AVATAR_COLOURS.length]

export const initials = (name = '') =>
    name
        .split(/[\s-]+/)
        .filter((word) => /^\p{L}/u.test(word))
        .map((word) => word[0].toUpperCase())
        .slice(0, 2)
        .join('') || '?'

export const pad = (n) => String(n).padStart(2, '0')

/** 'YYYY-MM-DD' of a local Date. */
export const isoDate = (date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`

export const parseDate = (iso) => {
    const [y, m, d] = iso.split('-').map(Number)
    return new Date(y, m - 1, d)
}

export const addDays = (iso, days) => {
    const date = parseDate(iso)
    date.setDate(date.getDate() + days)
    return isoDate(date)
}

/** Sunday of the week holding the date. */
export const weekStart = (iso) => addDays(iso, -parseDate(iso).getDay())

/** Minutes since midnight of 'HH:MM' or 'YYYY-MM-DD HH:MM'. */
export const minutesOf = (value) => {
    const time = value.length > 5 ? value.slice(11, 16) : value
    const [h, m] = time.split(':').map(Number)
    return h * 60 + m
}

/**
 * Opening and closing minutes of a day from Settings → Working Day ({ dayIndex: { start_time, end_time } }, 0 = Sunday).
 * A closed day, or a week with nothing set, borrows the widest hours of the week, then 08:00–22:00.
 */
export const openingHours = (schedule, iso) => {
    const toWindow = (day) => {
        const open = minutesOf(day.start_time)
        const close = minutesOf(day.end_time)
        return { open, close: close > open ? close : 1440 }
    }
    const today = schedule?.[parseDate(iso).getDay()]
    if (today) return toWindow(today)
    const week = Object.values(schedule ?? {}).map(toWindow)
    if (!week.length) return { open: 8 * 60, close: 22 * 60 }
    return { open: Math.min(...week.map((w) => w.open)), close: Math.max(...week.map((w) => w.close)) }
}

/** Opening and closing minutes of a salon day ({ open, close } as 'HH:MM', from the calendar's `hours`), or null when it is closed. */
export const salonHours = (day) => {
    if (!day?.open || !day?.close) return null
    const open = minutesOf(day.open)
    const close = minutesOf(day.close)
    return { open, close: close > open ? close : 1440 }
}

/**
 * The stretches from `start` to `end` minutes of a day in which someone cannot
 * be booked: the salon is closed, they are off, before or after their shift,
 * or on a break. `day` is the salon's day ({ open, close, holiday }), `state`
 * the employee's (DutyHours::resolve on the server), or undefined for the
 * salon's hours alone. Each is { from, to, kind: closed | off | break, label }.
 */
export function offStretches(day, state, start = 0, end = 1440) {
    if (!day) return []
    const hours = salonHours(day)
    const whole = (kind, label) => [{ from: start, to: end, kind, label }]
    if (!hours) return whole('closed', day.holiday || 'Salon closed')
    if (state?.kind === 'closed') return whole('closed', state.label)
    if (state?.kind === 'off') return whole('off', state.label)
    const on = state?.kind === 'on' ? state : { from: hours.open, to: hours.close, rest: null }
    return [
        { from: start, to: hours.open, kind: 'closed', label: 'Closed' },
        { from: hours.open, to: on.from, kind: 'off', label: 'Off duty' },
        on.rest && { from: on.rest[0], to: on.rest[1], kind: 'break', label: 'Break' },
        { from: on.to, to: hours.close, kind: 'off', label: 'Off duty' },
        { from: hours.close, to: end, kind: 'closed', label: 'Closed' },
    ]
        .filter(Boolean)
        .map((stretch) => ({ ...stretch, from: Math.max(stretch.from, start), to: Math.min(stretch.to, end) }))
        .filter((stretch) => stretch.to > stretch.from)
}

/** Why someone cannot take from–to by their duty, e.g. "Off duty" or "Day off", or ''. */
export const offDutyReason = (day, state, from, to) => overlapping(offStretches(day, state, 0, 2880), from, to)?.label ?? ''

/**
 * Start times a booking of `length` minutes can be offered between first and
 * last, one after the other: 120 minutes gives 12:00, 14:00, 16:00… A time that
 * runs into a `busy` stretch ({ from, to }) is marked 'busy', or 'off' when the
 * stretch is off duty ({ off: true }), and the next one starts as soon as that
 * stretch is over.
 */
export const startTimes = ({ first, last, length, busy = [] }) => {
    const step = Math.max(15, length || 30)
    const list = []
    let t = first
    while (t <= last && t + length <= 24 * 60) {
        const clashes = busy.filter((b) => b.from < t + length && b.to > t)
        list.push({ time: hm(t), state: clashes.some((b) => b.off) ? 'off' : clashes.length ? 'busy' : '' })
        t = clashes.length ? Math.ceil(Math.max(...clashes.map((b) => b.to)) / 5) * 5 : t + step
    }
    return list
}

/** 'HH:MM' as the server reads it; what people read goes through clock(). */
export const hm = (minutes) => `${pad(Math.floor(minutes / 60))}:${pad(minutes % 60)}`

export const span = (minutes) => {
    if (minutes < 60) return `${minutes}m`
    const rest = minutes % 60
    return `${Math.floor(minutes / 60)}h${rest ? ` ${rest}m` : ''}`
}

export const dayLabel = (iso, options = { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' }) =>
    parseDate(iso).toLocaleDateString('en-GB', options)

export const appointmentDate = (appointment) => appointment.start.slice(0, 10)

/** Whole days from one 'YYYY-MM-DD' to another; negative when it is earlier. */
export const daysBetween = (from, to) => Math.round((parseDate(to) - parseDate(from)) / 86400000)

/** Length in minutes of an appointment or one of its services (it may run past midnight). */
export const lengthOf = (slot) => Math.max(1, Math.round((new Date(slot.end.replace(' ', 'T')) - new Date(slot.start.replace(' ', 'T'))) / 60000))

/** Minutes of a day { from, to } that an appointment or one of its services takes; past 24:00 is the next day. */
export const windowOf = (slot, day = slot.start.slice(0, 10)) => {
    const from = daysBetween(day, slot.start.slice(0, 10)) * 1440 + minutesOf(slot.start)
    return { from, to: from + lengthOf(slot) }
}

/** 'YYYY-MM-DD HH:MM' of a minute of the day; past 24:00 is the next day. */
export const dateTimeAt = (day, minutes) => `${addDays(day, Math.floor(minutes / 1440))} ${hm(((minutes % 1440) + 1440) % 1440)}`

const TIME_FORMAT = 'appointment-calendar.time-format'

/** How the calendar writes times: '24' (17:45) or '12' (5:45 PM), remembered in this browser. */
export const timeFormat = ref(localStorage.getItem(TIME_FORMAT) === '12' ? '12' : '24')
watch(timeFormat, (value) => localStorage.setItem(TIME_FORMAT, value))

const meridiem = (minutes) => (minutes % 1440 < 720 ? 'AM' : 'PM')
const twelve = (minutes) => `${Math.floor((minutes % 1440) / 60) % 12 || 12}:${pad(minutes % 60)}`

/** A minute of the day as people read it: "17:45" or "5:45 PM". */
export const clock = (minutes) => (timeFormat.value === '12' ? `${twelve(minutes)} ${meridiem(minutes)}` : hm(minutes % 1440))

/** An hour line of the grid: "17:00" or "5 PM". */
export const hourLabel = (hour) => (timeFormat.value === '12' ? `${hour % 12 || 12} ${meridiem(hour * 60)}` : `${pad(hour)}:00`)

/** "10:00 – 10:45" of two minutes of the day, or "10:00 – 10:45 AM". */
export const fromTo = (from, to) =>
    timeFormat.value === '12' && meridiem(from) === meridiem(to) ? `${twelve(from)} – ${clock(to)}` : `${clock(from)} – ${clock(to)}`

/**
 * The minute of the day someone typed: "17:45", "1745", "5:45 pm", "5pm"; null
 * when it is no time. In AM/PM, one typed without either keeps that of `near`.
 */
export const parseClock = (text, near = 0) => {
    const [, h, m = '0', half] = text.trim().match(/^(\d{1,2})(?:[:. ]?(\d{2}))?\s*([ap])?\.?m?\.?$/i) ?? []
    let hour = Number(h)
    if (h === undefined || hour > 23 || Number(m) > 59) return null
    const pm = half ? half.toLowerCase() === 'p' : timeFormat.value === '12' && hour <= 12 && near % 1440 >= 720
    if ((half || timeFormat.value === '12') && hour >= 1 && hour <= 12) hour = (hour % 12) + (pm ? 12 : 0)
    return hour * 60 + Number(m)
}

/** "10:00 – 10:45" of an appointment or one of its services. */
export const timeRange = (slot) => fromTo(minutesOf(slot.start), minutesOf(slot.start) + lengthOf(slot))

/**
 * When an employee is taken on a day: only during their own services, not for
 * the whole of each client's appointment. Each stretch says with whom.
 */
export const busyStretches = (appointments, employeeId, day, ignoreId = null) =>
    appointments
        .filter((a) => !RELEASED.includes(a.status) && a.id !== ignoreId)
        .flatMap((a) => a.items.filter((item) => item.employee_id === employeeId).map((item) => ({ ...windowOf(item, day), who: a.customer.name || 'another client' })))

/** The first stretch that overlaps the minutes, or undefined. */
export const overlapping = (stretches, from, to) => stretches.find((b) => b.from < to && b.to > from)

/** A service as the server saves it: who does it, when it starts and how long it takes. */
export const servicePayload = (day, { id, service_id, employee_id, from, minutes }) => ({
    ...(id ? { id } : {}),
    service_id,
    employee_id,
    start_time: dateTimeAt(day, from),
    minutes,
})

/**
 * While the current time falls inside a card: how far down the time already gone
 * reaches (the card sits 2px below its slot, inside a 1px border), so that part
 * can be filled a shade darker than the time left.
 */
export function elapsedFill(block, nowMinutes) {
    if (block.status === 'xx' || nowMinutes <= block.from || nowMinutes >= block.to) return null
    return { '--elapsed': `max(0px, calc(${(nowMinutes - block.from) / 60} * var(--hpx) - 3px))` }
}

/** What hovering a booking on the grid says: who, what, the full note, and how it can be dragged there. */
export function blockTitle(block, dragHint) {
    return [`${block.customer} — ${block.services}`, block.notes && `Note: ${block.notes}`, block.movable && dragHint].filter(Boolean).join('\n')
}

/** Of services on a day, the one that ends last: the one a card's bottom edge belongs to. */
export const lastOf = (items, day) => items.reduce((last, item) => (windowOf(item, day).to > windowOf(last, day).to ? item : last))

/**
 * Side-by-side lanes for overlapping blocks in one column.
 * Each block needs `from` and `to` (minutes); gets `lane` and `lanes`.
 */
export function layoutLanes(blocks) {
    const sorted = [...blocks].sort((a, b) => a.from - b.from || b.to - a.to)
    let cluster = []
    let clusterEnd = -1
    const flush = () => {
        const laneEnds = []
        cluster.forEach((block) => {
            let lane = laneEnds.findIndex((end) => end <= block.from)
            if (lane === -1) {
                lane = laneEnds.length
                laneEnds.push(block.to)
            } else {
                laneEnds[lane] = block.to
            }
            block.lane = lane
        })
        cluster.forEach((block) => (block.lanes = laneEnds.length))
        cluster = []
    }
    sorted.forEach((block) => {
        if (cluster.length && block.from >= clusterEnd) flush()
        cluster.push(block)
        clusterEnd = Math.max(clusterEnd, block.to)
    })
    if (cluster.length) flush()
    return sorted
}

/** Services across appointments, most booked first. */
export function serviceTotals(appointments, employeeId = null) {
    const totals = new Map()
    appointments.forEach((appointment) =>
        appointment.items
            .filter((item) => employeeId === null || item.employee_id === employeeId)
            .forEach((item) => {
                const row = totals.get(item.service_id) ?? { id: item.service_id, name: item.name, count: 0, minutes: 0 }
                row.count += 1
                row.minutes += item.minutes
                totals.set(item.service_id, row)
            })
    )
    return [...totals.values()].sort((a, b) => b.count - a.count || b.minutes - a.minutes)
}
