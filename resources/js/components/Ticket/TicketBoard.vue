<template>
    <section class="tkx-board-view">
        <div class="tkx-card tkx-deck" :class="{ 'is-open': filtersOpen }">
            <label class="tkx-inp tkx-search">
                <i class="fa fa-search"></i>
                <input ref="searchInput" v-model="filters.search" placeholder="Search tickets…" type="search">
                <kbd class="tkx-kbd">/</kbd>
            </label>
            <button type="button" class="tkx-btn icon tkx-filter-tg" :class="{ on: activeFilterCount }" :aria-expanded="filtersOpen" title="Filters" @click="filtersOpen = !filtersOpen">
                <i class="fa fa-sliders"></i><span v-if="activeFilterCount" class="tkx-badge">{{ activeFilterCount }}</span>
            </button>
            <button v-if="permissions.create" type="button" class="tkx-btn pri icon tkx-new-sm" title="New ticket" @click="openCreate()"><i class="fa fa-plus"></i></button>

            <div class="tkx-deck-filters">
                <label class="tkx-inp tkx-status">
                    <span class="tkx-dot" :style="{ '--c': filters.status ? statusOf(filters.status).color : 'var(--mute)' }"></span>
                    <select v-model="filters.status" aria-label="Status">
                        <option value="">All statuses</option>
                        <option v-for="s in boardStatuses" :key="s.key" :value="s.key">{{ s.label }}</option>
                    </select>
                </label>
                <label class="tkx-inp tkx-priority">
                    <i class="fa" :class="filters.priority ? priorityOf(filters.priority).icon : 'fa-signal'" :style="filters.priority ? { color: priorityOf(filters.priority).color } : null"></i>
                    <select v-model="filters.priority" aria-label="Priority">
                        <option value="">Any priority</option>
                        <option v-for="p in PRIORITIES" :key="p.key" :value="p.key">{{ p.label }}</option>
                    </select>
                </label>
                <div class="tkx-inp tkx-range" title="Created between">
                    <i class="fa fa-calendar"></i>
                    <input v-model="filters.from_date" type="date" aria-label="From date">
                    <span class="to">–</span>
                    <input v-model="filters.to_date" type="date" aria-label="To date">
                </div>
                <div class="tkx-seg tkx-density" role="group" aria-label="Card view">
                    <button v-for="d in DENSITIES" :key="d.key" type="button" :class="{ on: density === d.key }" :aria-pressed="density === d.key" :title="d.hint" @click="density = d.key">
                        <i class="fa" :class="d.icon"></i> <span>{{ d.label }}</span>
                    </button>
                </div>
            </div>

            <div class="tkx-deck-end">
                <span class="tkx-live" :class="{ on: connected }" :title="connected ? 'Live — changes from other users and devices appear instantly' : 'Offline — reconnecting…'">
                    <span class="tkx-live-dot"></span> {{ connected ? 'Live' : 'Offline' }}
                </span>
                <button v-if="permissions.manage" type="button" class="tkx-btn icon" title="Manage board — add, rename or reorder columns" @click="openManager()"><i class="fa fa-cog"></i></button>
                <button type="button" class="tkx-btn icon" title="Reset filters" @click="resetFilters"><i class="fa fa-refresh" :class="{ 'tkx-spin': loading }"></i></button>
                <button v-if="permissions.create" type="button" class="tkx-btn pri tkx-new" @click="openCreate()"><i class="fa fa-plus"></i> New ticket</button>
            </div>
        </div>

        <div class="tkx-pills" role="tablist" aria-label="Groups">
            <button type="button" class="tkx-pill" :class="{ on: filters.group === '' }" @click="filters.group = ''">
                <i class="fa fa-th-large"></i> All groups <span class="ct">{{ groupTotal }}</span>
            </button>
            <button v-for="g in groups" :key="g.name ?? NO_GROUP" type="button" class="tkx-pill"
                :class="{ on: filters.group === (g.name ?? NO_GROUP) }" @click="filters.group = g.name ?? NO_GROUP">
                <span class="tkx-dot" :style="{ '--c': groupColor(g.name) }"></span>
                {{ g.name ?? 'No group' }} <span class="ct">{{ g.count }}</span>
            </button>
            <button v-if="activeGroupMissing" type="button" class="tkx-pill on" @click="filters.group = ''">
                {{ filters.group === NO_GROUP ? 'No group' : filters.group }} <span class="ct">0</span> <i class="fa fa-times"></i>
            </button>
        </div>

        <div class="tkx-cols">
            <div v-for="s in boardStatuses" :key="s.key" class="tkx-col" :class="{ 'is-drop': dropTarget === s.key }"
                :style="{ '--c': s.color, '--p': `${share(s.key)}%` }"
                @dragover.prevent="onDragOver(s.key, $event)" @dragleave="onDragLeave(s.key, $event)" @drop.prevent="onDrop(s.key)">
                <div class="tkx-col-h">
                    <span class="ic"><i class="fa" :class="s.icon"></i></span>
                    <b>{{ s.label }}</b>
                    <span class="ct">{{ columns[s.key]?.total ?? 0 }}</span>
                    <button v-if="permissions.create" type="button" class="plus" :title="`New ${s.label} ticket`" @click="openCreate(s.key)"><i class="fa fa-plus"></i></button>
                </div>
                <div class="tkx-col-b" :class="{ 'is-compact': density === 'title' }">
                    <template v-if="!loaded">
                        <div v-for="n in 3" :key="n" class="tkx-skel" :style="{ height: density === 'title' ? '42px' : '96px' }"></div>
                    </template>
                    <template v-else>
                        <TicketCard v-for="(t, i) in columns[s.key]?.tickets ?? []" :key="t.id" :ticket="t" :draggable="permissions.edit" :compact="density === 'title'"
                            :movable="permissions.edit && !dragging" :first="i === 0" :last="i === columns[s.key].tickets.length - 1" :drop-edge="dropEdge(s.key, i)"
                            @open="openTicket" @move="moveCard(t, $event)" @dragstart="dragging = $event" @dragend="endDrag" />
                        <div v-if="!(columns[s.key]?.tickets ?? []).length" class="tkx-empty">
                            {{ dragging ? 'Drop here' : 'No tickets' }}
                        </div>
                        <div v-if="(columns[s.key]?.total ?? 0) > (columns[s.key]?.tickets.length ?? 0)" class="tkx-more">
                            Showing the first {{ columns[s.key].tickets.length }} of {{ columns[s.key].total }} — narrow the filters to see the rest.
                        </div>
                    </template>
                </div>
            </div>
            <button v-if="reportStatus" type="button" class="tkx-col-closed" :class="{ 'is-drop': dropTarget === reportStatus.key }" :style="{ '--c': reportStatus.color }"
                :title="`${reportStatus.label}: ${closedTotal} — open in the report${permissions.edit ? ', or drop a ticket here' : ''}`" @click="$emit('open-report', { ...filters, status: reportStatus.key })"
                @dragover.prevent="onDragOver(reportStatus.key)" @dragleave="onDragLeave(reportStatus.key, $event)" @drop.prevent="onDrop(reportStatus.key)">
                <i class="fa" :class="reportStatus.icon"></i>
                <b>{{ closedTotal }}</b>
                <span>{{ dragging ? `Drop to move to ${reportStatus.label}` : `${reportStatus.label} · view report` }}</span>
            </button>
            <button v-if="permissions.manage && statuses.length < MAX_COLUMNS" type="button" class="tkx-col-add" @click="openManager(true)">
                <i class="fa fa-plus"></i><span>Add column</span>
            </button>
        </div>

        <TicketDetail v-if="detail.open" ref="detailPanel" :ticket-id="detail.id" :initial-status="detail.status" :groups="allGroups"
            :permissions="permissions" @close="closeDetail" @changed="reload" />
        <TicketBoardManager v-if="manager.open" ref="managerPanel" :start-adding="manager.adding" @close="manager.open = false" @changed="reload" />
    </section>
