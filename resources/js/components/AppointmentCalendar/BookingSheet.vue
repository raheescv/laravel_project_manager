<template>
    <div class="sax-overlay center" @click.self="$emit('close')">
        <div class="sax-sheet" :class="{ 'is-add': !isWhole }" role="dialog" :aria-label="heading.label">
            <header class="sax-bk-h">
                <span class="sax-ic"><i class="fa" :class="heading.icon"></i></span>
                <div class="sax-bk-title">
                    <small>{{ heading.label }}</small>
                    <h3>{{ title }}</h3>
                </div>
                <button type="button" class="sax-ibtn" title="Close" @click="$emit('close')"><i class="fa fa-times"></i></button>
            </header>

            <div class="sax-bk-body">
                <section class="sax-bk-cat">
                    <template v-if="isWhole">
                        <div class="sax-step"><span>1</span>Client</div>
                        <div v-if="client" class="sax-cl-sel">
                            <span class="sax-av" :style="{ '--c': 'var(--acc)' }">{{ initials(client.name) }}</span>
                            <div>
                                <b>{{ client.name }}</b>
                                <small v-if="client.mobile">{{ client.mobile }}</small>
                            </div>
                            <button type="button" class="sax-link" @click="client = null">Change</button>
                        </div>
                        <template v-else>
                            <label class="sax-inp">
                                <i class="fa fa-search"></i>
                                <input ref="clientInput" v-model="clientQuery" type="search" placeholder="Search client by name or phone" autocomplete="off" />
                                <i v-if="searching" class="fa fa-refresh fa-spin"></i>
                            </label>
                            <div class="sax-cl-list">
                                <button v-for="row in clientResults" :key="row.id" type="button" class="sax-clc" @click="client = row">
                                    <span class="sax-av muted">{{ initials(row.name) }}</span>
                                    <span class="x"><b>{{ row.name }}</b><small>{{ row.mobile || 'No phone' }}</small></span>
                                </button>
                                <button v-if="canCreateClient" type="button" class="sax-clc new" @click="newClient"><i class="fa fa-user-plus"></i>New client</button>
                            </div>
                            <div v-if="!searching && clientQuery && !clientResults.length" class="sax-hint">No client matches “{{ clientQuery }}”.</div>
                        </template>
                    </template>

                    <div class="sax-step" :class="{ gap: isWhole }">
                        <span v-if="isWhole">2</span><span v-else><i class="fa fa-scissors"></i></span>Services
                        <em>{{ viewer.staff ? 'Tap to add' : 'Tap to add, tap again to remove' }}</em>
                    </div>
                    <div class="sax-tabs">
                        <button v-for="category in categories" :key="category.name" type="button" class="sax-tab" :class="{ on: activeCategory === category.name }" @click="activeCategory = category.name">
                            {{ category.label }}<b>{{ category.count }}</b>
                        </button>
                    </div>
                    <label class="sax-inp">
                        <i class="fa fa-search"></i>
                        <input v-model="serviceQuery" type="search" placeholder="Search services" autocomplete="off" />
                    </label>
                    <div v-if="loadingServices" class="sax-svc-grid">
                        <div v-for="n in 6" :key="n" class="sax-skel tall"></div>
                    </div>
                    <div v-else class="sax-svc-grid">
                        <button v-for="card in serviceCards" :key="card.key" type="button" class="sax-svc" :class="{ on: card.chosen }" @click="tapCard(card)">
                            <span class="si"><i class="fa fa-scissors"></i></span>
                            <b>{{ card.name }}</b>
                            <em v-if="card.booked" class="had"><i class="fa fa-check"></i>Booked</em>
                            <span class="meta">
                                <span v-if="card.variants.length > 1"><i class="fa fa-th-large"></i> {{ card.variants.length }} {{ card.layer }}</span>
                                <span v-else><i class="fa fa-clock-o"></i> {{ card.minutes }} min</span>
                                <strong v-if="card.price !== null"><template v-if="card.priceFrom">from </template>{{ formatMoney(card.price) }}</strong>
                            </span>
                            <span class="plus"><i class="fa" :class="card.chosen && card.variants.length === 1 ? 'fa-check' : card.variants.length > 1 ? 'fa-th-large' : 'fa-plus'"></i></span>
                        </button>
                        <div v-if="!serviceCards.length" class="sax-empty slim">
                            <i class="fa fa-search"></i>
                            <span>{{ services.length ? 'No services match your search.' : 'No services yet. Add products of type “Service” first.' }}</span>
                        </div>
                    </div>
                </section>

                <aside class="sax-bk-sum">
                    <template v-if="!isWhole">
                        <div class="sax-step">
                            <span><i class="fa fa-check"></i></span>Already booked<em>{{ existing.length }} · {{ span(existingMinutes) }}</em>
                        </div>
                        <div class="sax-have">
                            <div v-for="item in existing" :key="item.id" class="row-have">
                                <span class="sax-av" :style="{ '--c': staffColour(item.employee_id) }">{{ initials(item.employee || viewer.name) }}</span>
                                <span class="x"><b>{{ item.name }}</b><small>{{ item.employee || viewer.name }} · {{ item.minutes }} min</small></span>
                                <span v-if="item.price !== null" class="sp">{{ formatMoney(item.price) }}</span>
                            </div>
                            <div v-if="!existing.length" class="sax-hint">No services on this appointment yet.</div>
                        </div>
                    </template>
                    <div class="sax-step" :class="{ gap: !isWhole }">
                        <span v-if="isWhole">3</span><span v-else><i class="fa fa-plus"></i></span>{{ !isWhole ? 'New services' : viewer.staff ? 'Added services' : 'Staff for each service' }}<em v-if="lines.length">{{ lines.length }} {{ isEdit ? 'booked' : 'added' }}</em>
                    </div>
                    <div v-if="viewer.staff" class="sax-privacy block"><i class="fa fa-lock"></i>Services you add are assigned to you</div>
                    <div v-if="!lines.length" class="sax-empty slim dashed">
                        <i class="fa fa-plus-circle"></i>
                        <span>Tap a service to add it.<template v-if="!viewer.staff"> Each one can go to a different staff member.</template></span>
                    </div>
                    <div v-else class="sax-lines">
                        <div v-for="(line, index) in lines" :key="line.id ?? `new-${line.service_id}`" class="sax-ln" :class="{ bad: lineProblems[index] }">
                            <div class="ln-h">
                                <span class="si"><i class="fa fa-scissors"></i></span>
                                <span class="x"><b>{{ line.name }}</b><small>{{ line.minutes }} min</small></span>
                                <span v-if="line.price !== null" class="sp">{{ formatMoney(line.price) }}</span>
                                <button type="button" class="sax-xbtn" title="Remove" @click="removeLine(index)"><i class="fa fa-times"></i></button>
                            </div>
                            <div class="ln-staff">
                                <template v-if="viewer.staff">
                                    <span class="sax-stc on lock" :style="{ '--c': staffColour(viewer.id) }"><span class="sax-av" :style="{ '--c': staffColour(viewer.id) }">{{ initials(viewer.name) }}</span>You <i class="fa fa-lock"></i></span>
                                </template>
                                <!-- Picked: just them, and Change opens the list again -->
                                <div v-else-if="line.employee_id && !line.picking" class="sax-chosen" :style="{ '--c': staffColour(line.employee_id) }">
                                    <span class="sax-av" :style="{ '--c': staffColour(line.employee_id) }">{{ initials(staffName(line)) }}</span>
                                    <b>{{ staffName(line) }}</b>
                                    <em v-if="busyFor(line.employee_id, clashWindow.from, clashWindow.to)"><i class="fa fa-clock-o"></i>Busy then</em>
                                    <button type="button" class="chg" @click="line.picking = true"><i class="fa fa-pencil"></i>Change</button>
                                </div>
                                <div v-else-if="!staffFor(line).length" class="sax-privacy block"><i class="fa fa-user-times"></i>Nobody in this branch does {{ line.category || 'these' }} services (Employee → Service Staff)</div>
                                <template v-else>
                                    <button
                                        v-for="member in staffFor(line)"
                                        :key="member.id"
                                        type="button"
                                        class="sax-stc"
                                        :class="{ on: line.employee_id === member.id }"
                                        :style="{ '--c': staffColour(member.id) }"
                                        :title="busyFor(member.id, clashWindow.from, clashWindow.to) ? `${member.name} is busy then` : member.name"
                                        @click="pickStaff(line, member.id)"
                                    >
                                        <span class="sax-av" :style="{ '--c': staffColour(member.id) }">{{ initials(member.name) }}</span>{{ member.name.split(' ')[0] }}
                                        <span v-if="busyFor(member.id, clashWindow.from, clashWindow.to)" class="bz"></span>
                                    </button>
                                </template>
                            </div>
                            <div v-if="lineProblems[index]" class="ln-warn"><i class="fa fa-exclamation-triangle"></i>{{ lineProblems[index] }}</div>
                        </div>
                    </div>

                    <template v-if="isWhole">
                        <div class="sax-step gap"><span>4</span>Day &amp; start time<em v-if="totalMinutes">every {{ span(bookingMinutes) }}</em></div>
                        <div class="sax-days">
                            <button v-for="day in dayChoices" :key="day" type="button" class="sax-day" :class="{ on: day === bookingDate }" @click="bookingDate = day">
                                <small>{{ day === today ? 'Today' : dayLabel(day, { weekday: 'short' }) }}</small>
                                <b>{{ Number(day.slice(8, 10)) }}</b>
                            </button>
                            <label class="sax-day pick" title="Another date">
                                <small>Other</small><b><i class="fa fa-calendar"></i></b>
                                <input type="date" :min="today" :value="bookingDate" @change="bookingDate = $event.target.value || bookingDate" />
                            </label>
                        </div>
                        <div class="sax-slots">
                            <button
                                v-for="slot in slots"
                                :key="slot.time"
                                type="button"
                                class="sax-slot"
                                :class="[slot.state, { on: slot.time === startTime }]"
                                :disabled="!!slot.state"
                                :title="slotTitle(slot)"
                                @click="pickStart(slot.time)"
                            >
                                {{ slot.time }}
                            </button>
                        </div>
                        <label v-if="isEdit && startTime" class="sax-ends">
                            <span>Ends at</span>
                            <input type="time" :value="hm(slotWindow.to % 1440)" @change="setEnd($event.target.value)" />
                            <em>{{ span(bookingMinutes) }}</em>
                        </label>
                        <div v-if="!slots.length" class="sax-hint">No times left that day. Pick another one.</div>
                        <div class="sax-step gap"><span>5</span>Status &amp; notes</div>
                        <div class="sax-bseg">
                            <button type="button" class="bk" :class="{ on: status === 'pending' }" @click="status = 'pending'"><span class="d"></span>Booked</button>
                            <button type="button" class="cf" :class="{ on: status === 'confirmed' }" @click="status = 'confirmed'"><span class="d"></span>Confirmed</button>
                            <button v-if="isEdit && RELEASED.includes(appointment.status)" type="button" class="xx" :class="{ on: status === appointment.status }" @click="status = appointment.status"><span class="d"></span>{{ STATUS[appointment.status].label }}</button>
                        </div>
                        <textarea v-model="notes" class="sax-notes" rows="2" maxlength="1000" placeholder="Notes for the team (optional)"></textarea>
                    </template>
                    <template v-else>
                        <div class="sax-step gap"><span><i class="fa fa-clock-o"></i></span>Timing</div>
                        <div class="sax-fixed">
                            <i class="fa fa-clock-o"></i>
                            <div>
                                Starts right after the current services at <b>{{ hm(slotWindow.from) }}</b><template v-if="lines.length">, the appointment now ends at <b>{{ hm(slotWindow.to % 1440) }}</b></template>.
                            </div>
                        </div>
                    </template>
                </aside>
            </div>

            <footer class="sax-bk-f">
                <div v-if="isWhole" class="tot">
                    <b>{{ viewer.staff ? span(totalMinutes || 0) : formatMoney(totalPrice) }}</b>
                    <small>{{ lines.length }} {{ lines.length === 1 ? 'service' : 'services' }} · {{ span(bookingMinutes) }}<template v-if="lines.length"> · {{ hm(slotWindow.from) }} – {{ hm(slotWindow.to % 1440) }}</template></small>
                </div>
                <div v-else class="tot">
                    <b>{{ viewer.staff ? span(existingMinutes + totalMinutes) : formatMoney(existingPrice + totalPrice) }}</b>
                    <small>{{ existing.length }} booked + {{ lines.length }} new · ends {{ hm(slotWindow.to % 1440) }}</small>
                </div>
                <span v-if="hint" class="sax-bk-hint"><i class="fa fa-info-circle"></i>{{ hint }}</span>
                <button type="button" class="sax-pbtn" :disabled="!ready || saving" @click="save">
                    <i class="fa" :class="saving ? 'fa-refresh fa-spin' : 'fa-check'"></i><span>{{ heading.save }}</span>
                </button>
            </footer>
        </div>
    </div>

    <!-- Sizes / designs of a service family: the POS picker, one tap adds -->
    <VariantPickerModal :show="!!pickerFamily" :family="pickerFamily" footnote="" @close="pickerFamily = null" @pick="pickVariant" />

    <!-- Several employees may do the service: ask which one, then add it -->
    <StaffPickerModal v-if="asking" :service="asking" :members="askingMembers" @close="asking = null" @pick="answerStaff" />
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import VariantPickerModal from '@/components/VariantPickerModal.vue'
import StaffPickerModal from './StaffPickerModal.vue'
import { calendarApi, errorMessage, formatMoney } from './api.js'
import { addDays, appointmentDate, dayLabel, hm, initials, lengthOf, minutesOf, RELEASED, span, staffColour, startTimes, STATUS } from './calendar.js'

