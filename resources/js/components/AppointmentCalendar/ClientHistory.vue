<template>
    <div class="sax-history">
        <header class="sax-dh">
            <div class="dh-top">
                <button type="button" class="sax-tbtn" @click="$emit('back')"><i class="fa fa-chevron-left"></i>Back to appointment</button>
                <button type="button" class="sax-ibtn" title="Close" @click="$emit('close')"><i class="fa fa-times"></i></button>
            </div>
            <div class="hh-who">
                <span class="sax-av muted">{{ initials(clientName) }}</span>
                <div>
                    <div class="big">{{ clientName }}</div>
                    <div class="sub">
                        Visit history<template v-if="history?.customer.mobile"> · <i class="fa fa-phone"></i> {{ history.customer.mobile }}</template>
                    </div>
                </div>
            </div>
            <div v-if="history && !history.walk_in && history.visits.length" class="sax-hstats">
                <div>
                    <span>Visits</span><b>{{ summary.visits }}</b>
                    <small>{{ [summary.upcoming ? `${summary.upcoming} upcoming` : '', summary.cancelled ? `${summary.cancelled} cancelled` : ''].filter(Boolean).join(' · ') || 'completed' }}</small>
                </div>
                <div>
                    <span>Last visit</span><b>{{ summary.last_visit ? shortDate(summary.last_visit) : '—' }}</b>
                    <small>{{ summary.last_visit ? ago(summary.last_visit) : 'none yet' }}</small>
                </div>
                <div>
                    <span>Client since</span><b>{{ summary.first_visit ? shortDate(summary.first_visit) : '—' }}</b>
                    <small>first visit</small>
                </div>
                <div v-if="summary.spent !== null">
                    <span>Spent</span><b>{{ formatMoney(summary.spent) }}</b>
                    <small>{{ summary.average !== null ? `${formatMoney(summary.average)} a visit` : '' }}</small>
                </div>
                <div>
                    <span>Favourite service</span><b>{{ summary.top_service?.name || '—' }}</b>
                    <small>{{ summary.top_service ? times(summary.top_service.count) : '' }}</small>
                </div>
                <div>
                    <span>Usual staff</span><b>{{ summary.top_staff?.name || '—' }}</b>
                    <small>{{ summary.top_staff ? times(summary.top_staff.count) : '' }}</small>
                </div>
            </div>
        </header>

        <div v-if="filterable" class="sax-hfilters">
            <label class="sax-inp">
                <i class="fa fa-search"></i>
                <input v-model="query" type="search" placeholder="Search service, staff, invoice or notes" autocomplete="off" />
            </label>
            <label class="sax-sel">
                <i class="fa fa-user"></i>
                <select v-model="staff">
                    <option value="">All staff</option>
                    <option v-for="name in staffNames" :key="name" :value="name">{{ name }}</option>
                </select>
            </label>
            <label class="sax-sel">
                <i class="fa fa-scissors"></i>
                <select v-model="service">
                    <option value="">All services</option>
                    <option v-for="name in serviceNames" :key="name" :value="name">{{ name }}</option>
                </select>
            </label>
            <div class="sax-seg">
                <button v-for="option in PERIODS" :key="option.months" type="button" :class="{ on: period === option.months }" @click="period = option.months">{{ option.label }}</button>
            </div>
            <div class="sax-seg">
                <button v-for="option in kinds" :key="option.key" type="button" :class="{ on: kind === option.key }" @click="kind = option.key">
                    {{ option.label }}<b>{{ option.count }}</b>
                </button>
            </div>
            <div class="hf-count">
                Showing <b>{{ filtered.length }}</b> of {{ history.visits.length }}
                <button v-if="filtersOn" type="button" class="sax-link" @click="clearFilters"><i class="fa fa-times"></i>Clear filters</button>
            </div>
        </div>

        <div class="sax-db">
            <div v-if="loading" class="sax-loading">
                <div v-for="n in 4" :key="n" class="sax-skel tall"></div>
            </div>
            <div v-else-if="error" class="sax-empty">
                <i class="fa fa-exclamation-triangle"></i>
                <b>Couldn't load the history</b>
                <span>{{ error }}</span>
                <button type="button" class="sax-tbtn" @click="load"><i class="fa fa-refresh"></i>Try again</button>
            </div>
            <div v-else-if="history.walk_in" class="sax-empty">
                <i class="fa fa-user-o"></i>
                <b>Walk-in client</b>
                <span>Walk-ins share one account, so there is no history to show. Book with the client's own account to keep their history.</span>
            </div>
            <div v-else-if="!history.visits.length" class="sax-empty">
                <i class="fa fa-history"></i>
                <b>First visit</b>
                <span>No earlier appointments or service sales for this client.</span>
            </div>
            <div v-else-if="!filtered.length" class="sax-empty">
                <i class="fa fa-filter"></i>
                <b>No visits match</b>
                <button type="button" class="sax-tbtn" @click="clearFilters"><i class="fa fa-times"></i>Clear filters</button>
            </div>
            <template v-else>
                <section v-for="month in months" :key="month.key" class="sax-hmonth">
                    <h5>
                        {{ month.label }}<span>{{ month.visits.length }} {{ month.visits.length === 1 ? 'visit' : 'visits' }}</span>
                    </h5>
                    <article v-for="visit in month.visits" :key="visit.key" class="sax-visit" :class="badge(visit).key">
                        <div class="vdate">
                            <b>{{ dayOf(visit.date) }}</b>
                            <span>{{ dayLabel(visit.date, { month: 'short' }) }}</span>
                            <small>{{ dayLabel(visit.date, { weekday: 'short' }) }}</small>
                        </div>
                        <div class="vbody">
                            <div class="vh">
                                <div class="vd">
                                    <b>{{ heading(visit) }}</b>
                                    <small>{{ [dayLabel(visit.date, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }), visit.branch].filter(Boolean).join(' · ') }}</small>
                                </div>
                                <span class="sax-pill" :class="badge(visit).key">{{ badge(visit).label }}</span>
                            </div>
                            <div class="sax-htable">
                                <div v-for="(line, index) in visit.services" :key="index" class="hr" :class="{ dim: !lineMatches(line) }">
                                    <span class="hs"><span class="si"><i class="fa fa-scissors"></i></span>{{ line.name || 'Service' }}</span>
                                    <span class="he">
                                        <span class="sax-av" :style="{ '--c': staffColour(line.employee_id) }">{{ initials(line.employee || '?') }}</span>{{ line.employee || 'No staff' }}
                                    </span>
                                    <span class="ht">{{ line.from && line.to ? fromTo(minutesOf(line.from), minutesOf(line.to)) : '' }}</span>
                                    <span class="hm">{{ line.minutes ? span(line.minutes) : '' }}</span>
                                    <span v-if="line.price !== null" class="hp">{{ formatMoney(line.price) }}</span>
                                </div>
                            </div>
                            <div class="vf">
                                <span v-if="visit.reference"><i class="fa fa-file-text-o"></i>Invoice {{ visit.reference }}</span>
                                <span v-if="visit.booked_by"><i class="fa fa-user-circle-o"></i>{{ visit.kind === 'sale' ? 'Sold by' : 'Booked by' }} {{ visit.booked_by }}</span>
                                <b v-if="visit.total !== null" class="vt">Total {{ formatMoney(visit.total) }}</b>
                            </div>
                            <div v-if="visit.notes" class="sax-note"><i class="fa fa-sticky-note-o"></i> {{ visit.notes }}</div>
                        </div>
                    </article>
                </section>
                <button v-if="filtered.length > shown" type="button" class="sax-tbtn sax-hmore" @click="shown += PAGE">
                    <i class="fa fa-chevron-down"></i>Show more ({{ filtered.length - shown }} left)
                </button>
            </template>
        </div>
    </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { calendarApi, errorMessage, formatMoney, pageConfig } from './api.js'
