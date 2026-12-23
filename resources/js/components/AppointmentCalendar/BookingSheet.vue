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
                            <span v-if="card.count" class="plus n" :title="`${card.count} on this booking · tap to add another`">×{{ card.count }}</span>
                            <span v-else class="plus"><i class="fa" :class="card.variants.length > 1 ? 'fa-th-large' : 'fa-plus'"></i></span>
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
                                <span class="x"><b>{{ item.name }}</b><small>{{ item.employee || viewer.name }} · {{ timeRange(item) }}</small></span>
                                <span v-if="item.price !== null" class="sp">{{ formatMoney(item.price) }}</span>
                            </div>
                            <div v-if="!existing.length" class="sax-hint">No services on this appointment yet.</div>
                        </div>
                    </template>
                    <template v-else>
                        <div class="sax-step"><span>3</span>Day</div>
                        <div class="sax-days">
                            <button v-for="day in dayChoices" :key="day" type="button" class="sax-day" :class="{ on: day === bookingDate }" @click="bookingDate = day">
                                <small>{{ day === today ? 'Today' : dayLabel(day, { weekday: 'short' }) }}</small>
                                <b>{{ Number(day.slice(8, 10)) }}</b>
                            </button>
                            <label class="sax-day pick" title="Another date">
                                <small>Other</small><b><i class="fa fa-calendar"></i></b>
                                <input type="date" :min="isFinished ? null : today" :value="bookingDate" @change="bookingDate = $event.target.value || bookingDate" />
                            </label>
                        </div>
                        <div v-if="closedNote" class="sax-daynote"><i class="fa fa-lock"></i>{{ closedNote }}</div>
                    </template>
                    <div class="sax-step gap">
                        <span v-if="isWhole">4</span><span v-else><i class="fa fa-plus"></i></span>{{ !isWhole ? 'New services' : viewer.staff ? 'Time for each service' : 'Staff & time for each service' }}<em v-if="lines.length">{{ lines.length }} {{ isEdit ? 'booked' : 'added' }}</em>
                    </div>
                    <div v-if="viewer.staff" class="sax-privacy block"><i class="fa fa-lock"></i>Services you add are assigned to you</div>
                    <div v-if="!lines.length" class="sax-empty slim dashed">
                        <i class="fa fa-plus-circle"></i>
                        <span>Tap a service to add it.<template v-if="!viewer.staff"> Each one can go to a different staff member.</template></span>
                    </div>
                    <div v-else class="sax-lines">
                        <div v-for="(line, index) in lines" :key="line.id ?? line.uid" class="sax-ln" :class="{ bad: lineProblems[index] }">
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
                                    <em v-if="clashFor(line)"><i class="fa" :class="clashFor(line).off ? 'fa-moon-o' : 'fa-clock-o'"></i>{{ clashFor(line).off ? clashFor(line).who : 'Busy then' }}</em>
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
                                        :title="clashFor(line, member.id) ? `${member.name}: ${clashFor(line, member.id).off ? clashFor(line, member.id).who.toLowerCase() : 'busy'} then` : member.name"
                                        @click="pickStaff(line, member.id)"
                                    >
                                        <span class="sax-av" :style="{ '--c': staffColour(member.id) }">{{ initials(member.name) }}</span>{{ member.name.split(' ')[0] }}
                                        <span v-if="clashFor(line, member.id)" class="bz"></span>
                                    </button>
                                </template>
                            </div>
                            <!-- When this service takes place: its own time, whatever the others do -->
                            <div class="ln-time">
                                <div class="sax-chosen when">
                                    <span class="ic"><i class="fa fa-clock-o"></i></span>
                                    <b>{{ line.from === null ? 'No time yet' : fromTo(line.from, line.from + line.minutes) }}</b>
                                    <button type="button" class="chg" @click="line.timing = !line.timing"><i class="fa" :class="line.timing ? 'fa-check' : 'fa-pencil'"></i>{{ line.timing ? 'Done' : 'Change' }}</button>
                                </div>
                                <template v-if="line.timing">
                                    <div class="sax-slots">
                                        <button
                                            v-for="slot in slotsFor(line)"
                                            :key="slot.time"
                                            type="button"
                                            class="sax-slot"
                                            :class="[slot.state, { on: minutesOf(slot.time) === line.from }]"
                                            :disabled="!!slot.state"
                                            :title="slot.state === 'off' ? 'Not on duty then' : slot.state ? 'Busy then' : fromTo(minutesOf(slot.time), minutesOf(slot.time) + line.minutes)"
                                            @click="setStart(line, minutesOf(slot.time), true)"
                                        >
                                            {{ clock(minutesOf(slot.time)) }}
                                        </button>
                                    </div>
                                    <div class="sax-ends">
                                        <label>Starts <TimeInput :model-value="line.from" @update:model-value="setStart(line, $event)" /></label>
                                        <label>Ends <TimeInput :model-value="line.from === null ? null : line.from + line.minutes" @update:model-value="setEnd(line, $event)" /></label>
                                    </div>
                                </template>
                            </div>
                            <div v-if="lineProblems[index]" class="ln-warn"><i class="fa fa-exclamation-triangle"></i>{{ lineProblems[index] }}</div>
                            <div v-else-if="lineExtras[index]" class="ln-warn extra"><i class="fa fa-clock-o"></i>{{ lineExtras[index] }}</div>
                        </div>
                    </div>

                    <template v-if="isWhole">
                        <div class="sax-step gap"><span>5</span>Status &amp; notes</div>
                        <div v-if="isBilled" class="sax-bseg">
                            <button type="button" class="fn on" disabled><span class="d"></span>Finished</button>
                        </div>
                        <div v-else class="sax-bseg">
                            <button type="button" class="bk" :class="{ on: status === 'pending' }" @click="status = 'pending'"><span class="d"></span>Booked</button>
                            <button type="button" class="cf" :class="{ on: status === 'confirmed' }" @click="status = 'confirmed'"><span class="d"></span>Confirmed</button>
                            <label class="sax-bmore" :class="isOtherStatus ? [STATUS[status].key, 'on'] : ''" title="Another status">
                                <span v-if="isOtherStatus" class="d"></span><span>{{ isOtherStatus ? STATUS[status].label : 'More' }}</span><i class="fa fa-angle-down"></i>
                                <select :value="isOtherStatus ? status : ''" aria-label="Another status" @change="status = $event.target.value">
                                    <option value="" disabled>Another status…</option>
                                    <option v-for="key in otherStatuses" :key="key" :value="key">{{ STATUS[key].label }}</option>
                                </select>
                            </label>
                        </div>
                        <div v-if="draftSale && status !== 'completed'" class="sax-locked sax-salenote warn">
                            <i class="fa fa-exclamation-triangle"></i>
                            <div>Moving it back from Finished deletes draft sale <b>{{ draftSale.invoice_no }}</b>. Check out again when the visit is done.</div>
                        </div>
                        <div v-else-if="isBilled || draftSale" class="sax-locked sax-salenote">
                            <i class="fa fa-shopping-cart"></i>
                            <div>Changes to the client, services and staff also update sale <b>{{ appointment.sale.invoice_no }}</b>. If its total changes, its checkout opens next to check the amounts.<template v-if="isBilled"> To move it back from Finished, delete that sale first.</template></div>
                        </div>
                        <textarea v-model="notes" class="sax-notes" rows="2" maxlength="1000" placeholder="Notes for the team (optional)"></textarea>
                    </template>
                </aside>
            </div>

            <footer class="sax-bk-f">
                <div v-if="isWhole" class="tot">
                    <b>{{ viewer.staff ? span(totalMinutes || 0) : formatMoney(totalPrice) }}</b>
                    <small>{{ lines.length }} {{ lines.length === 1 ? 'service' : 'services' }} · <template v-if="bookingWindow">{{ span(bookingWindow.to - bookingWindow.from) }} · {{ fromTo(bookingWindow.from, bookingWindow.to) }}</template><template v-else>{{ span(0) }}</template></small>
                </div>
                <div v-else class="tot">
                    <b>{{ viewer.staff ? span(existingMinutes + totalMinutes) : formatMoney(existingPrice + totalPrice) }}</b>
                    <small>{{ existing.length }} booked + {{ lines.length }} new<template v-if="bookingWindow"> · {{ fromTo(bookingWindow.from, bookingWindow.to) }}</template></small>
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
import TimeInput from './TimeInput.vue'
import { calendarApi, errorMessage, formatMoney, pageConfig } from './api.js'
import { addDays, appointmentDate, busyStretches, CHECKED_IN, clock, dayLabel, fromTo, hm, initials, minutesOf, offStretches, openingHours, overlapping, RELEASED, salonHours, servicePayload, span, staffColour, startTimes, STATUS, timeRange, windowOf } from './calendar.js'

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
/** A finished appointment reopened with "edit completed": put right as it happened, and its sale follows. */
const isFinished = computed(() => isEdit.value && props.appointment.status === 'completed')
/** Finished and billed on a completed sale: it stays finished. Any other finished one may move back. */
const isBilled = computed(() => isFinished.value && props.appointment.sale?.status === 'completed')
/** Checked out into a draft sale: moving back from finished deletes that draft. */
const draftSale = computed(() => (isFinished.value && props.appointment.sale?.status === 'draft' ? props.appointment.sale : null))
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

