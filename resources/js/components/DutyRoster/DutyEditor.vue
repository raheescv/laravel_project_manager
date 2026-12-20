<template>
    <div class="rst-edwrap">
    <div v-if="sheet" class="rst-scrim" @click="$emit('close')"></div>
    <div ref="box" class="rst-ed" :class="{ sheet }" :style="boxStyle" role="dialog" aria-label="Edit duty" @keydown.esc="$emit('close')">
        <span class="grab"></span>
        <div class="eh">
            <span v-if="many" class="rst-av sm" style="--c: var(--acc)"><i class="fa fa-check"></i></span>
            <span v-else class="rst-av sm" :style="{ '--c': colour(first.person.id) }">{{ initials(first.person.name) }}</span>
            <div>
                <h4>{{ many ? `${targets.length} days selected` : first.person.name }}</h4>
                <small v-if="many">{{ people.length === 1 ? first.person.name : `${people.length} people` }} · {{ weekdays }}</small>
                <small v-else>{{ dayName(first.day) }} · salon {{ fromTo(hours.open, hours.close) }}</small>
            </div>
            <button type="button" class="rst-ib x" title="Close" @click="$emit('close')"><i class="fa fa-times"></i></button>
        </div>

        <div class="lb">Duty</div>
        <div class="rst-seg wide">
            <button v-for="(m, key) in MODES" :key="key" type="button" :class="{ on: draft.mode === key }" @click="setMode(key)">
                <i class="fa" :class="m.icon"></i>{{ m.label }}
            </button>
        </div>

        <template v-if="draft.mode === 'own'">
            <div class="lb">Shift</div>
            <div class="pair">
                <div><select v-model="draft.start" class="rst-in" aria-label="Starts"><option v-for="t in timesWith(draft.start)" :key="t" :value="t">{{ clock(minutesOf(t)) }}</option></select></div>
                <span class="to">to</span>
                <div><select v-model="draft.end" class="rst-in" aria-label="Ends"><option v-for="t in timesWith(draft.end)" :key="t" :value="t">{{ clock(minutesOf(t)) }}</option></select></div>
            </div>
            <div class="chips">
                <button v-for="p in presets" :key="p.name" type="button" class="ch" :class="{ on: draft.start === hm(p.from) && draft.end === hm(p.to) }" @click="usePreset(p)">
                    {{ p.name }} {{ fromTo(p.from, p.to) }}
                </button>
            </div>
        </template>

        <template v-if="draft.mode !== 'off'">
            <div class="lb">
                Break
                <span class="rst-tog" :class="{ on: hasBreak }" role="switch" :aria-checked="hasBreak" tabindex="0" @click="toggleBreak" @keydown.enter.prevent="toggleBreak">
                    <i class="sw"></i>{{ hasBreak ? 'On' : 'No break' }}
                </span>
            </div>
            <template v-if="hasBreak">
                <div class="pair">
                    <div><select v-model="breakStart" class="rst-in" aria-label="Break starts"><option v-for="t in timesWith(draft.break_start)" :key="t" :value="t">{{ clock(minutesOf(t)) }}</option></select></div>
                    <span class="to">to</span>
                    <div><select v-model="draft.break_end" class="rst-in" aria-label="Break ends"><option v-for="t in timesWith(draft.break_end)" :key="t" :value="t">{{ clock(minutesOf(t)) }}</option></select></div>
                </div>
                <div class="chips">
                    <button v-for="m in [30, 45, 60]" :key="m" type="button" class="ch" :class="{ on: breakLength === m }" @click="draft.break_end = hm(minutesOf(draft.break_start) + m)">{{ m }} min</button>
                </div>
            </template>
        </template>

        <div class="pv">
            <div v-if="preview.kind !== 'on'" class="tr off"><span><i class="fa fa-moon-o"></i> {{ preview.label }}</span></div>
            <div v-else class="tr" :style="{ '--c': many ? 'var(--acc)' : colour(first.person.id) }">
                <i class="band" :style="place(preview.from, preview.to, hours)"></i>
                <i v-if="preview.rest" class="gap" :style="place(preview.rest[0], preview.rest[1], hours)"></i>
            </div>
            <div class="ax"><span>{{ clock(hours.open) }}</span><b v-if="preview.kind === 'on'">{{ fromTo(preview.from, preview.to) }}</b><span v-else>salon hours</span><span>{{ clock(hours.close) }}</span></div>
            <div v-if="preview.kind === 'on'" class="sm">
                <span>Works <b>{{ hoursText(preview.minutes) }}</b></span>
                <span v-if="preview.rest">Break <b>{{ preview.rest[1] - preview.rest[0] }} min</b></span>
            </div>
        </div>
        <div v-if="problem" class="err"><i class="fa fa-exclamation-circle"></i>{{ problem }}</div>
        <div v-else-if="clipped" class="hint"><i class="fa fa-info-circle"></i>Outside salon hours — it will be cut to {{ fromTo(preview.from, preview.to) }}.</div>

        <div class="lb">Apply to</div>
        <div class="opts">
            <button v-for="s in scopes" :key="s.key" type="button" class="opt" :class="{ on: scope === s.key }" @click="scope = s.key">
                <i class="r"></i>
                <div><b>{{ s.title }}</b><small>{{ s.note }}</small></div>
            </button>
        </div>
        <div v-if="skipped" class="hint"><i class="fa fa-info-circle"></i>{{ skipped }} closed day{{ skipped === 1 ? '' : 's' }} will be left as they are.</div>

        <div class="ft">
            <button type="button" class="rst-btn" @click="$emit('close')">Cancel</button>
            <button type="button" class="rst-btn pri" :disabled="Boolean(problem)" @click="apply"><i class="fa fa-check"></i>Apply</button>
        </div>
    </div>
    </div>