const props = defineProps({
    mode: { type: String, required: true },
    appointment: { type: Object, default: null },
    staff: { type: Array, required: true },
    initialDate: { type: String, required: true },
    today: { type: String, required: true },
    viewer: { type: Object, required: true },
    can: { type: Object, default: () => ({}) },
})
const emit = defineEmits(['close', 'saved'])

const toast = useToast()
const isEdit = computed(() => props.mode === 'edit')
/** A new or an edited booking writes the whole appointment; "add" only puts more services on it. */
const isWhole = computed(() => props.mode !== 'add')
const heading = computed(
    () =>
        ({
            new: { label: 'New booking', icon: 'fa-calendar', save: 'Save booking' },
            edit: { label: 'Edit appointment', icon: 'fa-pencil', save: 'Save changes' },
            add: { label: 'Add services', icon: 'fa-plus', save: 'Add to appointment' },
        })[props.mode]
)
const canCreateClient = !!document.getElementById('CustomerModal') && !!window.Livewire

const services = ref([])
const loadingServices = ref(true)
const activeCategory = ref('')
const serviceQuery = ref('')

const client = ref(props.appointment ? { ...props.appointment.customer } : null)
const clientQuery = ref('')
const clientResults = ref([])
const clientInput = ref(null)
const searching = ref(false)