const bookingDate = ref(props.appointment ? appointmentDate(props.appointment) : props.initialDate < props.today ? props.today : props.initialDate)

/**
 * The services being booked. Each has its own time: `from` is its start in
 * minutes of the booking's day. An `auto` line has not been given one, so it
 * follows the lines above it. An edited booking opens as it was saved.
 */
const lines = ref(
    isEdit.value
        ? props.appointment.items.map((item, index, all) => {
              const { from, to } = windowOf(item, bookingDate.value)
              return {
                  id: item.id,
                  service_id: item.service_id,
                  name: item.name,
                  minutes: to - from,
                  price: item.price,
                  employee_id: item.employee_id,
                  employee: item.employee,
                  from,
                  auto: index > 0 && item.start === all.slice(0, index).map((above) => above.end).sort().at(-1),
              }
          })
        : []
)
const status = ref(isEdit.value ? props.appointment.status : 'pending')
/** Booked and Confirmed have their own buttons; "More" holds the rest: a walk-in may start checked in, and an edited booking may also be released. */
const otherStatuses = computed(() => (isFinished.value ? [...CHECKED_IN, 'completed', ...RELEASED] : isEdit.value ? [...CHECKED_IN, ...RELEASED] : CHECKED_IN))
const isOtherStatus = computed(() => !['pending', 'confirmed'].includes(status.value))
const notes = ref((isEdit.value && props.appointment.notes) || '')
const dayAppointments = ref([])
/** The booking day's salon hours and who is on duty (CalendarService::availability); null until read. */
const dayDuty = ref(null)
const saving = ref(false)

