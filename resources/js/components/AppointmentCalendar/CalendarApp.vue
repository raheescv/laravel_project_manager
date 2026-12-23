<template>
    <div ref="shell" class="sax" :class="{ 'rail-on': railOpen, 'is-staff': staffMode, h12: timeFormat === '12' }" :style="{ height: shellHeight }">
        <div class="sax-frame">
        <header class="sax-top">
            <div class="sax-brand">
                <span v-if="staffMode" class="sax-av" :style="{ '--c': staffColour(viewer.id) }">{{ initials(viewer.name) }}</span>
                <span v-else class="sax-ic"><i class="fa fa-scissors"></i></span>
                <div class="sax-brand-text">
                    <h1>{{ staffMode ? 'My appointments' : 'Appointments' }}</h1>
                    <small>{{ staffMode ? viewer.name : brandLine }}</small>
                </div>
            </div>

            <div class="sax-date">
                <button type="button" class="sax-ibtn" title="Previous" @click="shift(-1)"><i class="fa fa-chevron-left"></i></button>
                <button type="button" class="sax-tbtn" :class="{ on: date === today }" @click="goTo(today)">Today</button>
                <button type="button" class="sax-ibtn" title="Next" @click="shift(1)"><i class="fa fa-chevron-right"></i></button>
                <label class="sax-datelabel" title="Pick a date">
                    <span>{{ rangeLabel }}</span>
                    <i class="fa fa-caret-down"></i>
                    <input type="date" :value="date" @change="goTo($event.target.value || today)" />
                </label>
            </div>

            <div class="sax-legend">
                <button
                    v-for="chip in LEGEND"
                    :key="chip.key"
                    type="button"
                    class="sax-lg"
                    :class="[chip.key, { off: hidden[chip.key] }]"
                    :title="(hidden[chip.key] ? 'Show ' : 'Hide ') + chip.label.toLowerCase()"
                    @click="hidden[chip.key] = !hidden[chip.key]"
                >
                    <span class="d"></span>{{ chip.label }}<b>{{ counts[chip.key] }}</b>
                </button>
            </div>

            <div class="sax-actions">
                <div v-if="!staffMode && staff.length > 1" class="sax-pop">
                    <button type="button" class="sax-tbtn sax-staffbtn" :class="{ on: staffFilter.length }" @click.stop="toggleMenu('staff')">
                        <i class="fa fa-users"></i><span>{{ staffFilter.length ? `${staffFilter.length} staff` : 'All staff' }}</span>
                    </button>
                    <div v-if="staffMenu" class="sax-menu" @click.stop>
                        <div class="sax-menu-h">
                            <b>Show staff</b>
                            <button type="button" class="sax-link" @click="staffFilter = []">All</button>
                        </div>
                        <label v-for="member in staff" :key="member.id" class="sax-check">
                            <input v-model="staffFilter" type="checkbox" :value="member.id" />
                            <span class="sax-av sm" :style="{ '--c': staffColour(member.id) }">{{ initials(member.name) }}</span>
                            <span>{{ member.name }}</span>
                        </label>
                    </div>
                </div>
                <button
                    type="button"
                    class="sax-tbtn sax-railbtn"
                    :class="{ on: railOpen }"
                    :title="railOpen ? 'Hide summary' : 'Show summary'"
                    @click="railOpen = !railOpen"
                >
                    <i class="fa fa-columns"></i><span>Summary</span>
                </button>
                <div v-if="!staffMode" class="sax-seg">
                    <button type="button" :class="{ on: view === 'day' }" @click="view = 'day'">Day</button>
                    <button type="button" :class="{ on: view === 'week' }" @click="view = 'week'">Week</button>
                </div>
                <div class="sax-pop">
                    <button type="button" class="sax-ibtn" :class="{ on: settingsMenu }" title="Calendar settings" aria-label="Calendar settings" @click.stop="toggleMenu('settings')"><i class="fa fa-cog"></i></button>
                    <div v-if="settingsMenu" class="sax-menu" @click.stop>
                        <div class="sax-menu-h"><b>Time format</b></div>
                        <label v-for="option in TIME_FORMATS" :key="option.value" class="sax-check">
                            <input v-model="timeFormat" type="radio" name="sax-time-format" :value="option.value" />
                            <span>{{ option.label }}</span>
                        </label>
                    </div>
                </div>
                <button v-if="can.create" type="button" class="sax-pbtn" title="New booking" @click="openBooking('new')">
                    <i class="fa fa-plus"></i><span>New booking</span>
                </button>
            </div>
        </header>

        <div class="sax-body">
            <div class="sax-main">
                <div v-if="loading && !loaded" class="sax-loading">
                    <div v-for="n in 6" :key="n" class="sax-skel"></div>
                </div>
                <StaffAgenda
                    v-else-if="staffMode"
                    :viewer="viewer"
                    :date="date"
                    :appointments="dayAppointments"
                    :all-appointments="appointmentsOfDay"
                    :now-minutes="nowMinutes"
                    :can="can"
                    @open="selectedId = $event"
                    @status="setStatus"
                />
                <DayGrid
                    v-else-if="view === 'day'"
                    :columns="columns"
                    :appointments="dayAppointments"
                    :all-appointments="appointmentsOfDay"
                    :date="date"
                    :today="today"
                    :hours="hours"
                    :now-minutes="nowMinutes"
                    :movable="!!can.edit"
                    :why-not-to="whyNotTo"
                    :extra-of="extraHoursOf"
                    :salon-day="availability.hours[date]"
                    :duty="availability.duty"
                    :roster="rosterLinks"
                    @open="selectedId = $event"
                    @move="moveBooking"
                    @resize="resizeBooking"
                    @mark-off="markOff"
                    @off-days="offDays = $event"
                />
                <WeekGrid
                    v-else
                    :days="weekDays"
                    :appointments="visibleAppointments"
                    :hours="hours"
                    :today="today"
                    :now-minutes="nowMinutes"
                    :movable="!!can.edit"
                    :why-not-on="whyNotOn"
                    :salon-days="availability.hours"
                    :duty="availability.duty"
                    :only-staff="staffFilter.length === 1 ? staffFilter[0] : null"
                    @open="selectedId = $event"
                    @pick-day="pickDay"
                    @move="moveToDay"
                />
                <div v-if="loading && loaded" class="sax-refresh"><i class="fa fa-refresh fa-spin"></i></div>
            </div>

            <div v-if="railOpen" class="sax-rail-scrim" @click="railOpen = false"></div>
            <SummaryRail
                v-if="railOpen"
                :date="date"
                :today="today"
                :month="month"
                :busy-days="busyDays"
                :up-next="upNext"
                :totals="totals"
                :staff-mode="staffMode"
                :now-label="date === today ? clock(nowMinutes) : ''"
                :scope-label="view === 'week' && !staffMode ? 'this week' : date === today ? 'today' : 'this day'"
                @pick="pickDay"
                @month="changeMonth"
                @open="selectedId = $event"
                @close="railOpen = false"
            />
        </div>
        </div>

        <AppointmentDrawer
            v-if="selected"
            :appointment="selected"
            :viewer="viewer"
            :can="can"
            :busy="busyId === selected.id"
            @close="selectedId = null"
            @status="setStatus"
            @add-services="openBooking('add', $event)"
            @edit="openBooking('edit', $event)"
            @checkout="checkout"
        />

        <MarkOffModal
            v-if="offDays"
            :member="offDays"
            :date="date"
            :today="today"
            :saving="markingOff"
            @close="offDays = null"
            @save="markOff"
        />

        <BookingSheet
            v-if="booking"
            :mode="booking.mode"
            :appointment="booking.appointment"
            :staff="staff"
            :initial-date="date"
            :today="today"
            :viewer="viewer"
            :can="can"
            @close="closeBooking"
            @saved="onSaved"
        />
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import AppointmentDrawer from './AppointmentDrawer.vue'
import BookingSheet from './BookingSheet.vue'
import DayGrid from './DayGrid.vue'
import MarkOffModal from './MarkOffModal.vue'
import StaffAgenda from './StaffAgenda.vue'
import SummaryRail from './SummaryRail.vue'
import UndoToast from './UndoToast.vue'
import WeekGrid from './WeekGrid.vue'
import { calendarApi, errorMessage, pageConfig } from './api.js'
import { addDays, appointmentDate, busyStretches, clock, dateTimeAt, dayLabel, daysBetween, fromTo, initials, lastOf, LEGEND, lengthOf, minutesOf, offDutyReason, openingHours, overlapping, RELEASED, salonHours, servicePayload, serviceTotals, staffColour, STATUS, timeFormat, weekStart, windowOf } from './calendar.js'