</template>

<script setup>
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import { clock, fromTo, hm, initials, minutesOf, staffColour as colour } from '../AppointmentCalendar/calendar.js'
import { dutyOf, hoursOf, hoursText, MODES, place, resolve, STANDARD } from './roster.js'

const props = defineProps({
    /** [{ person, day }] — one cell, or a selection. */
    targets: { type: Array, required: true },
    /** { x, y, above } inside the roster for the desktop popover; ignored as a sheet. */
    anchor: { type: Object, default: null },
    sheet: { type: Boolean, default: false },
    sheetWidth: { type: Number, default: 560 },
    /** Start a selection's scope as "weekly pattern". */
    repeat: { type: Boolean, default: false },
    /** Open a selection straight on this mode. */
    mode: { type: String, default: null },
})
const emit = defineEmits(['close', 'apply'])

const DAY_NAMES = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday']
const box = ref(null)
const top = ref(props.anchor?.y ?? 8)

const first = computed(() => props.targets.find((t) => hoursOf(t.day)) ?? props.targets[0])
const many = computed(() => props.targets.length > 1)
const people = computed(() => [...new Set(props.targets.map((t) => t.person.id))])
const weekdays = computed(() => [...new Set(props.targets.map((t) => DAY_NAMES[t.day.weekday].slice(0, 3)))].join(', '))
const hours = computed(() => hoursOf(first.value.day) ?? { open: 600, close: 1320 })
const skipped = computed(() => props.targets.filter((t) => !hoursOf(t.day)).length)
const dayName = (day) => new Date(`${day.date}T00:00:00`).toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'short' })

const start = dutyOf(first.value.person, first.value.day)
const draft = reactive({
    ...STANDARD,
    ...start,
    mode: props.mode ?? start.mode,
    start: start.start ?? hm(hours.value.open),
    end: start.end ?? hm(Math.min(hours.value.close, 1410)),
})
const scope = ref(many.value ? (props.repeat ? 'week' : 'once') : first.value.person.dates[first.value.day.date] ? 'once' : 'week')

const hasBreak = computed(() => Boolean(draft.break_start && draft.break_end))
const breakLength = computed(() => (hasBreak.value ? minutesOf(draft.break_end) - minutesOf(draft.break_start) : 0))
/** Moving the break's start keeps its length. */
const breakStart = computed({
    get: () => draft.break_start,
    set: (value) => {
        const length = breakLength.value || 30
        draft.break_start = value
        draft.break_end = hm(Math.min(minutesOf(value) + length, 1439))
    },
})