import { dayLabel, fromTo, initials, isoDate, minutesOf, parseDate, RELEASED, span, staffColour, STATUS } from './calendar.js'

const props = defineProps({
    appointment: { type: Object, required: true },
})
defineEmits(['back', 'close'])

/** Filters appear once a client has more visits than this. */
const FILTER_FROM = 10
const PAGE = 30
const PERIODS = [
    { months: 0, label: 'All time' },
    { months: 3, label: '3 months' },
    { months: 6, label: '6 months' },
    { months: 12, label: '1 year' },
]

const today = computed(() => pageConfig.today || isoDate(new Date()))
const history = ref(null)
const loading = ref(true)
const error = ref('')

const query = ref('')
const staff = ref('')
const service = ref('')
const period = ref(0)
const kind = ref('all')
const shown = ref(PAGE)

const clientName = computed(() => history.value?.customer.name || props.appointment.customer.name || 'Walk-in')
const summary = computed(() => history.value?.summary ?? {})
const filterable = computed(() => !loading.value && !error.value && (history.value?.visits.length ?? 0) > FILTER_FROM)
const filtersOn = computed(() => Boolean(query.value || staff.value || service.value || period.value || kind.value !== 'all'))

async function load() {
    loading.value = true
    error.value = ''
    try {
        history.value = await calendarApi.history(props.appointment.id)
    } catch (failure) {
        error.value = errorMessage(failure)
    } finally {
        loading.value = false
    }
}

