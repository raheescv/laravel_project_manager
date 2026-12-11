<template>
    <div ref="shell" class="sax" :class="{ 'rail-on': railOpen, 'is-staff': staffMode }" :style="{ height: shellHeight }">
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
                    <button type="button" class="sax-tbtn sax-staffbtn" :class="{ on: staffFilter.length }" @click.stop="staffMenu = !staffMenu">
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
                    @open="selectedId = $event"
                />
                <WeekGrid
                    v-else
                    :days="weekDays"
                    :appointments="visibleAppointments"
                    :hours="hours"
                    :today="today"
                    :now-minutes="nowMinutes"
                    @open="selectedId = $event"
                    @pick-day="pickDay"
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
                :now-label="date === today ? hm(nowMinutes) : ''"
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
            @edit="editInModal"
            @checkout="checkout"
        />

        <BookingSheet
            v-if="booking"
            :mode="booking.mode"
            :appointment="booking.appointment"
            :staff="staff"
            :initial-date="date"
            :today="today"
            :viewer="viewer"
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
import StaffAgenda from './StaffAgenda.vue'
import SummaryRail from './SummaryRail.vue'
import WeekGrid from './WeekGrid.vue'
import { calendarApi, errorMessage, pageConfig } from './api.js'
import { addDays, appointmentDate, dayLabel, hm, initials, LEGEND, lengthOf, minutesOf, RELEASED, serviceTotals, staffColour, STATUS, weekStart } from './calendar.js'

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
const hidden = reactive({ bk: false, cf: false, fn: false, xx: true })
const staffFilter = ref(JSON.parse(localStorage.getItem(STORAGE.staff) || '[]'))
const staffMenu = ref(false)
const month = ref(today.slice(0, 7))

const staff = ref([])
const appointments = ref([])
const busyDays = ref([])
const loading = ref(false)
const loaded = ref(false)
const selectedId = ref(null)
const busyId = ref(null)
const booking = ref(null)
const clock = ref(new Date())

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
    const result = { bk: 0, cf: 0, fn: 0, xx: 0 }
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

/** Visible hours: 08:00–22:00, stretched to fit anything booked earlier or later. */
const hours = computed(() => {
    let start = 8
    let end = 22
    const scope = view.value === 'week' ? visibleAppointments.value : dayAppointments.value
    scope.forEach((a) => {
        const from = minutesOf(a.start)
        start = Math.min(start, Math.floor(from / 60))
        end = Math.max(end, Math.min(24, Math.ceil((from + lengthOf(a)) / 60)))
    })
    return { start, end }
})

const nowMinutes = computed(() => clock.value.getHours() * 60 + clock.value.getMinutes())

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
    try {
        const response = await calendarApi.status(id, status)
        replaceAppointment(response.data)
        toast.success(response.message)
    } catch (error) {
        toast.error(errorMessage(error))
    } finally {
        busyId.value = null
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

function editInModal(id) {
    selectedId.value = null
    window.Livewire?.dispatch('Edit-Appointment-Page-Component', { id })
}

function openBooking(mode, appointment = null) {
    booking.value = { mode, appointment }
    if (mode === 'add') selectedId.value = null
}

function closeBooking() {
    if (booking.value?.mode === 'add') selectedId.value = booking.value.appointment.id
    booking.value = null
}

function onSaved({ appointment, message }) {
    toast.success(message)
    const mode = booking.value?.mode
    booking.value = null
    const bookedDate = appointmentDate(appointment)
    if (mode === 'new' && bookedDate !== date.value && (view.value === 'day' || bookedDate < range.value.from || bookedDate > range.value.to)) {
        date.value = bookedDate
    } else {
        replaceAppointment(appointment)
        load()
    }
    if (mode === 'add') selectedId.value = appointment.id
}

function measure() {
    const element = shell.value
    if (!element) return
    const top = element.getBoundingClientRect().top + window.scrollY
    shellHeight.value = `${Math.max(window.innerWidth < 760 ? 560 : 600, window.innerHeight - top - 16)}px`
}

const closeMenus = () => (staffMenu.value = false)
const refresh = () => load()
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
    window.addEventListener('resize', measure)
    window.addEventListener('Refresh-EmployeeCalendar-Component', refresh)
    document.addEventListener('click', closeMenus)
    timer = setInterval(() => (clock.value = new Date()), 60000)
})

onBeforeUnmount(() => {
    window.removeEventListener('resize', measure)
    window.removeEventListener('Refresh-EmployeeCalendar-Component', refresh)
    document.removeEventListener('click', closeMenus)
    clearInterval(timer)
})
</script>