const STORAGE = { rail: 'appointment-calendar.rail', staff: 'appointment-calendar.staff', view: 'appointment-calendar.view' }

const toast = useToast()
const viewer = pageConfig.viewer ?? { id: 0, name: '', staff: false }
const can = pageConfig.can ?? {}
const staffMode = !!viewer.staff
const today = pageConfig.today

const shell = ref(null)
const shellHeight = ref('auto')
const date = ref(today)
const view = ref(staffMode ? 'day' : localStorage.getItem(STORAGE.view) === 'week' ? 'week' : 'day')
const railOpen = ref(localStorage.getItem(STORAGE.rail) !== null ? localStorage.getItem(STORAGE.rail) === '1' : window.innerWidth >= 1200)
const hidden = reactive({ bk: false, cf: false, ar: false, ip: false, fn: false, xx: true })
const staffFilter = ref(JSON.parse(localStorage.getItem(STORAGE.staff) || '[]'))
const staffMenu = ref(false)
const settingsMenu = ref(false)
const TIME_FORMATS = [
    { value: '24', label: '24-hour (17:45)' },
    { value: '12', label: 'AM/PM (5:45 PM)' },
]
const month = ref(today.slice(0, 7))

const staff = ref([])
const appointments = ref([])
const services = ref([])
const busyDays = ref([])
/** The salon's hours per date and each employee's duty per date (CalendarService::availability). */
const availability = ref({ hours: {}, duty: {} })
const loading = ref(false)
const loaded = ref(false)
const selectedId = ref(null)
const busyId = ref(null)
const booking = ref(null)
const now = ref(new Date())