</template>

<script setup>
import { computed, defineAsyncComponent, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import { errorMessage, ticketApi } from './api.js'
import TicketCard from './TicketCard.vue'
import TicketDetail from './TicketDetail.vue'
import { boardStatuses, groupColor, NO_GROUP, PRIORITIES, priorityOf, reportStatus, setStatuses, statuses, statusOf } from './ticketMeta.js'
import { useTicketLive } from './live.js'

/** Column management is opened now and then, so its code loads on first use. */
const TicketBoardManager = defineAsyncComponent(() => import('./TicketBoardManager.vue'))

defineProps({ permissions: { type: Object, required: true } })
/** `activity` hands every change (made here or arriving live) to the report tab. */
const emit = defineEmits(['open-report', 'activity'])

const toast = useToast()
const today = () => {
    const now = new Date()
    return new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 10)
}
const monthStart = () => today().slice(0, 8) + '01'
const DENSITY_KEY = 'tkx.board.density'
/** Mirrors TicketStatus::MAX_COLUMNS. */
const MAX_COLUMNS = 12
const DENSITIES = [
    { key: 'detailed', label: 'Detailed', icon: 'fa-th-large', hint: 'Cards with group, description, image and activity' },
    { key: 'title', label: 'Title only', icon: 'fa-list', hint: 'One compact line per ticket' },
]
const defaults = () => ({ search: '', status: '', priority: '', group: '', from_date: monthStart(), to_date: today() })