/** An edited booking opens with the services it holds; each line keeps its id. */
const lines = ref(
    isEdit.value
        ? props.appointment.items.map((item) => ({
              id: item.id,
              service_id: item.service_id,
              name: item.name,
              minutes: item.minutes,
              price: item.price,
              employee_id: item.employee_id,
              employee: item.employee,
          }))
        : []
)
const original = isEdit.value ? { date: appointmentDate(props.appointment), time: props.appointment.start.slice(11, 16) } : null
const bookingDate = ref(props.appointment ? appointmentDate(props.appointment) : props.initialDate < props.today ? props.today : props.initialDate)
const startTime = ref(original?.time ?? '')
const autoStart = ref(!isEdit.value)
const status = ref(isEdit.value ? props.appointment.status : 'pending')
const notes = ref((isEdit.value && props.appointment.notes) || '')
const dayAppointments = ref([])
const saving = ref(false)

const title = computed(() => {
    if (props.appointment) {
        const a = props.appointment
        return `${a.customer.name || 'Walk-in'} · ${a.start.slice(11, 16)} – ${hm((minutesOf(a.start) + lengthOf(a)) % 1440)}`
    }
    return client.value ? client.value.name : 'Who is it for, and what are they having?'
})

/** Counted per card: a family of sizes is one card, as at the till. */
const categories = computed(() => {
    const families = new Map()
    services.value.forEach((service) => {
        const name = service.category || 'Other'
        if (!families.has(name)) families.set(name, new Set())
        families.get(name).add(familyOf(service))
    })
    const list = [...families.entries()].sort((a, b) => a[0].localeCompare(b[0])).map(([name, ids]) => ({ name, label: name, count: ids.size }))
    return [{ name: '', label: 'All', count: new Set(services.value.map(familyOf)).size }, ...(list.length > 1 ? list : [])]
})