/** What a visit is, for the status chips: done, still to come, called off, or a till sale. */
function kindOf(visit) {
    if (visit.kind === 'sale') return 'sale'
    if (RELEASED.includes(visit.status)) return 'cancelled'
    if (visit.status === 'completed') return 'done'
    return visit.upcoming ? 'upcoming' : 'booked'
}

const KIND_LABELS = { all: 'All', done: 'Finished', booked: 'Booked', upcoming: 'Upcoming', cancelled: 'Cancelled', sale: 'Sales' }
const kinds = computed(() => {
    const counts = (history.value?.visits ?? []).reduce((all, visit) => ({ ...all, [kindOf(visit)]: (all[kindOf(visit)] ?? 0) + 1 }), {})
    return [
        { key: 'all', label: KIND_LABELS.all, count: history.value?.visits.length ?? 0 },
        ...Object.keys(KIND_LABELS)
            .filter((key) => counts[key])
            .map((key) => ({ key, label: KIND_LABELS[key], count: counts[key] })),
    ]
})

const uniqueSorted = (values) => [...new Set(values.filter(Boolean))].sort((a, b) => a.localeCompare(b))
const staffNames = computed(() => uniqueSorted((history.value?.visits ?? []).flatMap((visit) => visit.services.map((line) => line.employee))))
const serviceNames = computed(() => uniqueSorted((history.value?.visits ?? []).flatMap((visit) => visit.services.map((line) => line.name))))

const sinceDate = computed(() => {
    if (!period.value) return ''
    const date = parseDate(today.value)
    date.setMonth(date.getMonth() - period.value)
    return isoDate(date)
})

function lineMatches(line) {
    const text = query.value.trim().toLowerCase()
    return (
        (!staff.value || line.employee === staff.value) &&
        (!service.value || line.name === service.value) &&
        (!text || [line.name, line.employee].some((value) => String(value || '').toLowerCase().includes(text)))
    )
}

const filtered = computed(() => {
    const text = query.value.trim().toLowerCase()
    return (history.value?.visits ?? []).filter((visit) => {
        if (kind.value !== 'all' && kindOf(visit) !== kind.value) return false
        if (sinceDate.value && visit.date < sinceDate.value) return false
        if ((staff.value || service.value) && !visit.services.some((line) => (!staff.value || line.employee === staff.value) && (!service.value || line.name === service.value))) return false
        if (text) {
            const haystack = [visit.reference, visit.notes, visit.booked_by, visit.branch, ...visit.services.flatMap((line) => [line.name, line.employee])].join(' ').toLowerCase()
            if (!haystack.includes(text)) return false
        }
        return true
    })
})

const months = computed(() => {
    const groups = []
    filtered.value.slice(0, shown.value).forEach((visit) => {
        const key = visit.date.slice(0, 7)
        let group = groups[groups.length - 1]
        if (!group || group.key !== key) {
            group = { key, label: dayLabel(`${key}-01`, { month: 'long', year: 'numeric' }), visits: [] }
            groups.push(group)
        }
        group.visits.push(visit)
    })
    return groups
})

watch([query, staff, service, period, kind], () => (shown.value = PAGE))

function clearFilters() {
    query.value = ''
    staff.value = ''
    service.value = ''
    period.value = 0
    kind.value = 'all'
}

function badge(visit) {
    if (visit.kind === 'sale') return { key: 'fn', label: 'Till sale' }
    const status = STATUS[visit.status] ?? STATUS.pending
    if (kindOf(visit) === 'upcoming') return { key: status.key, label: 'Upcoming' }
    return status
}

function heading(visit) {
    if (visit.time && visit.end) return fromTo(minutesOf(visit.time), minutesOf(visit.end))
    const count = visit.services.length
    return `${count} ${count === 1 ? 'service' : 'services'}`
}

const dayOf = (iso) => Number(iso.slice(8, 10))
const shortDate = (iso) => dayLabel(iso, { day: 'numeric', month: 'short', year: '2-digit' })
const times = (count) => `${count} ${count === 1 ? 'time' : 'times'}`

function ago(iso) {
    const days = Math.round((parseDate(today.value) - parseDate(iso)) / 86400000)
    if (days <= 0) return 'today'
    if (days === 1) return 'yesterday'
    if (days < 30) return `${days} days ago`
    const monthsAgo = Math.round(days / 30)
    return monthsAgo < 12 ? `${monthsAgo} ${monthsAgo === 1 ? 'month' : 'months'} ago` : `${Math.floor(monthsAgo / 12)}+ ${monthsAgo < 24 ? 'year' : 'years'} ago`
}

onMounted(load)
</script>