const filters = reactive(defaults())
const columns = ref({})
const closedTotal = ref(0)
const groups = ref([])
const allGroups = ref([])
const loading = ref(false)
const loaded = ref(false)
const dragging = ref(null)
const dropTarget = ref(null)
/** Where in the hovered column the dragged card would land, as a card index (length = the bottom). */
const dropIndex = ref(null)
const searchInput = ref(null)
const filtersOpen = ref(false)
const detail = reactive({ open: false, id: null, status: '' })
const detailPanel = ref(null)
const manager = reactive({ open: false, adding: false })
const managerPanel = ref(null)
const density = ref(storedDensity())

/** The card view is a per-device preference; storage can be blocked, so it falls back to the detailed cards. */
function storedDensity() {
    try {
        return DENSITIES.some((d) => d.key === localStorage.getItem(DENSITY_KEY)) ? localStorage.getItem(DENSITY_KEY) : 'detailed'
    } catch {
        return 'detailed'
    }
}

watch(density, (value) => {
    try {
        localStorage.setItem(DENSITY_KEY, value)
    } catch {}
})

let controller = null
let debounce = null
let liveReload = null
/** Order saves run one after another, so quick up/down clicks reach the server in the order they were made. */
let orderQueue = Promise.resolve()

async function reload() {
    controller?.abort()
    controller = new AbortController()
    loading.value = true
    try {
        const { data } = await ticketApi.board({ ...filters }, controller.signal)
        setStatuses(data.statuses)
        columns.value = data.columns
        closedTotal.value = data.closed_total
        if (filters.status && !boardStatuses.value.some((s) => s.key === filters.status)) filters.status = ''
        groups.value = data.groups
        allGroups.value = data.all_groups
        loaded.value = true
    } catch (error) {
        const message = errorMessage(error)
        if (message) toast.error(message)
    } finally {
        loading.value = false
    }
}

watch(() => ({ ...filters }), (next, prev) => {
    clearTimeout(debounce)
    debounce = setTimeout(reload, next.search !== prev.search ? 300 : 0)
})

const activeFilterCount = computed(() => {
    const base = defaults()
    return ['status', 'priority', 'from_date', 'to_date'].filter((key) => filters[key] !== base[key]).length
})
const groupTotal = computed(() => groups.value.reduce((sum, g) => sum + g.count, 0))
const visibleTotal = computed(() => boardStatuses.value.reduce((sum, s) => sum + (columns.value[s.key]?.total ?? 0), 0))
const share = (key) => (visibleTotal.value ? Math.round(((columns.value[key]?.total ?? 0) / visibleTotal.value) * 100) : 0)
const activeGroupMissing = computed(() => filters.group !== '' && !groups.value.some((g) => (g.name ?? NO_GROUP) === filters.group))