const range = computed(() => {
    if (view.value === 'week' && !staffMode) {
        const from = weekStart(date.value)
        return { from, to: addDays(from, 6) }
    }
    return { from: date.value, to: date.value }
})

const weekDays = computed(() => Array.from({ length: 7 }, (_, i) => addDays(range.value.from, i)))

const rangeLabel = computed(() => {
    if (range.value.from === range.value.to) {
        return dayLabel(date.value)
    }
    const from = dayLabel(range.value.from, { day: 'numeric', month: 'short' })
    return `${from} – ${dayLabel(range.value.to, { day: 'numeric', month: 'short', year: 'numeric' })}`
})

const brandLine = computed(() => [pageConfig.branch, `${staff.value.length} staff`].filter(Boolean).join(' · '))

const statusKey = (appointment) => STATUS[appointment.status]?.key ?? 'bk'
const visibleAppointments = computed(() => appointments.value.filter((a) => !hidden[statusKey(a)]))
const appointmentsOfDay = computed(() => appointments.value.filter((a) => appointmentDate(a) === date.value))
const dayAppointments = computed(() => visibleAppointments.value.filter((a) => appointmentDate(a) === date.value))

const counts = computed(() => {
    const scope = view.value === 'week' && !staffMode ? appointments.value : appointmentsOfDay.value
    const result = { bk: 0, cf: 0, ar: 0, ip: 0, fn: 0, xx: 0 }
    scope.forEach((a) => (result[statusKey(a)] += 1))
    return result
})

/** Staff columns: the filter's choice, plus anyone booked today who is not a branch column. */
const columns = computed(() => {
    const known = new Set(staff.value.map((member) => member.id))
    const extra = new Map()
    appointmentsOfDay.value.forEach((a) =>
        a.items.forEach((item) => {
            if (!known.has(item.employee_id) && !extra.has(item.employee_id)) {
                extra.set(item.employee_id, { id: item.employee_id, name: item.employee || 'Staff', role: null })
            }
        })
    )
    const all = [...staff.value, ...extra.values()]
    return staffFilter.value.length ? all.filter((member) => staffFilter.value.includes(member.id)) : all
})

/**
 * Visible hours: the salon's hours on the shown day (or the days of the week it
 * opens), stretched to fit anything booked earlier or later. A closed day shows
 * the week's usual hours, shaded. The day view keeps an hour after closing, so
 * a booking can be stretched into extra hours.
 */