const filteredServices = computed(() => {
    const query = serviceQuery.value.trim().toLowerCase()
    return services.value.filter(
        (service) => (!activeCategory.value || (service.category || 'Other') === activeCategory.value) && (!query || service.name.toLowerCase().includes(query))
    )
})

const familyOf = (service) => service.family_id ?? service.id
const pluralLower = (word) => {
    const lower = word.toLowerCase()
    if (/s$/.test(lower)) return lower
    return /[^aeiou]y$/.test(lower) ? `${lower.slice(0, -1)}ies` : `${lower}s`
}

/** What makes one variant differ from its siblings: "Long", "Curly · Long"… */
const variantLabel = (service) => [service.design, service.size, service.color_name].filter(Boolean).join(' · ')

/**
 * One card per service family. A family with several sizes or designs opens
 * the size picker; a single service adds straight away.
 */
const serviceCards = computed(() => {
    const cards = new Map()
    filteredServices.value.forEach((service) => {
        const key = familyOf(service)
        if (!cards.has(key)) cards.set(key, { key, name: service.family_name || service.name, variants: [] })
        cards.get(key).variants.push(service)
    })
    return [...cards.values()].map((card) => {
        const first = card.variants[0]
        const prices = card.variants.map((v) => v.price).filter((price) => price !== null)
        const price = prices.length ? Math.min(...prices) : null
        const layer = (first.size ? first.size_name : first.design ? first.option_name : '') || 'options'
        return {
            ...card,
            name: card.variants.length > 1 ? card.name : first.family_name && variantLabel(first) ? `${first.family_name} · ${variantLabel(first)}` : first.name,
            minutes: first.minutes,
            price,
            priceFrom: prices.some((p) => p > price),
            layer: pluralLower(layer),
            chosen: card.variants.some((v) => chosen.value.has(v.id)),
            booked: card.variants.some((v) => existingServiceIds.value.has(v.id)),
        }
    })
})