function resetFilters() {
    Object.assign(filters, defaults())
}

function openTicket(id) {
    Object.assign(detail, { open: true, id, status: '' })
    syncTicketParam(id)
}

function closeDetail() {
    detail.open = false
    syncTicketParam(null)
}

/** Keep `?ticket={id}` in the address bar while a ticket is open, so a notification link or a refresh lands on it. */
function syncTicketParam(id) {
    const url = new URL(location.href)
    if (id) url.searchParams.set('ticket', id)
    else url.searchParams.delete('ticket')
    history.replaceState(history.state, '', url)
}

function openCreate(status = '') {
    Object.assign(detail, { open: true, id: null, status: status || boardStatuses.value[0]?.key || '' })
}

function openManager(adding = false) {
    Object.assign(manager, { open: true, adding })
}

function onDragOver(key, event = null) {
    if (!dragging.value) return
    dropTarget.value = key
    const cards = event?.currentTarget.querySelectorAll('.tkx-tcard')
    dropIndex.value = cards ? [...cards].findIndex((card) => {
        const box = card.getBoundingClientRect()
        return event.clientY < box.top + box.height / 2
    }) : null
    if (cards && dropIndex.value === -1) dropIndex.value = cards.length
}

function endDrag() {
    dragging.value = null
    dropTarget.value = null
    dropIndex.value = null
}

/** The drop marker for card `i`; none where the drop would leave the card where it already is. */
function dropEdge(key, i) {
    if (!dragging.value || dropTarget.value !== key || dropIndex.value === null) return null
    const list = columns.value[key]?.tickets ?? []
    const from = dragging.value.status === key ? list.findIndex((t) => t.id === dragging.value.id) : -1
    if (from !== -1 && (dropIndex.value === from || dropIndex.value === from + 1)) return null
    if (dropIndex.value === i) return 'before'
    return dropIndex.value === list.length && i === list.length - 1 ? 'after' : null
}

/** Save a column's card order; if the server refuses, reload the board as it really is. */
function saveOrder(key) {
    const ids = columns.value[key].tickets.map((t) => t.id)
    orderQueue = orderQueue.then(() => ticketApi.reorder(key, ids)).catch((error) => {
        toast.error(errorMessage(error))
        reload()
    })
    return orderQueue
}

/** The up/down buttons: swap the card with its neighbour. */
function moveCard(ticket, step) {
    const list = columns.value[ticket.status]?.tickets
    const from = list?.findIndex((t) => t.id === ticket.id) ?? -1
    const to = from + step
    if (from === -1 || to < 0 || to >= list.length) return
    list.splice(to, 0, ...list.splice(from, 1))
    saveOrder(ticket.status)
}

function onDragLeave(key, event) {
    if (!event.currentTarget.contains(event.relatedTarget) && dropTarget.value === key) dropTarget.value = null
}

/** Move the card at once, then confirm with the server; put it back if the server refuses. */
async function onDrop(key) {
    const ticket = dragging.value
    const index = dropIndex.value ?? 0
    endDrag()
    if (!ticket) return
    if (ticket.status === key) return dropWithin(key, ticket, index)

    const from = ticket.status
    const toReport = key === reportStatus.value?.key
    if (!columns.value[from] || (!columns.value[key] && !toReport)) return reload()
    const snapshot = JSON.parse(JSON.stringify(columns.value))
    const closedBefore = closedTotal.value
    columns.value[from].tickets = columns.value[from].tickets.filter((t) => t.id !== ticket.id)
    columns.value[from].total--
    if (toReport) {
        closedTotal.value++
    } else {
        columns.value[key].tickets.splice(index, 0, { ...ticket, status: key })
        columns.value[key].total++
    }

    try {
        await ticketApi.status(ticket.id, key)
        toast.success(`#${ticket.id} moved to ${statusOf(key).label}.`)
        if (!toReport && index > 0) saveOrder(key)
    } catch (error) {
        columns.value = snapshot
        closedTotal.value = closedBefore
        toast.error(errorMessage(error))
    }
}