const hours = computed(() => {
    const days = view.value === 'week' ? weekDays.value : [date.value]
    const open = days.map((day) => salonHours(availability.value.hours[day])).filter(Boolean)
    const windows = open.length ? open : days.map((day) => openingHours(pageConfig.workingHours, day))
    const afterClosing = view.value === 'week' || !can.edit ? 0 : 60
    let start = Math.floor(Math.min(...windows.map((w) => w.open)) / 60)
    let end = Math.min(24, Math.ceil((Math.max(...windows.map((w) => w.close)) + afterClosing) / 60))
    const scope = view.value === 'week' ? visibleAppointments.value : dayAppointments.value
    scope.forEach((a) => {
        const from = minutesOf(a.start)
        start = Math.min(start, Math.floor(from / 60))
        end = Math.max(end, Math.min(24, Math.ceil((from + lengthOf(a)) / 60)))
    })
    return { start, end }
})

const nowMinutes = computed(() => now.value.getHours() * 60 + now.value.getMinutes())

const upNext = computed(() => {
    const list = dayAppointments.value
        .filter((a) => !RELEASED.includes(a.status) && a.status !== 'completed')
        .filter((a) => date.value !== today || minutesOf(a.start) + lengthOf(a) > nowMinutes.value)
    return list.slice(0, 5)
})

const totals = computed(() => {
    const scope = (view.value === 'week' && !staffMode ? visibleAppointments.value : dayAppointments.value).filter((a) => !RELEASED.includes(a.status))
    return serviceTotals(scope, staffMode ? viewer.id : null)
})

const selected = computed(() => appointments.value.find((a) => a.id === selectedId.value) ?? null)

let requestId = 0
async function load() {
    const id = ++requestId
    loading.value = true
    try {
        const data = await calendarApi.data(range.value.from, range.value.to, month.value)
        if (id !== requestId) return
        staff.value = data.staff
        appointments.value = data.appointments
        busyDays.value = data.busy_days
        availability.value = { hours: data.hours ?? {}, duty: data.duty ?? {} }
        loaded.value = true
    } catch (error) {
        if (id === requestId) toast.error(errorMessage(error, 'Could not load the appointments.'))
    } finally {
        if (id === requestId) loading.value = false
    }
}

function goTo(iso) {
    date.value = iso
}

function shift(step) {
    date.value = addDays(date.value, view.value === 'week' && !staffMode ? step * 7 : step)
}

function pickDay(iso) {
    date.value = iso
    if (!staffMode) view.value = 'day'
    if (window.innerWidth < 760) railOpen.value = false
}

function changeMonth(value) {
    month.value = value
    load()
}

function replaceAppointment(appointment) {
    const index = appointments.value.findIndex((a) => a.id === appointment.id)
    if (index === -1) appointments.value.push(appointment)
    else appointments.value.splice(index, 1, appointment)
}

async function setStatus({ id, status }) {
    busyId.value = id
    const before = appointments.value.find((a) => a.id === id)
    try {
        const response = await calendarApi.status(id, status)
        replaceAppointment(response.data)
        if (before) toastUndoable(response.message, before, response.data)
        else toast.success(response.message)
    } catch (error) {
        toast.error(errorMessage(error))
    } finally {
        busyId.value = null
    }
}

/** Why an employee is not on duty from–to on a day (closed, off, off duty, on a break), or ''. */
const offDutyOn = (staffId, day, from, to) => offDutyReason(availability.value.hours[day], availability.value.duty[staffId]?.[day], from, to)

/**
 * Why dragged services cannot go to an employee and start minute, as the server
 * would refuse it; '' when they can. With overtime (a bottom edge pulled) only
 * the start must be on duty: the booking may run on into extra hours.
 */
function whyNotTo({ appointment, items, staffId: currentId, from: currentFrom, to }, staffId, from, { overtime = false } = {}) {
    const offDuty = offDutyOn(staffId, date.value, from, overtime ? from + 1 : from + to - currentFrom)
    if (offDuty) return offDuty
    const others = appointment.items.filter((item) => !items.some((moved) => moved.id === item.id))
    if (staffId !== currentId) {
        if (!staff.value.some((member) => member.id === staffId)) return 'Not in this branch'
        const refusedItem = items.find((item) => {
            const allowed = services.value.find((service) => service.id === item.service_id)?.staff_ids
            return allowed && !allowed.includes(staffId)
        })
        if (refusedItem) return `Does not do ${refusedItem.name}`
    }

    const booked = [...appointmentsOfDay.value.filter((a) => a.id !== appointment.id), { ...appointment, items: others }]
    const clash = overlapping(busyStretches(booked, staffId, date.value), from, from + to - currentFrom)
    return clash ? `Busy ${fromTo(clash.from, clash.to)}` : ''
}

