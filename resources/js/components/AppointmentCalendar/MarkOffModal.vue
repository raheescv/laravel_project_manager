<template>
    <div class="sax-ask" @click.self="$emit('close')">
        <form ref="card" class="sax-ask-card sax-offform" role="dialog" aria-modal="true" :aria-label="`Days off for ${member.name}`" @submit.prevent="save">
            <header>
                <span class="sax-av" :style="{ '--c': staffColour(member.id) }">{{ initials(member.name) }}</span>
                <div>
                    <small>{{ off ? 'Mark off' : 'Back on duty' }}</small>
                    <h3>{{ member.name }}</h3>
                </div>
                <button type="button" class="sax-ibtn" title="Close" @click="$emit('close')"><i class="fa fa-times"></i></button>
            </header>

            <div class="sax-offbody">
                <div class="sax-seg">
                    <button type="button" :class="{ on: off }" @click="off = true"><i class="fa fa-moon-o"></i> Off</button>
                    <button type="button" :class="{ on: !off }" @click="off = false"><i class="fa fa-sun-o"></i> Back on duty</button>
                </div>

                <div class="sax-offquick">
                    <button v-for="quick in QUICK" :key="quick.days" type="button" class="sax-chip" :class="{ on: length === quick.days }" @click="to = addDays(from, quick.days - 1)">
                        {{ quick.label }}
                    </button>
                </div>

                <div class="sax-offdates">
                    <label>
                        <span>From</span>
                        <input v-model="from" type="date" class="sax-dateinp" required @change="to < from && (to = from)" />
                    </label>
                    <i class="fa fa-long-arrow-right"></i>
                    <label>
                        <span>To</span>
                        <input v-model="to" type="date" class="sax-dateinp" :min="from" required />
                    </label>
                </div>

                <p class="sax-offnote" :class="{ bad: tooLong }">
                    <template v-if="tooLong">At most {{ MAX_DAYS }} days at a time.</template>
                    <template v-else-if="off">
                        {{ member.name.split(' ')[0] }} cannot be booked {{ length === 1 ? 'on' : 'for' }} <b>{{ rangeText }}</b>. Bookings already made stay; you will be told how many to move.
                    </template>
                    <template v-else>Their weekly pattern on the duty roster applies again {{ length === 1 ? 'on' : 'for' }} <b>{{ rangeText }}</b>.</template>
                </p>
            </div>

            <footer>
                <button type="button" class="sax-gbtn" @click="$emit('close')">Cancel</button>
                <button type="submit" class="sax-pbtn" :disabled="saving || tooLong || !from || !to">
                    <i class="fa" :class="saving ? 'fa-refresh fa-spin' : off ? 'fa-moon-o' : 'fa-sun-o'"></i>
                    {{ off ? `Mark off · ${length} ${length === 1 ? 'day' : 'days'}` : 'Put back on duty' }}
                </button>
            </footer>
        </form>
    </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { addDays, dayLabel, daysBetween, initials, staffColour } from './calendar.js'

/** Marks one employee off from one day to another, or back on their weekly pattern (Employee → Duty Roster). */
const props = defineProps({
    member: { type: Object, required: true },
    /** The day the calendar shows: the form starts there, or today when that has passed. */
    date: { type: String, required: true },
    today: { type: String, required: true },
    saving: { type: Boolean, default: false },
})
const emit = defineEmits(['close', 'save'])

/** Same limit as MarkOffAction::MAX_DAYS on the server. */
const MAX_DAYS = 62
const QUICK = [
    { days: 1, label: 'One day' },
    { days: 3, label: '3 days' },
    { days: 7, label: 'A week' },
    { days: 14, label: '2 weeks' },
]

const card = ref(null)
const off = ref(true)
const from = ref(props.date < props.today ? props.today : props.date)
const to = ref(from.value)

const length = computed(() => (from.value && to.value ? daysBetween(from.value, to.value) + 1 : 0))
const tooLong = computed(() => length.value > MAX_DAYS)
const rangeText = computed(() => {
    const short = { weekday: 'short', day: 'numeric', month: 'short' }
    return length.value === 1 ? dayLabel(from.value, short) : `${dayLabel(from.value, short)} – ${dayLabel(to.value, short)}`
})

function save() {
    if (props.saving || tooLong.value || length.value < 1) return
    emit('save', { staffId: props.member.id, from: from.value, to: to.value, off: off.value })
}

const onKey = (event) => event.key === 'Escape' && emit('close')
onMounted(() => {
    document.addEventListener('keydown', onKey)
    nextTick(() => card.value?.querySelector('.sax-dateinp')?.focus({ preventScroll: true }))
})
onBeforeUnmount(() => document.removeEventListener('keydown', onKey))
</script>
