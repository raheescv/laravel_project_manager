<template>
    <section class="tkx-report">
        <div class="tkx-card tkx-rep-deck">
            <label class="tkx-inp tkx-search">
                <i class="fa fa-search"></i>
                <input v-model="filters.search" placeholder="Search tickets…" type="search">
            </label>
            <label class="tkx-inp">
                <span class="tkx-dot" :style="{ '--c': filters.status ? statusOf(filters.status).color : 'var(--mute)' }"></span>
                <select v-model="filters.status" aria-label="Status">
                    <option value="">All statuses</option>
                    <option v-for="s in statuses" :key="s.key" :value="s.key">{{ s.label }}</option>
                </select>
            </label>
            <label class="tkx-inp">
                <i class="fa fa-signal"></i>
                <select v-model="filters.priority" aria-label="Priority">
                    <option value="">Any priority</option>
                    <option v-for="p in PRIORITIES" :key="p.key" :value="p.key">{{ p.label }}</option>
                </select>
            </label>
            <label class="tkx-inp">
                <i class="fa fa-th-large"></i>
                <select v-model="filters.group" aria-label="Group">
                    <option value="">All groups</option>
                    <option :value="NO_GROUP">No group</option>
                    <option v-for="g in groupOptions" :key="g" :value="g">{{ g }}</option>
                </select>
            </label>
            <div class="tkx-inp tkx-range" title="Created between">
                <i class="fa fa-calendar"></i>
                <input v-model="filters.from_date" type="date" aria-label="Created from">
                <span class="to">–</span>
                <input v-model="filters.to_date" type="date" aria-label="Created to">
            </div>
            <button type="button" class="tkx-btn icon" title="Reset filters" @click="Object.assign(filters, defaults())"><i class="fa fa-refresh" :class="{ 'tkx-spin': loading }"></i></button>
        </div>

        <div class="tkx-card tkx-rep-sheet">
            <div ref="scroller" class="tkx-rep-scroll" :class="{ 'is-loading': loading && loaded }">
                <table class="tkx-rep-table">
                    <thead>
                        <tr>
                            <th v-for="c in COLUMNS" :key="c.key" :class="c.class" :aria-sort="sort.by === c.sort ? (sort.direction === 'asc' ? 'ascending' : 'descending') : null">
                                <button v-if="c.sort" type="button" :class="{ on: sort.by === c.sort }" @click="sortBy(c)">
                                    {{ c.label }} <i class="fa" :class="sort.by === c.sort ? (sort.direction === 'asc' ? 'fa-sort-asc' : 'fa-sort-desc') : 'fa-sort'"></i>
                                </button>
                                <template v-else>{{ c.label }}</template>
                            </th>
                        </tr>
                    </thead>
                    <tbody v-if="!loaded">
                        <tr v-for="n in 8" :key="n"><td :colspan="COLUMNS.length"><div class="tkx-skel" style="height: 20px"></div></td></tr>
                    </tbody>
                    <tbody v-else>
                        <tr v-for="t in rows" :key="t.id" class="tkx-rep-row" @click="openTicket(t.id)">
                            <td class="num">#{{ t.id }}</td>
                            <td class="title">
                                <button type="button" @click.stop="openTicket(t.id)">{{ t.title }}</button>
                                <span v-if="t.comments_count" :title="`${t.comments_count} comments`"><i class="fa fa-comments-o"></i> {{ t.comments_count }}</span>
                                <span v-if="t.attachments_count" :title="`${t.attachments_count} attachments`"><i class="fa fa-paperclip"></i> {{ t.attachments_count }}</span>
                            </td>
                            <td><span class="st"><span class="tkx-dot" :style="{ '--c': statusOf(t.status).color }"></span>{{ statusOf(t.status).label }}</span></td>
                            <td>
                                <span v-if="priorityOf(t.priority)" class="tkx-prio" :style="{ '--c': priorityOf(t.priority).color }"><i class="fa" :class="priorityOf(t.priority).icon"></i>{{ priorityOf(t.priority).label }}</span>
                                <span v-else class="none">—</span>
                            </td>
                            <td>
                                <span v-if="t.group" class="tkx-gtag" :style="{ '--g': groupColor(t.group) }"><span>{{ t.group }}</span></span>
                                <span v-else class="none">—</span>
                            </td>
                            <td>{{ t.creator || '—' }}</td>
                            <td class="date" :title="formatDate(t.created_at, true)">{{ formatDate(t.created_at) }}</td>
                            <td class="date" :title="`${formatDate(t.updated_at, true)}${t.updater ? ` by ${t.updater}` : ''}`">{{ formatDate(t.updated_at) }}</td>
                        </tr>
                        <tr v-if="!rows.length"><td :colspan="COLUMNS.length"><div class="tkx-empty">No tickets match these filters.</div></td></tr>
                    </tbody>
                </table>
            </div>
            <footer class="tkx-rep-foot">
                <span>{{ total ? `${firstRow}–${firstRow + rows.length - 1} of ${total}` : '0 tickets' }}</span>
                <label class="tkx-inp">
                    <select v-model.number="perPage" aria-label="Rows per page">
                        <option v-for="n in PAGE_SIZES" :key="n" :value="n">{{ n }} rows</option>
                    </select>
                </label>
                <span class="sp"></span>
                <button type="button" class="tkx-btn icon" :disabled="page <= 1 || loading" aria-label="Previous page" @click="goTo(page - 1)"><i class="fa fa-chevron-left"></i></button>
                <span>Page {{ page }} of {{ lastPage }}</span>
                <button type="button" class="tkx-btn icon" :disabled="page >= lastPage || loading" aria-label="Next page" @click="goTo(page + 1)"><i class="fa fa-chevron-right"></i></button>
            </footer>
        </div>

        <TicketDetail v-if="detailId" ref="detailPanel" :key="detailId" :ticket-id="detailId" :groups="allGroups" :permissions="permissions" @close="detailId = null" @changed="load" />
    </section>