/**
 * Saves a dragged card: only its services change, the rest of the client's
 * appointment stays where it is. The appointment is read again first, so a
 * page left open cannot undo a colleague's change.
 *
 * @param change  (line) => the line after the drag, for each of the card's services; a line has
 *                from and minutes, from counted from the start of the day the booking was on
 * @param extra   more for the update, e.g. { overtime: true } to run on into extra hours
 */
async function saveDragged(block, change, saved, failed, extra = {}) {
    const { appointment } = block
    const day = appointmentDate(appointment)
    const wasAt = new Map(block.items.map((item) => [item.id, item]))
    const move = (items) =>
        items.map((item) => {
            const slot = windowOf(item, day)
            const line = { ...item, minutes: slot.to - slot.from, from: slot.from }
            return wasAt.has(item.id) ? change(line) : line
        })

    const shown = move(appointment.items).map((line) => ({ ...line, start: dateTimeAt(day, line.from), end: dateTimeAt(day, line.from + line.minutes) }))
    replaceAppointment({ ...appointment, start: shown.map((line) => line.start).sort()[0], end: shown.map((line) => line.end).sort().at(-1), items: shown })
    try {
        const fresh = (await calendarApi.data(day, day)).appointments.find((a) => a.id === appointment.id)
        const unchanged = [...wasAt.values()].every((was) =>
            fresh?.items.some((item) => item.id === was.id && item.employee_id === was.employee_id && item.start === was.start && item.end === was.end)
        )
        if (!unchanged) {
            toast.warning('This appointment was changed by someone else. Please check it and try again.')
            load()
            return
        }
        const lines = move(fresh.items)
        const [startDate, startTime] = dateTimeAt(day, Math.min(...lines.map((line) => line.from))).split(' ')
        const response = await calendarApi.update(fresh.id, {
            account_id: fresh.customer.id,
            date: startDate,
            start_time: startTime,
            status: fresh.status,
            notes: fresh.notes,
            items: lines.map((line) => servicePayload(day, line)),
            ...extra,
        })
        replaceAppointment(response.data)
        toastUndoable(saved, fresh, response.data)
    } catch (error) {
        toast.error(errorMessage(error, failed))
        load()
    }
}

/** What an Undo compares: the client, status, notes and each service's employee and time. */
const stateOf = (appointment) =>
    JSON.stringify({
        customer: appointment.customer?.id ?? null,
        status: appointment.status,
        notes: appointment.notes ?? '',
        items: appointment.items
            .map((item) => [item.id, item.service_id, item.employee_id, item.start?.slice(0, 16), item.end?.slice(0, 16)])
            .sort((a, b) => a[0] - b[0]),
    })

/** The toast of the latest change while it still offers Undo; a newer change takes Undo over. */
let undoToastId = null

/**
 * A success toast with Undo, which puts the appointment back as it was before
 * the change. Only the latest change can be undone.
 */
function toastUndoable(message, before, after) {
    if (undoToastId !== null) toast.dismiss(undoToastId)
    const was = JSON.parse(JSON.stringify(before))
    const is = JSON.parse(JSON.stringify(after))
    const id = toast.success(
        { component: UndoToast, props: { message }, listeners: { undo: () => undo(was, is) } },
        {
            timeout: 8000,
            onClose: () => {
                if (undoToastId === id) undoToastId = null
            },
        }
    )
    undoToastId = id
}

/**
 * Puts an appointment back as it was before a change, unless it was changed
 * again since (here or by a colleague). A status alone goes back through the
 * status route; anything else is saved whole through the update, with extra
 * hours allowed, as it was booked that way before.
 */
