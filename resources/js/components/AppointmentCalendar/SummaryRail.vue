<template>
    <aside class="sax-rail">
        <div class="sax-rail-top">
            <b>Summary</b>
            <button type="button" class="sax-ibtn" title="Close summary" @click="$emit('close')"><i class="fa fa-times"></i></button>
        </div>

        <section class="sax-card">
            <h4>
                {{ monthTitle }}
                <span class="sax-card-nav">
                    <button type="button" title="Previous month" @click="$emit('month', stepMonth(-1))"><i class="fa fa-chevron-left"></i></button>
                    <button type="button" title="Next month" @click="$emit('month', stepMonth(1))"><i class="fa fa-chevron-right"></i></button>
                </span>
            </h4>
            <div class="sax-mm">
                <span v-for="(letter, i) in ['S', 'M', 'T', 'W', 'T', 'F', 'S']" :key="'w' + i" class="w">{{ letter }}</span>
                <span v-for="n in leading" :key="'b' + n"></span>
                <button
                    v-for="day in monthDays"
                    :key="day.iso"
                    type="button"
                    class="d"
                    :class="{ on: day.iso === date, today: day.iso === today, dot: busy.has(day.iso) }"
                    @click="$emit('pick', day.iso)"
                >
                    {{ day.n }}
                </button>
            </div>
        </section>

        <section class="sax-card">
            <h4>Up next <em v-if="nowLabel">{{ nowLabel }}</em></h4>
            <div v-if="!upNext.length" class="sax-card-empty">Nothing left to start.</div>
            <button v-for="appointment in upNext" :key="appointment.id" type="button" class="sax-upn" :class="key(appointment)" @click="$emit('open', appointment.id)">
                <span class="tm">{{ clock(minutesOf(appointment.start)) }}</span>
                <span class="bar"></span>
                <span class="x">
                    <b>{{ appointment.customer.name || 'Walk-in' }}</b>
                    <small>{{ detail(appointment) }}</small>
                </span>
                <span v-if="isLive(appointment)" class="sax-live">Now</span>
            </button>
        </section>

        <section class="sax-card">
            <h4>{{ staffMode ? 'My services' : 'Services' }} {{ scopeLabel }} <em>{{ totalCount }} booked</em></h4>
            <div v-if="!totals.length" class="sax-card-empty">No services booked.</div>
            <div v-for="row in totals" :key="row.id" class="sax-svagg">
                <span class="si"><i class="fa fa-scissors"></i></span>
                <span class="x">
                    <b>{{ row.name }}</b>
                    <span class="tr"><i :style="{ width: `${(row.count / maxCount) * 100}%` }"></i></span>
                </span>
                <span class="n">×{{ row.count }}<small>{{ span(row.minutes) }}</small></span>
            </div>
        </section>
    </aside>
</template>

<script setup>
import { computed } from 'vue'
import { clock, lengthOf, minutesOf, pad, parseDate, span, STATUS } from './calendar.js'

const props = defineProps({
    date: { type: String, required: true },
    today: { type: String, required: true },
    month: { type: String, required: true },
    busyDays: { type: Array, required: true },
    upNext: { type: Array, required: true },
    totals: { type: Array, required: true },
    staffMode: { type: Boolean, default: false },
    nowLabel: { type: String, default: '' },
    scopeLabel: { type: String, default: 'today' },
})
defineEmits(['pick', 'month', 'open', 'close'])

const busy = computed(() => new Set(props.busyDays))
const first = computed(() => parseDate(`${props.month}-01`))
const monthTitle = computed(() => first.value.toLocaleDateString('en-GB', { month: 'long', year: 'numeric' }))
const leading = computed(() => first.value.getDay())
const monthDays = computed(() => {
    const length = new Date(first.value.getFullYear(), first.value.getMonth() + 1, 0).getDate()
    return Array.from({ length }, (_, i) => ({ n: i + 1, iso: `${props.month}-${pad(i + 1)}` }))
})
const totalCount = computed(() => props.totals.reduce((sum, row) => sum + row.count, 0))
const maxCount = computed(() => Math.max(1, ...props.totals.map((row) => row.count)))

const key = (appointment) => STATUS[appointment.status]?.key ?? 'bk'

const nowMinutes = () => {
    const now = new Date()
    return now.getHours() * 60 + now.getMinutes()
}

const isLive = (appointment) => {
    if (!props.nowLabel || appointment.start.slice(0, 10) !== props.today) return false
    const from = minutesOf(appointment.start)
    return nowMinutes() >= from && nowMinutes() < from + lengthOf(appointment)
}

const detail = (appointment) => {
    const people = [...new Set(appointment.items.map((item) => (item.employee || '').split(' ')[0]).filter(Boolean))]
    const services = appointment.items.map((item) => item.name)
    return props.staffMode ? services.join(', ') : [people.join(', '), services.join(', ')].filter(Boolean).join(' · ')
}

function stepMonth(step) {
    const date = new Date(first.value.getFullYear(), first.value.getMonth() + step, 1)
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}`
}
</script>