</template>

<script setup>
import { computed, onActivated, onBeforeUnmount, onDeactivated, reactive, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import { errorMessage, ticketApi } from './api.js'
import TicketDetail from './TicketDetail.vue'
import { CLOSED, formatDate, groupColor, NO_GROUP, PRIORITIES, priorityOf, setStatuses, statuses, statusOf } from './ticketMeta.js'

const props = defineProps({
    permissions: { type: Object, required: true },
    /** Filters handed over by the board's Closed rail. */
    preset: { type: Object, default: null },
})

/** Mirrors TicketController::REPORT_PAGE_SIZES. */
const PAGE_SIZES = [25, 50, 100]
/** `sort` is the server's sort key; `first` is the direction the first click gives. */
const COLUMNS = [
    { key: 'id', label: '#', sort: 'id', first: 'desc' },
    { key: 'title', label: 'Title', sort: 'title', first: 'asc', class: 'title' },
    { key: 'status', label: 'Status' },
    { key: 'priority', label: 'Priority', sort: 'priority', first: 'desc' },
    { key: 'group', label: 'Group', sort: 'group', first: 'asc' },
    { key: 'creator', label: 'Reported by' },
    { key: 'created', label: 'Created', sort: 'created_at', first: 'desc' },
    { key: 'updated', label: 'Last updated', sort: 'updated_at', first: 'desc' },
]
const defaults = () => ({ search: '', status: CLOSED, priority: '', group: '', from_date: '', to_date: '' })

const toast = useToast()
const filters = reactive(defaults())
const sort = reactive({ by: 'updated_at', direction: 'desc' })
const perPage = ref(PAGE_SIZES[0])
const page = ref(1)
const lastPage = ref(1)
const total = ref(0)
const rows = ref([])
const allGroups = ref([])
const loading = ref(false)
const loaded = ref(false)
const detailId = ref(null)
const detailPanel = ref(null)
const scroller = ref(null)

let controller = null
let debounce = null
let liveReload = null

const firstRow = computed(() => (page.value - 1) * perPage.value + 1)
/** Keep a group picked on the board selectable even when its last ticket has since moved out of it. */
const groupOptions = computed(() => (['', NO_GROUP, ...allGroups.value].includes(filters.group) ? allGroups.value : [filters.group, ...allGroups.value]))

async function load() {
    controller?.abort()
    const request = (controller = new AbortController())
    loading.value = true
    try {
        const { data } = await ticketApi.report({ ...filters, sort: sort.by, direction: sort.direction, per_page: perPage.value, page: page.value }, request.signal)
        setStatuses(data.statuses)
        allGroups.value = data.all_groups
        lastPage.value = data.last_page
        if (page.value > data.last_page) {
            page.value = data.last_page
            return load()
        }
        rows.value = data.rows
        total.value = data.total
        loaded.value = true
    } catch (error) {
        const message = errorMessage(error)
        if (message) toast.error(message)
    } finally {
        if (controller === request) loading.value = false
    }
}

function loadFromStart() {
    page.value = 1
    if (scroller.value) scroller.value.scrollTop = 0
    load()
}

watch(() => props.preset, (preset) => {
    if (preset) Object.assign(filters, defaults(), preset)
}, { immediate: true })

watch(() => ({ ...filters }), (next, prev) => {
    clearTimeout(debounce)
    debounce = setTimeout(loadFromStart, next.search !== prev.search ? 300 : 0)
})
watch(perPage, loadFromStart)

function sortBy(column) {
    const direction = sort.by === column.sort ? (sort.direction === 'asc' ? 'desc' : 'asc') : column.first
    Object.assign(sort, { by: column.sort, direction })
    loadFromStart()
}

function goTo(next) {
    page.value = next
    if (scroller.value) scroller.value.scrollTop = 0
    load()
}

function openTicket(id) {
    detailId.value = id
}

/** A change made elsewhere, passed on by the board, which holds the live channel. */
function onActivity({ action, ticketId }) {
    clearTimeout(liveReload)
    liveReload = setTimeout(load, 400)
    if (!detailId.value || (ticketId && ticketId !== detailId.value)) return
    if (action === 'deleted') {
        toast.info(`#${ticketId} was deleted elsewhere.`)
        detailId.value = null
    } else if (ticketId || action === 'resync') {
        detailPanel.value?.refresh()
    }
}

defineExpose({ onActivity })

function stopTimers() {
    clearTimeout(debounce)
    clearTimeout(liveReload)
}

onActivated(load)
onDeactivated(() => {
    stopTimers()
    detailId.value = null
})
onBeforeUnmount(stopTimers)
</script>

<style>
.tkx-report { flex: 1; min-height: 0; display: flex; flex-direction: column; gap: 10px; padding: 14px 18px; }
.tkx-rep-deck { flex: none; display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding: 8px; }
.tkx-rep-deck .tkx-search { flex: 1; min-width: 180px; }
.tkx-rep-sheet { flex: 0 1 auto; min-height: 0; display: flex; flex-direction: column; overflow: hidden; }
.tkx-rep-scroll { flex: 0 1 auto; min-height: 0; overflow: auto; scrollbar-width: thin; transition: opacity .15s; }
.tkx-rep-scroll.is-loading { opacity: .55; }
.tkx-rep-table { width: 100%; min-width: 940px; border-collapse: separate; border-spacing: 0; font-size: 13px; }
.tkx-rep-table th { position: sticky; top: 0; z-index: 1; padding: 9px 12px; text-align: start; white-space: nowrap; background: var(--surf-2); border-bottom: 1px solid var(--line); color: var(--mute); font-size: 12px; font-weight: 600; }
.tkx-rep-table th button { border: 0; background: transparent; padding: 0; color: inherit; font: inherit; cursor: pointer; }
.tkx-rep-table th button .fa { margin-inline-start: 3px; opacity: .45; }
.tkx-rep-table th button:hover, .tkx-rep-table th button.on { color: var(--acc-ink); }
.tkx-rep-table th button.on .fa { opacity: 1; }
.tkx-rep-table td { padding: 9px 12px; border-bottom: 1px solid var(--line); color: var(--ink); vertical-align: middle; }
.tkx-rep-table tbody tr:last-child td { border-bottom: 0; }
.tkx-rep-table .tkx-rep-row { cursor: pointer; }
.tkx-rep-table .tkx-rep-row:hover td { background: var(--acc-soft); }
.tkx-rep-table th.title { width: 40%; }
.tkx-rep-table .num { color: var(--mute); font-variant-numeric: tabular-nums; white-space: nowrap; }
.tkx-rep-table td.title button { border: 0; background: transparent; padding: 0; margin-inline-end: 8px; color: var(--ink); font: inherit; font-weight: 500; text-align: start; cursor: pointer; overflow-wrap: anywhere; }
.tkx-rep-table .tkx-rep-row:hover td.title button { color: var(--acc-ink); }
.tkx-rep-table td.title > span { margin-inline-end: 8px; color: var(--mute); font-size: 11.5px; white-space: nowrap; }
.tkx-rep-table .st { display: inline-flex; align-items: center; gap: 7px; white-space: nowrap; }
.tkx-rep-table .tkx-gtag { max-width: 180px; }
.tkx-rep-table .none { color: var(--mute); }
.tkx-rep-table .date { white-space: nowrap; font-variant-numeric: tabular-nums; }
.tkx-rep-foot { flex: none; display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 8px 12px; border-top: 1px solid var(--line); color: var(--mute); font-size: 12.5px; }
.tkx-rep-foot .sp { flex: 1; }
.tkx-rep-foot .tkx-inp { height: 30px; }

@media (max-width: 767px) {
    .tkx-report { padding: 10px; gap: 8px; }
    .tkx-rep-deck { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 6px; padding: 6px; }
    .tkx-rep-deck .tkx-search, .tkx-rep-deck .tkx-range { grid-column: 1 / -1; min-width: 0; }
    .tkx-rep-deck .tkx-range { order: 1; }
    .tkx-rep-deck .tkx-range input { flex: 1; width: auto; }
}
</style>
