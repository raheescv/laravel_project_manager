<template>
    <button type="button" class="rst-cell" :class="classes" :style="{ '--c': staffColour(person.id) }" :title="title" :aria-pressed="selected" @click="$emit('pick', $event)">
        <i v-if="state.once" class="fa fa-thumb-tack pin"></i>
        <span class="tm">{{ heading }}</span>
        <span class="sub">
            <template v-if="state.kind === 'on'">
                <span class="lbl">{{ MODES[state.mode].label }} · </span>{{ hoursText(state.minutes) }}
                <template v-if="state.rest"> · <i class="fa fa-coffee"></i>{{ clock(state.rest[0]) }}</template>
            </template>
            <template v-else><i class="fa" :class="state.kind === 'closed' ? 'fa-lock' : 'fa-moon-o'"></i>{{ state.label }}</template>
        </span>
        <span v-if="state.kind === 'on'" class="bar">
            <i class="band" :style="place(state.from, state.to, state.hours)"></i>
            <i v-if="state.rest" class="gap" :style="place(state.rest[0], state.rest[1], state.hours)"></i>
        </span>
    </button>
</template>

<script setup>
import { computed } from 'vue'
import { clock, fromTo, staffColour } from '../AppointmentCalendar/calendar.js'
import { hoursText, MODES, place } from './roster.js'

const props = defineProps({
    person: { type: Object, required: true },
    day: { type: Object, required: true },
    /** resolve(person, day) */
    state: { type: Object, required: true },
    selected: { type: Boolean, default: false },
    dirty: { type: Boolean, default: false },
    hot: { type: Boolean, default: false },
    editable: { type: Boolean, default: false },
})
defineEmits(['pick'])

const heading = computed(() => {
    if (props.state.kind === 'on') return fromTo(props.state.from, props.state.to)
    return props.state.kind === 'closed' ? 'Closed' : 'Off'
})

const classes = computed(() => [
    `k-${props.state.kind}`,
    props.state.kind === 'on' ? `m-${props.state.mode}` : 'k-x',
    { sel: props.selected, dirty: props.dirty, hot: props.hot, ro: !props.editable },
])

const title = computed(() => {
    const s = props.state
    const day = new Date(`${props.day.date}T00:00:00`).toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'short' })
    const what = s.kind === 'on' ? `${fromTo(s.from, s.to)}${s.rest ? `, break ${fromTo(s.rest[0], s.rest[1])}` : ''} · ${hoursText(s.minutes)}` : s.label
    return `${props.person.name} · ${day}: ${what}${s.once ? ' · this day only' : ''}${props.dirty ? ' · not saved yet' : ''}`
})
</script>