const pickerFamily = ref(null)

/** A family's service always asks which one, even with a single size left; a plain service adds straight away. */
function tapCard(card) {
    const only = card.variants.length === 1 ? card.variants[0] : null
    if (only && (only.family_id ?? only.id) === only.id && !variantLabel(only)) {
        toggleService(card.variants[0])
        return
    }
    const first = card.variants[0]
    pickerFamily.value = {
        name: card.name,
        type: 'service',
        option_name: first.option_name,
        size_name: first.size_name,
        variants: card.variants.map((v) => ({ ...v, mrp: v.price, stock: 0, photo: null })),
    }
}

/** A size from the picker joins the lines once; remove it with the line's ×. */
function pickVariant(variant) {
    pickerFamily.value = null
    if (!variant || chosen.value.has(variant.id)) return
    toggleService(services.value.find((service) => service.id === variant.id) ?? variant)
}

const chosen = computed(() => new Set(lines.value.map((line) => line.service_id)))
/** What the appointment already holds (add-services mode): shown beside the new lines and tagged on the service cards. */
const existing = computed(() => (isWhole.value ? [] : (props.appointment.items ?? [])))
const existingServiceIds = computed(() => new Set(existing.value.map((item) => item.service_id)))
const existingMinutes = computed(() => existing.value.reduce((sum, item) => sum + (item.minutes ?? 0), 0))
const existingPrice = computed(() => existing.value.reduce((sum, item) => sum + (item.price ?? 0), 0))
const totalMinutes = computed(() => lines.value.reduce((sum, line) => sum + line.minutes, 0))
/** What reception added to (or took off) the services' own minutes: an edited booking keeps its length. */
const extraMinutes = ref(isEdit.value ? lengthOf(props.appointment) - totalMinutes.value : 0)
const bookingMinutes = computed(() => (lines.value.length ? Math.max(5, totalMinutes.value + extraMinutes.value) : 0))
const totalPrice = computed(() => lines.value.reduce((sum, line) => sum + (line.price ?? 0), 0))