const times = []
for (let m = 0; m < 1440; m += 30) times.push(hm(m))
const timesWith = (value) => (value && !times.includes(value) ? [...times, value].sort() : times)

const presets = computed(() => {
    const { open, close } = hours.value
    return [
        { name: 'Opening', from: open, to: Math.min(close, open + 480) },
        { name: 'Closing', from: Math.max(open, close - 480), to: close },
        { name: 'Middle', from: Math.min(open + 120, close - 60), to: Math.min(close, open + 600) },
        { name: 'Half day', from: open, to: Math.min(close, open + 300) },
    ].filter((p) => p.to > p.from && p.to < 1440)
})
const usePreset = (p) => {
    draft.start = hm(p.from)
    draft.end = hm(p.to)
}

const setMode = (key) => {
    draft.mode = key
    if (key === 'off') {
        draft.break_start = null
        draft.break_end = null
    }
}
const toggleBreak = () => {
    if (hasBreak.value) {
        draft.break_start = null
        draft.break_end = null
        return
    }
    const from = draft.mode === 'own' ? minutesOf(draft.start) : hours.value.open
    const to = draft.mode === 'own' ? minutesOf(draft.end) : hours.value.close
    const middle = Math.round((from + to) / 60) * 30
    draft.break_start = hm(middle)
    draft.break_end = hm(middle + 30)
}

const duty = computed(() => ({
    mode: draft.mode,
    start: draft.mode === 'own' ? draft.start : null,
    end: draft.mode === 'own' ? draft.end : null,
    break_start: draft.mode !== 'off' && hasBreak.value ? draft.break_start : null,
    break_end: draft.mode !== 'off' && hasBreak.value ? draft.break_end : null,
}))

const preview = computed(() => resolve({ pattern: [], dates: { [first.value.day.date]: duty.value } }, hoursOf(first.value.day) ? first.value.day : { ...first.value.day, open: hm(hours.value.open), close: hm(hours.value.close) }))

const problem = computed(() => {
    const d = duty.value
    if (d.mode === 'own' && d.end <= d.start) return 'The shift must end after it starts.'
    if (d.break_start && d.break_end <= d.break_start) return 'The break must end after it starts.'
    if (d.mode === 'own' && d.break_start && (d.break_start < d.start || d.break_end > d.end)) return 'The break must sit inside the shift.'
    return ''
})
const clipped = computed(() => draft.mode === 'own' && (minutesOf(draft.start) < hours.value.open || minutesOf(draft.end) > hours.value.close))

const scopes = computed(() => {
    if (many.value) {
        return [
            { key: 'once', title: `Only these ${props.targets.length} dates`, note: 'One-day changes; the weekly pattern stays' },
            { key: 'week', title: 'Make it the weekly pattern', note: 'Repeats on these weekdays every week' },
        ]
    }
    const day = first.value.day
    const name = DAY_NAMES[day.weekday]
    return [
        { key: 'once', title: `Only ${dayName(day)}`, note: 'A one-day change, marked with a pin' },
        { key: 'week', title: `Every ${name}`, note: 'Changes the weekly pattern' },
        { key: 'all', title: 'Every working day', note: 'Same hours Sunday–Saturday, keeps the weekly off' },
    ]
})

const apply = () => {
    if (!problem.value) emit('apply', { duty: { ...duty.value }, scope: scope.value })
}

const boxStyle = computed(() => (props.sheet ? { width: `${props.sheetWidth}px` } : { left: `${props.anchor?.x ?? 8}px`, top: `${top.value}px` }))

/** Flip the popover above its cell when it would run past the roster's bottom. */
const fit = async () => {
    await nextTick()
    if (props.sheet || !box.value || !props.anchor) return
    const holder = box.value.offsetParent
    top.value = props.anchor.y
    await nextTick()
    if (holder && box.value.offsetTop + box.value.offsetHeight > holder.clientHeight - 8) top.value = Math.max(8, props.anchor.above - box.value.offsetHeight - 6)
}
onMounted(() => {
    fit()
    box.value?.querySelector('.rst-seg button.on')?.focus({ preventScroll: true })
})
watch(() => props.anchor, fit)
watch(() => draft.mode, fit)
</script>
