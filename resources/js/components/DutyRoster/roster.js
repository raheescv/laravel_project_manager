import { minutesOf } from '../AppointmentCalendar/calendar.js'

/**
 * Employee → Duty Roster rules, shared by the grid, the phone cards and the
 * editor. A duty is { mode: business | own | off, start, end, break_start,
 * break_end } with 'HH:MM' times; a person carries a weekly `pattern`
 * (Sunday first) and one-day changes in `dates` keyed 'YYYY-MM-DD'.
 */
export const MODES = {
    business: { label: 'Salon hours', icon: 'fa-clock-o' },
    own: { label: 'Own hours', icon: 'fa-pencil' },
    off: { label: 'Off', icon: 'fa-moon-o' },
}

export const STANDARD = Object.freeze({ mode: 'business', start: null, end: null, break_start: null, break_end: null })

/** A duty in its tidy form: own hours only on "own", no break on "off". */
export const tidy = (duty) => {
    const working = duty.mode !== 'off'
    const hasBreak = working && duty.break_start && duty.break_end
    return {
        mode: duty.mode,
        start: duty.mode === 'own' ? duty.start : null,
        end: duty.mode === 'own' ? duty.end : null,
        break_start: hasBreak ? duty.break_start : null,
        break_end: hasBreak ? duty.break_end : null,
    }
}

export const sameDuty = (a, b) => JSON.stringify(tidy(a)) === JSON.stringify(tidy(b))

/** Opening and closing minutes of a roster day, or null when the salon is closed. */
export const hoursOf = (day) => {
    if (!day.open || !day.close) return null
    const open = minutesOf(day.open)
    const close = minutesOf(day.close)
    return { open, close: close > open ? close : 1440 }
}

export const dutyOf = (person, day) => person.dates[day.date] ?? person.pattern[day.weekday]

/**
 * What one person's day is: closed (holiday / salon shut), off, or on with
 * from–to in minutes (own hours cut to the salon's hours), an optional break
 * and the minutes worked. `once` marks a one-day change.
 */
export const resolve = (person, day) => {
    const hours = hoursOf(day)
    if (!hours) return { kind: 'closed', label: day.holiday || 'Salon closed' }
    const once = Boolean(person.dates[day.date])
    const duty = dutyOf(person, day)
    if (duty.mode === 'off') return { kind: 'off', once, label: once ? 'Day off' : 'Weekly off' }
    const from = duty.mode === 'own' ? Math.max(minutesOf(duty.start), hours.open) : hours.open
    const to = duty.mode === 'own' ? Math.min(minutesOf(duty.end), hours.close) : hours.close
    if (to <= from) return { kind: 'off', once, label: 'Outside salon hours' }
    let rest = duty.break_start && duty.break_end ? [Math.max(minutesOf(duty.break_start), from), Math.min(minutesOf(duty.break_end), to)] : null
    if (rest && rest[1] <= rest[0]) rest = null
    return { kind: 'on', mode: duty.mode, once, from, to, rest, minutes: to - from - (rest ? rest[1] - rest[0] : 0), hours }
}

export const isWorkingAt = (state, minute) =>
    state.kind === 'on' && minute >= state.from && minute < state.to && !(state.rest && minute >= state.rest[0] && minute < state.rest[1])

/** A signature of a resolved day, to tell an unsaved change from the saved roster. */
export const signature = (state) => JSON.stringify([state.kind, state.mode, state.from, state.to, state.rest, state.once])

/**
 * Who is on duty through one day, per half hour, and the stretches where a
 * service category has none of its staff on (Employee → Service Staff), or
 * where nobody at all is on. A category nobody is mapped to can be done by
 * anyone, so it only counts in "nobody on duty".
 */
export const coverage = (staff, day, categories) => {
    const hours = hoursOf(day)
    if (!hours) return { closed: true, slots: [], gaps: [], working: 0 }
    const states = staff.map((person) => [person, resolve(person, day)])
    const watched = categories.filter((category) => staff.some((person) => person.categories.includes(category.id)))
    const slots = []
    const gaps = []
    const open = {}
    for (let t = hours.open; t < hours.close; t += 30) {
        const here = states.filter(([, state]) => isWorkingAt(state, t)).map(([person]) => person)
        const lacking = []
        if (!here.length) lacking.push({ key: 'nobody', label: 'Nobody', category: null })
        watched.forEach((category) => {
            if (!here.some((person) => person.categories.includes(category.id))) lacking.push({ key: `c${category.id}`, label: category.name, category })
        })
        slots.push({ t, n: here.length, gap: lacking.length > 0 })
        const keys = lacking.map((l) => l.key)
        lacking.forEach((l) => {
            if (open[l.key]) open[l.key].to = Math.min(t + 30, hours.close)
            else open[l.key] = { ...l, date: day.date, from: t, to: Math.min(t + 30, hours.close) }
        })
        Object.keys(open).forEach((key) => {
            if (open[key] && !keys.includes(key)) {
                gaps.push(open[key])
                open[key] = null
            }
        })
    }
    Object.values(open).forEach((gap) => gap && gaps.push(gap))
    return { slots, gaps, working: states.filter(([, state]) => state.kind === 'on').length, hours }
}

/** Left and width of a stretch inside the salon's hours, as CSS percentages. */
export const place = (from, to, hours) => ({
    left: `${(((from - hours.open) / (hours.close - hours.open)) * 100).toFixed(2)}%`,
    width: `${(((to - from) / (hours.close - hours.open)) * 100).toFixed(2)}%`,
})

/** "42.5h" */
export const hoursText = (minutes) => `${Math.round(minutes / 6) / 10}h`

export const clone = (value) => JSON.parse(JSON.stringify(value))