async function undo(before, after) {
    const name = before.customer?.name || 'Walk-in'
    const day = appointmentDate(after)
    try {
        const fresh = (await calendarApi.data(day, day)).appointments.find((a) => a.id === after.id)
        if (!fresh || stateOf(fresh) !== stateOf(after)) {
            toast.warning(`${name}'s booking was changed again since, so it was not undone.`)
            load()
            return
        }

        let restored = fresh
        if (stateOf({ ...fresh, status: before.status }) !== stateOf(before)) {
            const bookedOn = appointmentDate(before)
            const lines = before.items.map((item) => {
                const slot = windowOf(item, bookedOn)
                return { ...item, from: slot.from, minutes: slot.to - slot.from }
            })
            const [startDate, startTime] = dateTimeAt(bookedOn, Math.min(...lines.map((line) => line.from))).split(' ')
            // The update refuses Finished for one that is no longer finished: that goes back through the status.
            const status = before.status === 'completed' && fresh.status !== 'completed' ? fresh.status : before.status
            restored = (
                await calendarApi.update(fresh.id, {
                    account_id: before.customer.id,
                    date: startDate,
                    start_time: startTime,
                    status,
                    notes: before.notes,
                    items: lines.map((line) => servicePayload(bookedOn, line)),
                    overtime: true,
                })
            ).data
        }
        if (restored.status !== before.status) {
            restored = (await calendarApi.status(fresh.id, before.status)).data
        }
        replaceAppointment(restored)
        toast.success(`Undone: ${name}'s booking is back as it was.`)
    } catch (error) {
        toast.error(errorMessage(error, 'Could not undo the change.'))
        load()
    }
}

/** Dragged services go to another employee and/or start time, keeping their lengths. */
function moveBooking({ block, staffId, from }) {
    const name = staffId === block.staffId ? null : staff.value.find((member) => member.id === staffId)?.name
    const moved = [name, from === block.from ? null : fromTo(from, from + block.to - block.from)].filter(Boolean).join(', ')
    saveDragged(
        block,
        (line) => ({ ...line, from: line.from + from - block.from, employee_id: staffId, employee: name ?? line.employee }),
        `${block.customer} moved to ${moved}.`,
        'Could not move the booking.'
    )
}

/** Why a whole booking cannot start on a day at a minute, as the server would refuse it; '' when it can. */
function whyNotOn({ appointment, from: currentFrom }, day, from) {
    const others = appointments.value.filter((a) => a.id !== appointment.id)
    for (const item of appointment.items) {
        const slot = windowOf(item, appointmentDate(appointment))
        const offDuty = offDutyOn(item.employee_id, day, slot.from + from - currentFrom, slot.to + from - currentFrom)
        if (offDuty) return `${(item.employee || 'Staff').split(' ')[0]}: ${offDuty.toLowerCase()}`
        const clash = overlapping(busyStretches(others, item.employee_id, day), slot.from + from - currentFrom, slot.to + from - currentFrom)
        if (clash) return `${(item.employee || 'Staff').split(' ')[0]} busy ${fromTo(clash.from, clash.to)}`
    }
    return ''
}

/** A booking dragged on the week grid: all its services go to that day and time, with the same staff. */
function moveToDay({ block, day, from }) {
    const gap = daysBetween(block.column, day) * 1440 + from - block.from
    const moved = [day === block.column ? null : dayLabel(day, { weekday: 'short', day: 'numeric', month: 'short' }), from === block.from ? null : fromTo(from, from + block.to - block.from)]
    saveDragged(
        { ...block, items: block.appointment.items },
        (line) => ({ ...line, from: line.from + gap }),
        `${block.customer} moved to ${moved.filter(Boolean).join(', ')}.`,
        'Could not move the booking.'
    )
}

/** Why a card stretched to `to` runs past its employee's hours or into their break ("Off duty", "Break"), or ''. */
const extraHoursOf = ({ staffId, from, to }) => offDutyOn(staffId, date.value, from, to)

/** A card's bottom edge was dragged: its last service now ends at that minute, in extra hours with overtime. */
function resizeBooking({ block, to, overtime }) {
    const last = lastOf(block.items, appointmentDate(block.appointment))
    saveDragged(
        block,
        (line) => (line.id === last.id ? { ...line, minutes: line.minutes + to - block.to } : line),
        `${block.customer} now ends at ${clock(to)}${overtime ? ' (extra hours)' : ''}.`,
        'Could not change when the booking ends.',
        { overtime }
    )
}

