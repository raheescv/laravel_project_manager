<template>
    <div class="tkx">
        <header class="tkx-bar">
            <div class="tkx-brand">
                <span class="tkx-logo"><i class="fa fa-ticket"></i></span>
                <div>
                    <b>Support Tickets</b>
                    <small>Console</small>
                </div>
            </div>

            <nav class="tkx-tabs">
                <button type="button" :class="{ on: view === 'board' }" @click="go('board')"><i class="fa fa-columns"></i> Board</button>
                <button type="button" :class="{ on: view === 'report' }" @click="go('report')"><i class="fa fa-table"></i> Report</button>
                <button v-if="permissions.import" type="button" :class="{ on: view === 'import' }" @click="go('import')"><i class="fa fa-upload"></i> Import</button>
            </nav>

            <a :href="dashboardUrl" class="tkx-btn tkx-back"><i class="fa fa-dashboard"></i> <span>Dashboard</span></a>
        </header>

        <main class="tkx-main">
            <TicketBoard v-show="view === 'board'" ref="board" :permissions="permissions" @open-report="openReport" @activity="report?.onActivity($event)" />
            <KeepAlive>
                <TicketReport v-if="view === 'report'" ref="report" :permissions="permissions" :preset="reportPreset" />
            </KeepAlive>
            <TicketImport v-if="permissions.import && view === 'import'" @imported="onImported" @open-board="go('board')" />
        </main>
    </div>
</template>

<script setup>
import { defineAsyncComponent, onMounted, onBeforeUnmount, ref, watch } from 'vue'
import TicketBoard from './TicketBoard.vue'

const TicketReport = defineAsyncComponent(() => import('./TicketReport.vue'))
/** The import wizard is only opened now and then, so its code loads on first use. */
const TicketImport = defineAsyncComponent(() => import('./TicketImport.vue'))

const root = document.getElementById('ticket-console')
const permissions = JSON.parse(root?.dataset.permissions || '{}')
const dashboardUrl = root?.dataset.dashboardUrl || '/'
const urls = { board: root?.dataset.boardUrl || '/ticket', report: root?.dataset.reportUrl || '/ticket/report', import: root?.dataset.importUrl || '/ticket/import' }

const allowed = (name) => (name === 'report' || (name === 'import' && permissions.import) ? name : 'board')

const view = ref(allowed(root?.dataset.view))
const board = ref(null)
const report = ref(null)
const reportPreset = ref(null)

/** The board stays mounted while hidden, so it catches up on tickets changed from the report. */
watch(view, (next, previous) => {
    if (previous === 'report' && next === 'board') board.value?.reload()
})

function go(next) {
    if (view.value === next) return
    view.value = next
    history.pushState({ view: next }, '', urls[next])
}

/** The board's Closed rail: the report opens on the same filters, so its total matches the rail's count. */
function openReport(filters) {
    reportPreset.value = filters
    go('report')
}

function onPopState() {
    view.value = allowed(location.pathname.split('/').pop())
}

function onImported() {
    board.value?.reload()
}

onMounted(() => window.addEventListener('popstate', onPopState))
onBeforeUnmount(() => window.removeEventListener('popstate', onPopState))
</script>

<style>
/* =====================================================================
   .tkx — Support Tickets console ("Command Deck").
   Every colour derives from the Bootstrap theme vars, so the accent follows
   the settings theme colour and dark mode comes for free.
   ===================================================================== */