/** The minutes the services occupy: from the chosen start, or added after the appointment's end. */
const slotWindow = computed(() => {
    if (!isWhole.value) {
        const end = minutesOf(props.appointment.start) + lengthOf(props.appointment)
        return { from: end, to: end + totalMinutes.value }
    }
    const from = startTime.value ? minutesOf(startTime.value) : 0
    return { from, to: from + bookingMinutes.value }
})

/** Staff must be free for this: a new booking's minutes, or the whole stretched appointment (as the server checks). */
const clashWindow = computed(() =>
    isWhole.value ? slotWindow.value : { from: minutesOf(props.appointment.start), to: slotWindow.value.to }
)

/** Another booking that keeps this staff member busy inside the minutes, or null. */
function busyFor(employeeId, from, to) {
    if (to <= from || RELEASED.includes(status.value)) return null
    return (
        dayAppointments.value.find((a) => {
            if (RELEASED.includes(a.status) || a.id === props.appointment?.id) return false
            if (!a.items.some((item) => item.employee_id === employeeId)) return false
            const start = minutesOf(a.start)
            return start < to && start + lengthOf(a) > from
        }) ?? null
    )
}

const lineProblems = computed(() =>
    lines.value.map((line) => {
        if (!props.viewer.staff && !line.employee_id) {
            return staffFor(line).length ? 'Choose who does this service.' : 'No one here can take this service.'
        }
        if ([...existing.value, ...lines.value].some((other) => other !== line && other.service_id === line.service_id && other.employee_id === line.employee_id)) {
            return 'This staff member already has this service in the appointment.'
        }
        const clash = busyFor(line.employee_id, clashWindow.value.from, clashWindow.value.to)
        if (!clash) return ''
        const who = props.staff.find((member) => member.id === line.employee_id)?.name.split(' ')[0] ?? 'They'
        return `${who} is busy ${clash.start.slice(11, 16)} – ${hm((minutesOf(clash.start) + lengthOf(clash)) % 1440)} with ${clash.customer.name || 'another client'}`
    })
)

const nowMinutes = () => {
    const now = new Date()
    return now.getHours() * 60 + now.getMinutes()
}

const OPENS = 8 * 60
const LAST_START = 21 * 60 + 30