/** Where an edited booking's services were saved: a line left there keeps its place even if the roster changed since. */
const savedLines = new Map(isEdit.value ? lines.value.map((line) => [line.id, `${line.employee_id}@${line.from}+${line.minutes}`]) : [])
const savedDate = isEdit.value ? appointmentDate(props.appointment) : null
const untouched = (line, employeeId) => !!line?.id && bookingDate.value === savedDate && savedLines.get(line.id) === `${employeeId}@${line.from}+${line.minutes}`

/** A finished appointment is put right as it happened, and a released one holds nobody: duty does not apply. */
const dutyApplies = computed(() => !isFinished.value && !RELEASED.includes(status.value))

/** When an employee is not on duty that day: salon closed, off, off duty or on a break, as busy stretches. */
const offFor = (employeeId) =>
    dutyApplies.value && dayDuty.value
        ? offStretches(dayDuty.value.hours, dayDuty.value.duty[employeeId], 0, 2880).map((stretch) => ({ ...stretch, who: stretch.label, off: true }))
        : []

/** "The salon is closed on Fri 8 Jan (Eid)." when it is. */
const closedNote = computed(() => {
    const day = dayDuty.value?.hours
    if (!dutyApplies.value || !day || salonHours(day)) return ''
    return `The salon is closed on ${dayLabel(bookingDate.value, { weekday: 'short', day: 'numeric', month: 'short' })}${day.holiday ? ` (${day.holiday})` : ''}. Pick another day.`
})

