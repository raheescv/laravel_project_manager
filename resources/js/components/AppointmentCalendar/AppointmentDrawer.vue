<template>
    <div class="sax-overlay" @click.self="$emit('close')">
        <aside class="sax-drawer" :class="[status.key, { wide: showHistory }]" role="dialog" aria-label="Appointment details">
            <ClientHistory v-if="showHistory" :appointment="appointment" @back="showHistory = false" @close="$emit('close')" />
            <template v-else>
            <header class="sax-dh">
                <div class="dh-top">
                    <span class="sax-pill" :class="status.key">{{ status.label }}</span>
                    <button type="button" class="sax-ibtn" title="Close" @click="$emit('close')"><i class="fa fa-times"></i></button>
                </div>
                <div class="big">{{ timeRange(appointment) }}</div>
                <div class="sub">{{ dayLabel(appointment.start.slice(0, 10), { weekday: 'long', day: 'numeric', month: 'long' }) }} · {{ span(minutes) }}</div>
                <div class="sax-by-list">
                    <div v-for="group in staffGroups" :key="group.id" class="sax-by">
                        <span class="sax-av" :style="{ '--c': staffColour(group.id) }">{{ initials(group.name) }}</span>
                        <div>
                            <div class="nm">{{ group.name }}</div>
                            <div class="rl">{{ group.services }}</div>
                        </div>
                    </div>
                </div>
            </header>

            <div class="sax-db">
                <section class="sax-sec">
                    <h5>Client</h5>
                    <div class="sax-cust">
                        <span class="sax-av muted">{{ initials(appointment.customer.name || 'Walk in') }}</span>
                        <b>{{ appointment.customer.name || 'Walk-in' }}</b>
                        <button type="button" class="sax-tbtn sax-histbtn" title="Earlier services, dates and staff" @click="showHistory = true"><i class="fa fa-history"></i>History</button>
                    </div>
                    <div v-if="viewer.staff" class="sax-locked">
                        <i class="fa fa-lock"></i>
                        <div>Phone number and contact details are hidden for staff. Ask reception if you need to reach the client.</div>
                    </div>
                    <div v-else-if="hasPhone" class="sax-phone">
                        <i class="fa fa-phone"></i>
                        <span>{{ appointment.customer.mobile }}</span>
                        <a class="sax-ibtn" :href="`tel:${appointment.customer.mobile}`" title="Call"><i class="fa fa-phone"></i></a>
                        <a class="sax-ibtn" :href="whatsApp" target="_blank" rel="noopener" title="WhatsApp"><i class="fa fa-whatsapp"></i></a>
                    </div>
                </section>

                <section class="sax-sec">
                    <h5>Services</h5>
                    <div v-for="item in appointment.items" :key="item.id" class="sax-svrow">
                        <span class="si"><i class="fa fa-scissors"></i></span>
                        <span class="sn">{{ item.name }}<small>{{ [viewer.staff ? '' : item.employee, `${item.minutes} min`].filter(Boolean).join(' · ') }}</small></span>
                        <span class="sd">{{ timeRange(item) }}</span>
                        <span v-if="item.price !== null" class="sp">{{ formatMoney(item.price) }}</span>
                    </div>
                    <div v-if="!viewer.staff" class="sax-svtot"><span>Total</span><span>{{ formatMoney(total) }}</span></div>
                </section>

                <section v-if="appointment.notes" class="sax-sec">
                    <h5>Notes</h5>
                    <div class="sax-note">{{ appointment.notes }}</div>
                </section>
            </div>

            <footer class="sax-df">
                <div v-if="moreActions.length" class="sax-pop up">
                    <button type="button" class="sax-gbtn" title="More" @click.stop="menu = !menu"><i class="fa fa-ellipsis-h"></i></button>
                    <div v-if="menu" class="sax-menu" @click.stop>
                        <button v-for="action in moreActions" :key="action.label" type="button" class="sax-menu-item" :class="action.tone" @click="run(action)">
                            <i class="fa" :class="action.icon"></i>{{ action.label }}
                        </button>
                    </div>
                </div>
                <button v-if="canAddServices" type="button" class="sax-gbtn" @click="$emit('add-services', appointment)"><i class="fa fa-plus"></i>Services</button>
                <button v-if="can.edit && next" type="button" class="sax-abtn" :class="next.key" :disabled="busy" @click="$emit('status', { id: appointment.id, status: next.status })">
                    <i class="fa" :class="busy ? 'fa-refresh fa-spin' : next.icon"></i>{{ next.label }}
                </button>
                <div v-else-if="appointment.status === 'completed'" class="sax-donebar"><i class="fa fa-flag-checkered"></i>Finished</div>
                <div v-else-if="isReleased" class="sax-donebar xx"><i class="fa fa-ban"></i>{{ status.label }}</div>
            </footer>
            </template>
        </aside>
    </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { formatMoney } from './api.js'