/** Start times as far apart as the booking is long, around what its staff already have that day. */
const slots = computed(() => {
    const isToday = bookingDate.value === props.today
    const now = nowMinutes()
    const staffIds = new Set(lines.value.map((line) => line.employee_id))
    const busy = dayAppointments.value
        .filter((a) => !RELEASED.includes(status.value) && !RELEASED.includes(a.status) && a.id !== props.appointment?.id && a.items.some((item) => staffIds.has(item.employee_id)))
        .map((a) => ({ from: minutesOf(a.start), to: minutesOf(a.start) + lengthOf(a) }))
    const first = isToday ? Math.max(OPENS, Math.ceil((now + 1) / 30) * 30) : OPENS
    const list = startTimes({ first, last: LAST_START, length: bookingMinutes.value, busy })

    // A time the user picked stays on offer when more services change the steps,
    // and an edited booking may keep its own time even once that has passed.
    const isOriginal = original?.date === bookingDate.value && original.time === startTime.value
    const picked = autoStart.value || !startTime.value ? null : minutesOf(startTime.value)
    if (picked !== null && !list.some((slot) => slot.time === startTime.value) && (isOriginal || !(isToday && picked < now))) {
        const clash = busy.some((b) => b.from < picked + bookingMinutes.value && b.to > picked)
        list.push({ time: startTime.value, state: clash ? 'busy' : '' })
        list.sort((x, y) => x.time.localeCompare(y.time))
    }
    return list
})

/** The next two weeks, plus the chosen day when it lies outside them. */
const dayChoices = computed(() => {
    const days = Array.from({ length: 14 }, (_, i) => addDays(props.today, i))
    return days.includes(bookingDate.value) ? days : [...days, bookingDate.value].sort()
})

const hint = computed(() => {
    if (isWhole.value && !client.value) return 'Pick a client'
    if (!lines.value.length) return 'Add at least one service'
    if (isWhole.value && !startTime.value) return 'Pick a start time'
    if (!props.viewer.staff && lines.value.some((line) => !line.employee_id)) return 'Choose staff for each service'
    if (lineProblems.value.some(Boolean)) return 'Resolve the clash'
    return ''
})
const ready = computed(() => !hint.value)

const slotTitle = (slot) => {
    if (slot.state) return 'Staff busy then'
    return bookingMinutes.value ? `${slot.time} – ${hm((minutesOf(slot.time) + bookingMinutes.value) % 1440)}` : ''
}

/** The end time of an edited booking; one before the start means the next day. */
function setEnd(value) {
    if (!value) return
    const minutes = (minutesOf(value) - slotWindow.value.from + 1440) % 1440
    extraMinutes.value = (minutes || 1440) - totalMinutes.value
}

function pickStart(time) {
    startTime.value = time
    autoStart.value = false
}

/**
 * Until the user picks a time, move the start to the first one that works for
 * the chosen staff (from 10:00 on a later day). A picked time that the day no
 * longer offers is let go.
 */
function settleStart() {
    if (!isWhole.value) return
    const current = slots.value.find((slot) => slot.time === startTime.value)
    if (!autoStart.value && current) return
    if (current && !current.state) return
    autoStart.value = true
    const free = slots.value.filter((slot) => !slot.state)
    const preferred = bookingDate.value === props.today ? null : free.find((slot) => slot.time >= '10:00')
    startTime.value = (preferred ?? free[0] ?? slots.value[0])?.time ?? ''
}

/**
 * Who may do a line's service: the employees Employee → Service Staff lists for
 * its main category, or everyone when the category lists nobody (staff_ids null).
 */
function staffFor(line) {
    const allowed = services.value.find((service) => service.id === line.service_id)?.staff_ids
    return allowed == null ? props.staff : props.staff.filter((member) => allowed.includes(member.id))
}

/** The service waiting for an answer to "Who does it?"; it joins the lines once someone is picked. */
const asking = ref(null)
const askingMembers = computed(() => {
    const line = asking.value
    if (!line) return []
    const { from, to } = clashWindow.value
    return staffFor(line).map((member) => {
        const clash = busyFor(member.id, from, to + line.minutes)
        return {
            ...member,
            busy: clash ? `Busy ${clash.start.slice(11, 16)} – ${hm((minutesOf(clash.start) + lengthOf(clash)) % 1440)}` : '',
            taken: existing.value.some((item) => item.service_id === line.service_id && item.employee_id === member.id),
        }
    })
})

function answerStaff(id) {
    const line = asking.value
    asking.value = null
    if (line) lines.value.push({ ...line, employee_id: id })
}

const staffName = (line) => props.staff.find((member) => member.id === line.employee_id)?.name ?? line.employee ?? props.viewer.name