.tkx {
    --acc: var(--bs-primary);
    --acc-soft: color-mix(in srgb, var(--acc) 10%, transparent);
    --acc-line: color-mix(in srgb, var(--acc) 30%, transparent);
    --acc-ink: var(--acc);
    --surf: color-mix(in srgb, var(--bs-body-bg), #fff 70%);
    --surf-2: color-mix(in srgb, var(--bs-body-bg), #fff 30%);
    --canvas: color-mix(in srgb, var(--bs-body-bg), #fff 12%);
    --line: color-mix(in srgb, var(--bs-border-color), var(--bs-body-bg) 35%);
    --ink: color-mix(in srgb, var(--bs-emphasis-color), var(--bs-body-bg) 14%);
    --mute: var(--bs-secondary-color);
    --r: 14px;
    height: 100dvh;
    display: flex;
    flex-direction: column;
    /* Eye-friendly: low-glare off-white cards on a calm canvas, softened ink, no pattern. */
    background: linear-gradient(180deg, color-mix(in srgb, var(--acc) 5%, var(--canvas)), var(--canvas) 260px) var(--canvas);
    color: color-mix(in srgb, var(--bs-body-color), var(--bs-body-bg) 8%);
    font-size: 13px;
    -webkit-font-smoothing: antialiased;
}
/* Dark: soft charcoal, never pure black or white; cards sit just above the canvas. Theme primaries are lifted for text. */
[data-bs-theme="dark"] .tkx {
    --surf: color-mix(in srgb, var(--bs-body-bg), #fff 5%);
    --surf-2: color-mix(in srgb, var(--bs-body-bg), #000 8%);
    --canvas: color-mix(in srgb, var(--bs-body-bg), #000 16%);
    --line: color-mix(in srgb, var(--bs-body-bg), #fff 10%);
    --ink: color-mix(in srgb, #fff, var(--bs-body-bg) 16%);
    --mute: color-mix(in srgb, #fff, var(--bs-body-bg) 48%);
    --acc-ink: color-mix(in srgb, var(--acc), #fff 55%);
    --acc-line: color-mix(in srgb, var(--acc), #fff 30%);
}
.tkx *, .tkx *::before, .tkx *::after { box-sizing: border-box; }

/* ---------- console bar ---------- */
.tkx-bar { flex: none; display: flex; align-items: center; gap: 16px; padding: 10px 18px; background: color-mix(in srgb, var(--surf) 82%, transparent); backdrop-filter: saturate(1.4) blur(10px); border-bottom: 1px solid var(--line); position: relative; z-index: 2; }
.tkx-brand { display: flex; align-items: center; gap: 10px; min-width: 0; }
.tkx-brand b { display: block; color: var(--ink); font-size: 15px; font-weight: 600; line-height: 1.2; }
.tkx-brand small { color: var(--mute); font-size: 11px; }
.tkx-logo { width: 36px; height: 36px; border-radius: 11px; display: grid; place-items: center; color: #fff; font-size: 16px; background: linear-gradient(135deg, var(--acc), color-mix(in srgb, var(--acc), #000 25%)); box-shadow: 0 6px 16px -8px var(--acc); }
.tkx-tabs { display: inline-flex; gap: 2px; padding: 3px; background: var(--surf-2); border: 1px solid var(--line); border-radius: 11px; }
.tkx-tabs button { border: 0; background: transparent; padding: 6px 14px; border-radius: 8px; cursor: pointer; color: var(--mute); font-weight: 500; display: inline-flex; align-items: center; gap: 7px; }
.tkx-tabs button.on { background: var(--surf); color: var(--acc-ink); box-shadow: 0 1px 3px rgba(0, 0, 0, .12); }
.tkx-back { margin-inline-start: auto; text-decoration: none; }
.tkx-main { flex: 1; min-height: 0; min-width: 0; display: flex; flex-direction: column; }

/* ---------- shared atoms ---------- */
.tkx-card { min-width: 0; background: var(--surf); border: 1px solid var(--line); border-radius: var(--r); box-shadow: 0 1px 2px rgba(15, 21, 34, .04), 0 4px 14px -10px rgba(15, 21, 34, .18); }
.tkx-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; border: 1px solid var(--line); background: var(--surf); color: var(--ink); padding: 7px 13px; border-radius: 9px; cursor: pointer; font-weight: 500; white-space: nowrap; line-height: 1.3; transition: border-color .15s, background .15s; }
.tkx-btn:hover { border-color: var(--acc-line); color: var(--ink); }
.tkx-btn:disabled { opacity: .55; cursor: not-allowed; }
.tkx-btn.pri { background: var(--acc); border-color: var(--acc); color: #fff; box-shadow: 0 6px 16px -8px var(--acc); }
.tkx-btn.pri:hover { background: color-mix(in srgb, var(--acc), #000 10%); color: #fff; }
.tkx-btn.ghost { background: transparent; }
.tkx-btn.danger { color: var(--bs-danger); }
.tkx-btn.danger:hover { border-color: color-mix(in srgb, var(--bs-danger) 40%, transparent); }
.tkx-btn.icon { padding: 7px 10px; }
.tkx-inp { display: flex; align-items: center; gap: 8px; border: 1px solid var(--line); background: var(--surf); border-radius: 9px; padding: 0 10px; height: 34px; color: var(--mute); }
.tkx-inp input, .tkx-inp select { border: 0; outline: 0; background: transparent; height: 100%; color: var(--ink); min-width: 0; flex: 1; font-size: 13px; }
.tkx-inp select option { color: initial; }
.tkx-inp:focus-within { border-color: var(--acc); box-shadow: 0 0 0 3px var(--acc-soft); }
.tkx-field { display: block; width: 100%; border: 1px solid var(--line); background: var(--surf); color: var(--ink); border-radius: 10px; padding: 8px 11px; font-size: 13px; outline: 0; }
.tkx-field:focus { border-color: var(--acc); box-shadow: 0 0 0 3px var(--acc-soft); }
.tkx-label { display: block; font-size: 10.5px; text-transform: uppercase; letter-spacing: 1px; color: var(--mute); font-weight: 600; margin: 0 0 5px 2px; }
.tkx-seg { display: flex; flex-wrap: wrap; gap: 4px; background: var(--surf-2); border: 1px solid var(--line); padding: 3px; border-radius: 10px; }
.tkx-seg button { flex: 1 1 auto; border: 0; background: transparent; padding: 6px 10px; border-radius: 7px; cursor: pointer; color: var(--mute); font-weight: 500; display: inline-flex; align-items: center; justify-content: center; gap: 6px; white-space: nowrap; font-size: 12.5px; }
.tkx-seg button.on { background: var(--surf); color: var(--ink); box-shadow: 0 1px 3px rgba(0, 0, 0, .15); }
.tkx-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--c); flex: none; display: inline-block; }
.tkx-gtag { display: inline-flex; align-items: center; gap: 5px; font-size: 11px; font-weight: 500; padding: 2px 8px; border-radius: 20px; background: color-mix(in srgb, var(--g) 14%, transparent); color: color-mix(in srgb, var(--g), var(--ink) 38%); max-width: 100%; }
.tkx-gtag::before { content: ""; width: 6px; height: 6px; border-radius: 50%; background: var(--g); flex: none; }
.tkx-gtag span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.tkx-prio { display: inline-flex; align-items: center; gap: 4px; font-size: 10.5px; font-weight: 600; padding: 2px 7px 2px 6px; border-radius: 6px; background: color-mix(in srgb, var(--c) 15%, transparent); color: color-mix(in srgb, var(--c), var(--ink) 30%); white-space: nowrap; flex: none; letter-spacing: .2px; }
.tkx-prio i { font-size: 11px; }
.tkx-av { width: 24px; height: 24px; border-radius: 50%; display: grid; place-items: center; font-size: 10px; font-weight: 600; color: var(--acc-ink); background: color-mix(in srgb, var(--acc-ink) 16%, var(--surf)); flex: none; }
.tkx-empty { text-align: center; color: var(--mute); padding: 26px 10px; border: 1px dashed var(--line); border-radius: 12px; font-size: 12px; }
.tkx-sec { font-size: 10.5px; text-transform: uppercase; letter-spacing: 1.1px; color: var(--mute); font-weight: 600; margin: 20px 0 9px; display: flex; align-items: center; gap: 8px; }
.tkx-sec::after { content: ""; flex: 1; height: 1px; background: var(--line); }
.tkx-skel { background: linear-gradient(90deg, var(--surf-2), color-mix(in srgb, var(--surf-2), var(--line) 60%), var(--surf-2)); background-size: 200% 100%; animation: tkx-shimmer 1.2s infinite; border-radius: 12px; }
@keyframes tkx-shimmer { to { background-position: -200% 0; } }
.tkx-spin { animation: tkx-rot 1s linear infinite; display: inline-block; }
@keyframes tkx-rot { to { transform: rotate(360deg); } }

@media (max-width: 767px) {
    .tkx { height: auto; min-height: 100dvh; }
    .tkx-bar { padding: 8px 10px; gap: 8px; }
    .tkx-brand > div { display: none; }
    .tkx-logo { width: 34px; height: 34px; }
    .tkx-back span { display: none; }
    .tkx-back { padding: 7px 10px; }
    .tkx-tabs { flex: 1; }
    .tkx-tabs button { flex: 1; justify-content: center; padding: 6px 8px; }
}
</style>