import ClientHistory from './ClientHistory.vue'
import { dayLabel, initials, lengthOf, RELEASED, span, staffColour, STATUS, timeRange } from './calendar.js'

const props = defineProps({
    appointment: { type: Object, required: true },
    viewer: { type: Object, required: true },
    can: { type: Object, required: true },
    busy: { type: Boolean, default: false },
})
const emit = defineEmits(['close', 'status', 'add-services', 'edit', 'checkout'])

const menu = ref(false)
const showHistory = ref(false)
watch(() => props.appointment.id, () => (showHistory.value = false))
const status = computed(() => STATUS[props.appointment.status] ?? STATUS.pending)
const minutes = computed(() => lengthOf(props.appointment))
const total = computed(() => props.appointment.items.reduce((sum, item) => sum + (item.price ?? 0), 0))
const isReleased = computed(() => RELEASED.includes(props.appointment.status))
/** A number worth dialling: placeholders such as "N/A" or "-" have no digits. */
const hasPhone = computed(() => String(props.appointment.customer.mobile || '').replace(/\D/g, '').length >= 5)
const whatsApp = computed(() => `https://wa.me/${String(props.appointment.customer.mobile || '').replace(/\D/g, '')}`)

const next = computed(
    () =>
        ({
            pending: { status: 'confirmed', key: 'cf', label: 'Confirm booking', icon: 'fa-check' },
            confirmed: { status: 'completed', key: 'fn', label: 'Mark as finished', icon: 'fa-flag-checkered' },
        })[props.appointment.status] ?? null
)

const canAddServices = computed(() => props.can.edit && ['pending', 'confirmed'].includes(props.appointment.status))

const staffGroups = computed(() => {
    const groups = new Map()
    props.appointment.items.forEach((item) => {
        const group = groups.get(item.employee_id) ?? { id: item.employee_id, name: item.employee || 'Staff', services: [] }
        group.services.push(item.name)
        groups.set(item.employee_id, group)
    })
    return [...groups.values()].map((group) => ({ ...group, services: group.services.join(' · ') }))
})

const moreActions = computed(() => {
    const actions = []
    const status = props.appointment.status
    if (props.can.checkout && !isReleased.value) {
        actions.push({ label: status === 'completed' ? 'Open sale / checkout' : 'Checkout to sale', icon: 'fa-shopping-cart', run: () => emit('checkout', props.appointment.id) })
    }
    if (props.can.edit && !props.viewer.staff && status !== 'completed') {
        actions.push({ label: 'Edit details', icon: 'fa-pencil', run: () => emit('edit', props.appointment) })
    }
    if (props.can.edit && !props.viewer.staff) {
        if (status !== 'pending' && status !== 'completed') actions.push({ label: 'Back to booked', icon: 'fa-undo', run: () => emit('status', { id: props.appointment.id, status: 'pending' }) })
        if (!isReleased.value && status !== 'completed') {
            actions.push({ label: 'No response', icon: 'fa-phone', tone: 'warn', run: () => emit('status', { id: props.appointment.id, status: 'no response' }) })
            actions.push({ label: 'Cancel appointment', icon: 'fa-ban', tone: 'bad', run: () => emit('status', { id: props.appointment.id, status: 'cancelled' }) })
        }
    }
    return actions
})

function run(action) {
    menu.value = false
    action.run()
}

const closeMenu = () => (menu.value = false)
const onKey = (event) => {
    if (event.key !== 'Escape') return
    if (showHistory.value) showHistory.value = false
    else emit('close')
}
onMounted(() => {
    document.addEventListener('click', closeMenu)
    document.addEventListener('keydown', onKey)
})
onBeforeUnmount(() => {
    document.removeEventListener('click', closeMenu)
    document.removeEventListener('keydown', onKey)
})
</script>
