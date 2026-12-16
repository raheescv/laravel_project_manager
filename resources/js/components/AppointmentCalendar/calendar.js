/** Status keys of the page: Blue booked, Green confirmed, Orange finished, grey for released ones. */
export const STATUS = {
    pending: { key: 'bk', label: 'Booked', icon: 'fa-calendar' },
    confirmed: { key: 'cf', label: 'Confirmed', icon: 'fa-check' },
    completed: { key: 'fn', label: 'Finished', icon: 'fa-flag-checkered' },
    cancelled: { key: 'xx', label: 'Cancelled', icon: 'fa-ban' },
    'no response': { key: 'xx', label: 'No response', icon: 'fa-ban' },
}

export const RELEASED = ['cancelled', 'no response']

/** Legend chips; "cancelled" stands for both released statuses and starts hidden. */
export const LEGEND = [
    { key: 'bk', label: 'Booked', statuses: ['pending'] },
    { key: 'cf', label: 'Confirmed', statuses: ['confirmed'] },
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
 * Start times a booking of `length` minutes can be offered between first and
 * last, one after the other: 120 minutes gives 12:00, 14:00, 16:00… A time that
 * runs into a `busy` stretch ({ from, to }) is marked, and the next one starts
 * as soon as that stretch is over.
 */
export const startTimes = ({ first, last, length, busy = [] }) => {
    const step = Math.max(15, length || 30)
    const list = []
    let t = first
    while (t <= last && t + length <= 24 * 60) {
        const clashes = busy.filter((b) => b.from < t + length && b.to > t)
        list.push({ time: hm(t), state: clashes.length ? 'busy' : '' })
        t = clashes.length ? Math.ceil(Math.max(...clashes.map((b) => b.to)) / 5) * 5 : t + step
    }
    return list
}

export const hm = (minutes) => `${pad(Math.floor(minutes / 60))}:${pad(minutes % 60)}`

export const span = (minutes) => {
    if (minutes < 60) return `${minutes}m`
    const rest = minutes % 60
    return `${Math.floor(minutes / 60)}h${rest ? ` ${rest}m` : ''}`
}

export const dayLabel = (iso, options = { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' }) =>
    parseDate(iso).toLocaleDateString('en-GB', options)

export const appointmentDate = (appointment) => appointment.start.slice(0, 10)

/** Length of an appointment in minutes (it may run past midnight). */
export const lengthOf = (appointment) => Math.max(15, Math.round((new Date(appointment.end.replace(' ', 'T')) - new Date(appointment.start.replace(' ', 'T'))) / 60000))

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