/** A drag inside one column only changes the order. */
function dropWithin(key, ticket, index) {
    const list = columns.value[key]?.tickets ?? []
    const from = list.findIndex((t) => t.id === ticket.id)
    const to = index > from ? index - 1 : index
    if (from === -1 || to === from) return
    list.splice(to, 0, ...list.splice(from, 1))
    saveOrder(key)
}

/** Coalesce a burst of remote changes into one board refetch; never yank a card out from under a drag. */
function scheduleLiveReload() {
    clearTimeout(liveReload)
    liveReload = setTimeout(() => (dragging.value ? scheduleLiveReload() : reload()), 400)
}

function onLiveActivity({ action, ticket_id: ticketId }) {
    emit('activity', { action, ticketId })
    scheduleLiveReload()
    if (action === 'columns') managerPanel.value?.refresh()
    if (!detail.open || !ticketId || detail.id !== ticketId) return
    if (action === 'deleted') {
        toast.info(`#${ticketId} was deleted elsewhere.`)
        closeDetail()
    } else {
        detailPanel.value?.refresh()
    }
}

const { connected } = useTicketLive({
    onActivity: onLiveActivity,
    onResync: () => {
        scheduleLiveReload()
        emit('activity', { action: 'resync', ticketId: null })
        managerPanel.value?.refresh()
        detailPanel.value?.refresh()
    },
})

function onKey(event) {
    if (event.key === '/' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName)) {
        event.preventDefault()
        searchInput.value?.focus()
    }
}

onMounted(() => {
    reload()
    window.addEventListener('keydown', onKey)
    const linkedTicket = Number(new URLSearchParams(location.search).get('ticket'))
    if (linkedTicket > 0) openTicket(linkedTicket)
})
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKey)
    clearTimeout(liveReload)
})

defineExpose({ reload })
</script>

