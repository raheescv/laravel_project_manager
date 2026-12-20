<template>
    <div class="sax-ask" @click.self="$emit('close')">
        <div ref="card" class="sax-ask-card" role="dialog" aria-modal="true" :aria-label="`Who does ${service.name}?`">
            <header>
                <div>
                    <small>Who does it?</small>
                    <h3>{{ service.name }}</h3>
                </div>
                <button type="button" class="sax-ibtn" title="Close" @click="$emit('close')"><i class="fa fa-times"></i></button>
            </header>
            <div class="sax-ask-list">
                <button
                    v-for="member in members"
                    :key="member.id"
                    type="button"
                    class="sax-ask-opt"
                    :class="{ away: member.away }"
                    :style="{ '--c': staffColour(member.id) }"
                    :disabled="member.taken"
                    @click="$emit('pick', member.id)"
                >
                    <span class="sax-av" :style="{ '--c': staffColour(member.id) }">{{ initials(member.name) }}</span>
                    <span class="x"><b>{{ member.name }}</b><small v-if="member.role">{{ member.role }}</small></span>
                    <em :class="{ busy: (member.busy && !member.away) || member.taken, away: member.away }">{{ member.taken ? 'Already on it' : member.busy || 'Free' }}</em>
                </button>
            </div>
        </div>
    </div>
</template>

<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { initials, staffColour } from './calendar.js'

/** Asks who does a service that several employees may do; one tap answers. */
defineProps({
    service: { type: Object, required: true },
    /** id, name, role, busy ("Busy 10:00 – 10:45", "Day off"… or ''), away (not on duty then), taken (already does this service here) */
    members: { type: Array, required: true },
})
const emit = defineEmits(['close', 'pick'])

const card = ref(null)
const onKey = (event) => event.key === 'Escape' && emit('close')

onMounted(() => {
    document.addEventListener('keydown', onKey)
    nextTick(() => card.value?.querySelector('.sax-ask-opt:not(:disabled)')?.focus({ preventScroll: true }))
})
onBeforeUnmount(() => document.removeEventListener('keydown', onKey))
</script>