/** What the staff column menu offers: marking someone off (and back), and the roster page. */
const rosterLinks = computed(() => ({
    markOff: !!can.markOff,
    url: can.roster ? (day) => `${pageConfig.urls.roster}?week=${day}` : null,
}))
/** The employee the "Off for several days" form is open for, or null. */
const offDays = ref(null)
const markingOff = ref(false)

/**
 * Marks an employee off from one day to another (or back on their weekly
 * pattern), then reads the calendar again so the shading follows. Bookings
 * they already have then are kept, and the toast says so.
 */
async function markOff({ staffId, from, to, off }) {
    if (markingOff.value) return
    markingOff.value = true
    const name = staff.value.find((member) => member.id === staffId)?.name ?? 'They'
    try {
        const response = await calendarApi.markOff({ employee_id: staffId, from, to, off })
        const { bookings } = response.data
        if (bookings) toast.warning(`${response.message} ${name.split(' ')[0]} still has ${bookings} ${bookings === 1 ? 'booking' : 'bookings'} then. Move ${bookings === 1 ? 'it' : 'them'} to someone else.`, { timeout: 8000 })
        else toast.success(`${name}: ${response.message.charAt(0).toLowerCase()}${response.message.slice(1)}`)
        offDays.value = null
        load()
    } catch (error) {
        toast.error(errorMessage(error, 'Could not change the duty roster.'))
    } finally {
        markingOff.value = false
    }
}

async function checkout(id) {
    busyId.value = id
    try {
        const response = await calendarApi.checkout(id)
        window.location.href = response.data.redirect
    } catch (error) {
        toast.error(errorMessage(error))
        busyId.value = null
    }
}

function openBooking(mode, appointment = null) {
    booking.value = { mode, appointment }
    selectedId.value = null
}

function closeBooking() {
    if (booking.value?.appointment) selectedId.value = booking.value.appointment.id
    booking.value = null
}

function onSaved({ appointment, message }) {
    // The edit changed what the sale comes to: settle the amounts at its checkout.
    if (appointment.redirect) {
        toast.info(`${message} The sale total changed, opening its checkout…`)
        window.location.href = appointment.redirect
        return
    }
    const mode = booking.value?.mode
    const before = booking.value?.appointment
    if (mode !== 'new' && before) toastUndoable(message, before, appointment)
    else toast.success(message)
    booking.value = null
    const bookedDate = appointmentDate(appointment)
    if (mode !== 'add' && bookedDate !== date.value && (view.value === 'day' || bookedDate < range.value.from || bookedDate > range.value.to)) {
        date.value = bookedDate
    } else {
        replaceAppointment(appointment)
        load()
    }
    if (mode !== 'new') selectedId.value = appointment.id
}

function measure() {
    const element = shell.value
    if (!element) return
    const top = element.getBoundingClientRect().top + window.scrollY
    shellHeight.value = `${Math.max(window.innerWidth < 760 ? 560 : 600, window.innerHeight - top - 16)}px`
}

const closeMenus = () => (staffMenu.value = settingsMenu.value = false)
/** Opens one toolbar menu and closes the other. */
function toggleMenu(name) {
    const menu = { staff: staffMenu, settings: settingsMenu }[name]
    const open = !menu.value
    closeMenus()
    menu.value = open
}
let timer = null

watch(range, (now, before) => {
    if (now.from !== before?.from || now.to !== before?.to) {
        month.value = date.value.slice(0, 7)
        load()
    }
})
watch(railOpen, (value) => localStorage.setItem(STORAGE.rail, value ? '1' : '0'))
watch(view, (value) => localStorage.setItem(STORAGE.view, value))
watch(staffFilter, (value) => localStorage.setItem(STORAGE.staff, JSON.stringify(value)), { deep: true })

onMounted(() => {
    measure()
    load()
    // Who may do each service, to show where a dragged booking can go; the server checks it anyway.
    if (can.edit && !staffMode) calendarApi.services().then((list) => (services.value = list)).catch(() => {})
    window.addEventListener('resize', measure)
    document.addEventListener('click', closeMenus)
    timer = setInterval(() => (now.value = new Date()), 60000)
})

onBeforeUnmount(() => {
    window.removeEventListener('resize', measure)
    document.removeEventListener('click', closeMenus)
    clearInterval(timer)
})
</script>