<style>
.tkx-board-view { flex: 1; min-height: 0; display: flex; flex-direction: column; padding: 14px 18px 0; gap: 10px; }
.tkx-deck { flex: none; padding: 8px; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
.tkx-deck .tkx-search { flex: 1; min-width: 160px; }
.tkx-deck-filters { display: contents; }
.tkx-deck-end { display: flex; align-items: center; gap: 8px; margin-inline-start: auto; }
.tkx-kbd { font: 600 10.5px/1 ui-monospace, SFMono-Regular, Menlo, monospace; color: var(--mute); border: 1px solid var(--line); border-bottom-width: 2px; border-radius: 5px; padding: 3px 6px; background: var(--surf-2); }
.tkx-search:focus-within .tkx-kbd { display: none; }
.tkx-status { min-width: 150px; }
.tkx-priority { min-width: 128px; }
.tkx-range { gap: 6px; }
.tkx-range input { flex: 0 1 auto; width: 118px; }
.tkx-range .to { color: var(--mute); }
.tkx-range input::-webkit-calendar-picker-indicator { opacity: .45; cursor: pointer; }
.tkx-deck .tkx-filter-tg, .tkx-deck .tkx-new-sm { display: none; position: relative; }
.tkx-filter-tg.on { color: var(--acc-ink); border-color: var(--acc-line); }
.tkx-badge { position: absolute; top: -6px; inset-inline-end: -6px; min-width: 17px; height: 17px; padding: 0 4px; border-radius: 9px; background: var(--acc); color: #fff; font-size: 10px; font-weight: 600; display: grid; place-items: center; }
.tkx-live { display: inline-flex; align-items: center; gap: 6px; padding: 0 4px; font-size: 11.5px; font-weight: 600; color: var(--mute); }
.tkx-live-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--bs-secondary-color); }
.tkx-live.on { color: var(--bs-success); }
.tkx-live.on .tkx-live-dot { background: var(--bs-success); box-shadow: 0 0 0 0 color-mix(in srgb, var(--bs-success) 50%, transparent); animation: tkx-live-pulse 2s infinite; }
@keyframes tkx-live-pulse { 70% { box-shadow: 0 0 0 6px transparent; } 100% { box-shadow: 0 0 0 0 transparent; } }
.tkx-seg.tkx-density { flex: none; flex-wrap: nowrap; align-items: stretch; height: 34px; padding: 3px; gap: 2px; border-radius: 9px; }
.tkx-seg.tkx-density button { flex: 1 1 auto; height: 100%; padding: 0 11px; border-radius: 6px; font-size: 12.5px; line-height: 1; transition: color .15s, background .15s; }
.tkx-seg.tkx-density button:hover:not(.on) { color: var(--ink); }
.tkx-seg.tkx-density button.on { background: var(--acc); color: #fff; box-shadow: 0 3px 8px -4px var(--acc); }
.tkx-col-b.is-compact { flex: 0 1 auto; gap: 0; padding: 4px; background: var(--surf); border: 1px solid var(--line); border-radius: 12px; box-shadow: 0 1px 2px rgba(15, 21, 34, .04); }
.tkx-col-b.is-compact .tkx-empty { border: 0; padding: 22px 10px; }
.tkx-col-b.is-compact .tkx-skel { margin: 3px; border-radius: 8px; }
.tkx-col-b.is-compact .tkx-more { border-top: 1px dashed var(--line); margin-top: 4px; }
.tkx-col.is-drop .tkx-col-b.is-compact { background: transparent; }
.tkx-pills { flex: none; display: flex; gap: 6px; overflow-x: auto; padding: 2px 2px 4px; scrollbar-width: thin; }
.tkx-pill { flex: none; display: inline-flex; align-items: center; gap: 7px; padding: 6px 13px; border-radius: 20px; border: 1px solid var(--line); background: var(--surf); cursor: pointer; color: var(--ink); font-weight: 500; font-size: 12.5px; }
.tkx-pill:hover { border-color: var(--acc-line); }
.tkx-pill .ct { font-size: 10.5px; color: var(--mute); }
.tkx-pill.on { background: var(--acc-soft); color: var(--acc-ink); border-color: var(--acc-line); font-weight: 600; }
.tkx-pill.on .ct { color: inherit; opacity: .75; }
.tkx-cols { flex: 1; min-height: 0; display: flex; gap: 12px; overflow-x: auto; padding-bottom: 14px; }
.tkx-col-add { flex: 0 0 46px; align-self: flex-start; height: 160px; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 10px; border: 1px dashed var(--line); border-radius: 12px; background: transparent; color: var(--mute); cursor: pointer; font-weight: 500; font-size: 12px; transition: color .15s, border-color .15s, background .15s; }
.tkx-col-add span { writing-mode: vertical-rl; letter-spacing: .4px; }
.tkx-col-add:hover { color: var(--acc-ink); border-color: var(--acc-line); background: var(--acc-soft); }
/* Closed tickets stay off the board: a slim rail that counts them, takes drops and opens the report. */
.tkx-col-closed { flex: 0 0 52px; align-self: flex-start; min-height: 240px; padding: 12px 0; display: flex; flex-direction: column; align-items: center; gap: 10px; border: 1px solid var(--line); border-radius: 12px; background: var(--surf); box-shadow: 0 1px 2px rgba(15, 21, 34, .05); color: var(--mute); cursor: pointer; font-size: 12px; font-weight: 500; transition: color .15s, border-color .15s, background .15s; }
.tkx-col-closed > * { pointer-events: none; }
.tkx-col-closed .fa { width: 28px; height: 28px; border-radius: 8px; display: grid; place-items: center; background: color-mix(in srgb, var(--c) 15%, transparent); color: var(--c); font-size: 13px; }
.tkx-col-closed b { color: var(--ink); font-size: 16px; font-weight: 600; }
.tkx-col-closed span { writing-mode: vertical-rl; letter-spacing: .4px; white-space: nowrap; }
.tkx-col-closed:hover { color: var(--acc-ink); border-color: var(--acc-line); }
.tkx-col-closed.is-drop { background: color-mix(in srgb, var(--c) 14%, var(--surf)); border-color: var(--c); color: var(--ink); }
.tkx-col { flex: 1 0 270px; display: flex; flex-direction: column; min-height: 0; border-radius: var(--r); transition: background .15s, box-shadow .15s; }
.tkx-col.is-drop { background: color-mix(in srgb, var(--c) 8%, transparent); box-shadow: inset 0 0 0 2px color-mix(in srgb, var(--c) 45%, transparent); }
.tkx-col-h { flex: none; padding: 11px 13px; display: flex; align-items: center; gap: 10px; background: var(--surf); border: 1px solid var(--line); border-radius: 12px; box-shadow: 0 1px 2px rgba(15, 21, 34, .05); margin-bottom: 9px; position: relative; overflow: hidden; }
.tkx-col-h::after { content: ""; position: absolute; inset: auto 0 0 0; height: 3px; background: linear-gradient(90deg, var(--c) var(--p), var(--surf-2) var(--p)); }
.tkx-col-h .ic { width: 28px; height: 28px; border-radius: 8px; display: grid; place-items: center; background: color-mix(in srgb, var(--c) 15%, transparent); color: var(--c); }
.tkx-col-h b { color: var(--ink); font-weight: 600; }
.tkx-col-h .ct { margin-inline-start: auto; font-size: 18px; font-weight: 600; color: var(--ink); }
.tkx-col-h .plus { border: 0; background: var(--surf-2); width: 26px; height: 26px; border-radius: 8px; cursor: pointer; color: var(--mute); }
.tkx-col-h .plus:hover { color: var(--acc-ink); background: var(--acc-soft); }
.tkx-col-b { flex: 1; min-height: 120px; overflow-y: auto; display: flex; flex-direction: column; gap: 8px; padding: 2px 3px 10px; scrollbar-width: thin; }
.tkx-more { font-size: 11.5px; color: var(--mute); text-align: center; padding: 6px; }

@media (max-width: 1199px) {
    .tkx-density span { display: none; }
    .tkx-live { font-size: 0; gap: 0; }
}
@media (max-width: 767px) {
    .tkx-board-view { padding: 10px 10px 0; gap: 8px; }
    .tkx-deck { flex-wrap: wrap; gap: 6px; padding: 6px; }
    .tkx-deck .tkx-search { min-width: 0; }
    .tkx-kbd { display: none; }
    .tkx-deck .tkx-filter-tg, .tkx-deck .tkx-new-sm { display: inline-flex; height: 34px; }
    .tkx-deck-filters, .tkx-deck-end { display: none; }
    .tkx-deck.is-open .tkx-deck-filters { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 6px; width: 100%; padding-top: 6px; border-top: 1px solid var(--line); }
    .tkx-deck.is-open .tkx-range { grid-column: 1 / -1; order: -1; }
    .tkx-deck.is-open .tkx-range input { flex: 1; width: auto; }
    .tkx-deck.is-open .tkx-deck-end { display: flex; width: 100%; justify-content: space-between; }
    .tkx-deck-end .tkx-new { display: none; }
    .tkx-live { font-size: 11.5px; gap: 6px; }
    .tkx-status, .tkx-priority { min-width: 0; }
    .tkx-deck.is-open .tkx-deck-filters { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
    .tkx-deck.is-open .tkx-density { grid-column: 1 / -1; }
    .tkx-cols { scroll-snap-type: x mandatory; }
    .tkx-col { flex-basis: 84vw; }
    .tkx-col { scroll-snap-align: start; }
    .tkx-col-b { max-height: 70dvh; }
}
</style>