const title = computed(() => {
    if (props.appointment) {
        const a = props.appointment
        return `${a.customer.name || 'Walk-in'} · ${timeRange(a)}`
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
            count: card.variants.reduce((sum, v) => sum + (chosen.value.get(v.id) ?? 0), 0),
            booked: card.variants.some((v) => existingServiceIds.value.has(v.id)),
        }
    })
})

const pickerFamily = ref(null)

/** A card with a single service (plain, or a family's lone size) adds it straight away; several ask which one. Every tap adds one more: a group of clients can each have the same service. */
function tapCard(card) {
    if (card.variants.length === 1) {
        addService(card.variants[0])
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

/** A size from the picker joins the lines, again if it is already there; remove one with the line's ×. */
function pickVariant(variant) {
    pickerFamily.value = null
    if (!variant) return
    addService(services.value.find((service) => service.id === variant.id) ?? variant)
}

/** How many times each service is on the booking. */
const chosen = computed(() => lines.value.reduce((counts, line) => counts.set(line.service_id, (counts.get(line.service_id) ?? 0) + 1), new Map()))
/** What the appointment already holds (add-services mode): shown beside the new lines and tagged on the service cards. */
const existing = computed(() => (isWhole.value ? [] : (props.appointment.items ?? [])))
const existingServiceIds = computed(() => new Set(existing.value.map((item) => item.service_id)))
const existingMinutes = computed(() => existing.value.reduce((sum, item) => sum + (item.minutes ?? 0), 0))
const existingPrice = computed(() => existing.value.reduce((sum, item) => sum + (item.price ?? 0), 0))
const totalMinutes = computed(() => lines.value.reduce((sum, line) => sum + line.minutes, 0))
const totalPrice = computed(() => lines.value.reduce((sum, line) => sum + (line.price ?? 0), 0))

/** From the first service to the last, counting those already booked when adding; null while there is none. */
const bookingWindow = computed(() => {
    const windows = [
        ...existing.value.map((item) => windowOf(item, bookingDate.value)),
        ...lines.value.filter((line) => line.from !== null).map((line) => ({ from: line.from, to: line.from + line.minutes })),
    ]
    return windows.length ? { from: Math.min(...windows.map((w) => w.from)), to: Math.max(...windows.map((w) => w.to)) } : null
})

/**
 * When an employee is taken that day: by other bookings, and by the other
 * services of this one. While a line's time is being chosen, the lines that
 * follow it do not count: they move along.
 */
const busyFor = (employeeId, line = null, choosing = false) => {
    if (!employeeId || RELEASED.includes(status.value)) return []
    const position = lines.value.indexOf(line)
    const own = lines.value.filter(
        (other, index) => other !== line && other.employee_id === employeeId && other.from !== null && !(choosing && other.auto && index > position)
    )
    return [
        ...busyStretches(dayAppointments.value, employeeId, bookingDate.value, isEdit.value ? props.appointment.id : null),
        ...own.map((other) => ({ from: other.from, to: other.from + other.minutes, who: other.name })),
        ...(choosing || !untouched(line, employeeId) ? offFor(employeeId) : []),
    ]
}

const employeeOf = (line) => (props.viewer.staff ? props.viewer.id : line.employee_id)

/**
 * What else the line's employee (or another one) has on during it, or undefined.
 * Time off counts only when the service would start in it: running on into a
 * break or past their hours is extra hours (extraFor).
 */
function clashFor(line, employeeId = employeeOf(line)) {
    if (line.from === null) return undefined
    const taken = busyFor(employeeId, line)
    return overlapping(taken.filter((stretch) => !stretch.off), line.from, line.from + line.minutes) ?? overlapping(taken.filter((stretch) => stretch.off), line.from, line.from + 1)
}

/** The time off a service runs on into after starting on duty (extra hours, allowed), or undefined. */
function extraFor(line) {
    if (line.from === null || clashFor(line)) return undefined
    return overlapping(offFor(employeeOf(line)), line.from, line.from + line.minutes)
}

/** "Runs into Aisha's break 15:00 – 15:30 · extra hours" for each line that does, else ''. */
const lineExtras = computed(() =>
    lines.value.map((line) => {
        const off = extraFor(line)
        return off ? `Runs into ${staffName(line).split(' ')[0]}'s ${off.label.toLowerCase()} ${fromTo(off.from, off.to)} · extra hours` : ''
    })
)

const lineProblems = computed(() =>
    lines.value.map((line) => {
        if (!props.viewer.staff && !line.employee_id) {
            return staffFor(line).length ? 'Choose who does this service.' : 'No one here can take this service.'
        }
        if (line.from === null) return 'No times left that day. Pick another one.'
        const clash = clashFor(line)
        if (clash?.off) return clash.kind === 'closed' && closedNote.value ? closedNote.value : `${staffName(line).split(' ')[0]} is not on duty ${fromTo(clash.from, clash.to)} (${clash.who.toLowerCase()})`
        return clash ? `${staffName(line).split(' ')[0]} is busy ${fromTo(clash.from, clash.to)} with ${clash.who}` : ''
    })
)

const nowMinutes = () => {
    const now = new Date()
    return now.getHours() * 60 + now.getMinutes()
}

/** Today's times that have passed are not offered, except to a finished appointment being put right. */
const startsFromNow = () => bookingDate.value === props.today && !isFinished.value

/**
 * Start times for one service inside the salon's hours that day, as far apart
 * as it is long, around what its employee already has and when they are off
 * duty. A closed day offers none.
 */
function slotsFor(line) {
    if (closedNote.value) return []
    const { open, close } = salonHours(dayDuty.value?.hours) ?? openingHours(pageConfig.workingHours, bookingDate.value)
    const first = startsFromNow() ? Math.max(open, Math.ceil((nowMinutes() + 1) / 30) * 30) : open
    const busy = busyFor(employeeOf(line), line, true)
    const list = startTimes({ first, last: Math.max(open, close - line.minutes), length: line.minutes, busy })

    // The time it has now stays on offer when it falls between the steps.
    if (line.from !== null && line.from < 1440 && !list.some((slot) => minutesOf(slot.time) === line.from)) {
        const clash = clashFor(line)
        list.push({ time: hm(line.from), state: clash?.off ? 'off' : clash ? 'busy' : '' })
        list.sort((x, y) => x.time.localeCompare(y.time))
    }
    return list
}

/** The next two weeks, plus the chosen day when it lies outside them. */
const dayChoices = computed(() => {
    const days = Array.from({ length: 14 }, (_, i) => addDays(props.today, i))
    return days.includes(bookingDate.value) ? days : [...days, bookingDate.value].sort()
})

const hint = computed(() => {
    if (isWhole.value && !client.value) return 'Pick a client'
    if (!lines.value.length) return 'Add at least one service'
    if (!props.viewer.staff && lines.value.some((line) => !line.employee_id)) return 'Choose staff for each service'
    if (closedNote.value) return 'The salon is closed that day'
    if (lineProblems.value.some(Boolean)) return 'Resolve the clash'
    return ''
})
const ready = computed(() => !hint.value)

/** Gives a service its own start; a tap on an offered time also closes the choice. */
function setStart(line, minutes, close = false) {
    line.from = minutes
    line.auto = false
    if (close) line.timing = false
}

/** Stretches or shortens a service; an end before its start means the next day. */
function setEnd(line, minutes) {
    if (line.from === null) return
    line.minutes = (minutes - line.from + 2880) % 1440 || 1440
}

/** The first start that works for the line's employee (from 10:00 on a later day), or null when the day is full. */
function firstStart(line) {
    const free = slotsFor(line).filter((slot) => !slot.state)
    const preferred = bookingDate.value === props.today ? null : free.find((slot) => slot.time >= '10:00')
    const slot = preferred ?? free[0]
    return slot ? minutesOf(slot.time) : null
}

/** Where a line goes that was given no time: after the lines above it, once its employee is free. */
function nextStart(line, above) {
    const ends = above.filter((other) => other.from !== null).map((other) => other.from + other.minutes)
    if (!ends.length && isWhole.value) return firstStart(line)
    const busy = busyFor(employeeOf(line), line)
    let from = ends.length ? Math.max(...ends) : windowOf(props.appointment, bookingDate.value).to
    for (let clash; (clash = overlapping(busy, from, from + line.minutes)); ) from = Math.ceil(clash.to / 5) * 5
    return from
}

/** Places the lines that were given no time of their own. */
function settleTimes() {
    const waiting = lines.value.filter((line) => line.auto)
    waiting.forEach((line) => (line.from = null))
    lines.value.forEach((line, index) => {
        if (waiting.includes(line)) line.from = nextStart(line, lines.value.slice(0, index))
    })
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
    const from = nextStart(line, lines.value)
    return staffFor(line).map((member) => {
        const wholeDay = offFor(member.id).find((stretch) => stretch.from === 0 && stretch.to === 2880)
        const clash = wholeDay ?? (from === null ? undefined : overlapping(busyFor(member.id), from, from + line.minutes))
        return {
            ...member,
            away: !!clash?.off,
            busy: !clash ? '' : wholeDay ? clash.who : clash.off ? `${clash.who} ${fromTo(clash.from, clash.to)}` : `Busy ${fromTo(clash.from, clash.to)}`,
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
    const [removed] = lines.value.splice(index, 1)
    // The booking keeps its start when its first service goes.
    const first = lines.value[0]
    if (index === 0 && first?.auto && !removed.auto) Object.assign(first, { from: removed.from, auto: false })
}

let nextUid = 0

/** Adds one line of the service, asking who does it when several may. */
function addService(service) {
    const label = variantLabel(service)
    const name = label ? `${service.family_name || service.name} · ${label}` : service.name
    const line = { service_id: service.id, name, minutes: service.minutes, price: service.price, category: service.category, employee_id: null, from: null, auto: true, uid: `new-${++nextUid}` }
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

/** A new day keeps the times that were picked, unless they have already passed. */
function changeDay() {
    if (startsFromNow()) lines.value.forEach((line) => (line.auto ||= line.from < nowMinutes()))
    loadDay()
}

async function loadDay() {
    try {
        const day = bookingDate.value
        const data = await calendarApi.data(day, day)
        if (day !== bookingDate.value) return
        dayAppointments.value = data.appointments
        dayDuty.value = { hours: data.hours?.[day], duty: Object.fromEntries(Object.entries(data.duty ?? {}).map(([id, dates]) => [id, dates[day]])) }
        if (!isEdit.value || bookingDate.value !== appointmentDate(props.appointment)) settleTimes()
    } catch {
        dayAppointments.value = []
        dayDuty.value = null
    }
}

async function save() {
    if (!ready.value || saving.value) return
    saving.value = true
    const items = lines.value.map((line) => servicePayload(bookingDate.value, line))
    const overtime = lineExtras.value.some(Boolean)
    const whole = { account_id: client.value?.id, date: bookingDate.value, start_time: hm(bookingWindow.value.from), status: status.value, notes: notes.value || null, items, overtime }
    try {
        const response = await {
            new: () => calendarApi.book(whole),
            edit: () => calendarApi.update(props.appointment.id, whole),
            add: () => calendarApi.addServices(props.appointment.id, items, { overtime }),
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
watch(bookingDate, changeDay)
watch(
    () => lines.value.map((line) => [line.service_id, line.employee_id, line.minutes, line.auto ? '' : line.from].join(':')).join(','),
    settleTimes
)

onMounted(async () => {
    document.addEventListener('keydown', onKey)
    window.addEventListener('AddToCustomerSelectBox', onClientCreated)
    if (isWhole.value) {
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