function pickStaff(line, id) {
    line.employee_id = id
    line.picking = false
}

function removeLine(index) {
    if (lines.value[index].id && !props.can.delete) {
        toast.error('You do not have permission to remove a booked service.')
        return
    }
    lines.value.splice(index, 1)
}

function toggleService(service) {
    const index = lines.value.findIndex((line) => line.service_id === service.id)
    if (index !== -1) {
        removeLine(index)
        return
    }
    const label = variantLabel(service)
    const name = label ? `${service.family_name || service.name} · ${label}` : service.name
    const line = { service_id: service.id, name, minutes: service.minutes, price: service.price, category: service.category, employee_id: null }
    const candidates = props.viewer.staff ? [props.viewer] : staffFor(line)
    if (candidates.length > 1) {
        asking.value = line
        return
    }
    lines.value.push({ ...line, employee_id: candidates[0]?.id ?? null })
}

let clientTimer = null
let clientAbort = null
function searchClients() {
    clearTimeout(clientTimer)
    clientTimer = setTimeout(async () => {
        clientAbort?.abort()
        clientAbort = new AbortController()
        searching.value = true
        try {
            clientResults.value = (await calendarApi.customers(clientQuery.value.trim(), clientAbort.signal)).slice(0, 6)
        } catch (error) {
            if (error?.name !== 'CanceledError') clientResults.value = []
        } finally {
            searching.value = false
        }
    }, 250)
}

function newClient() {
    const query = clientQuery.value.trim()
    const params = /^[+\d\s-]{5,}$/.test(query) ? { mobile: query } : query ? { name: query } : {}
    window.Livewire.dispatch('Customer-Page-Create-Component', params)
}

function onClientCreated(event) {
    const data = Array.isArray(event.detail) ? event.detail[0] : event.detail
    if (data?.id) client.value = { id: data.id, name: data.name, mobile: data.mobile ?? null }
}

async function loadDay() {
    try {
        const data = await calendarApi.data(bookingDate.value, bookingDate.value)
        dayAppointments.value = data.appointments
        settleStart()
    } catch {
        dayAppointments.value = []
    }
}

async function save() {
    if (!ready.value || saving.value) return
    saving.value = true
    const items = lines.value.map(({ id, service_id, employee_id }) => ({ ...(id ? { id } : {}), service_id, employee_id }))
    const whole = { account_id: client.value?.id, date: bookingDate.value, start_time: startTime.value, status: status.value, notes: notes.value || null, items }
    try {
        const response = await {
            new: () => calendarApi.book(whole),
            edit: () => calendarApi.update(props.appointment.id, { ...whole, minutes: bookingMinutes.value }),
            add: () => calendarApi.addServices(props.appointment.id, items),
        }[props.mode]()
        emit('saved', { appointment: response.data, message: response.message })
    } catch (error) {
        toast.error(errorMessage(error, 'Could not save. Please try again.'))
        loadDay()
    } finally {
        saving.value = false
    }
}

const onKey = (event) => event.key === 'Escape' && !pickerFamily.value && !asking.value && !document.querySelector('.modal.show') && emit('close')

watch(clientQuery, searchClients)
watch(bookingDate, loadDay)
watch(
    () => lines.value.map((line) => `${line.service_id}:${line.employee_id}`).join(','),
    () => settleStart()
)

onMounted(async () => {
    document.addEventListener('keydown', onKey)
    window.addEventListener('AddToCustomerSelectBox', onClientCreated)
    if (isWhole.value) {
        settleStart()
        searchClients()
        nextTick(() => clientInput.value?.focus())
    }
    loadDay()
    try {
        services.value = await calendarApi.services()
    } catch (error) {
        toast.error(errorMessage(error, 'Could not load the services.'))
    } finally {
        loadingServices.value = false
    }
})

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKey)
    window.removeEventListener('AddToCustomerSelectBox', onClientCreated)
    clearTimeout(clientTimer)
    clientAbort?.abort()
})

</script>
