<template>
    <input ref="box" type="text" :value="text" maxlength="8" autocomplete="off" :placeholder="clock(600)" @focus="box.select()" @keydown.enter.prevent="box.blur()" @change="read" />
</template>

<script setup>
import { computed, ref } from 'vue'
import { clock, parseClock } from './calendar.js'

/**
 * A time typed in the calendar's own format. The browser's time field follows
 * the computer's language instead, so it could show AM/PM in a 24-hour calendar.
 */
const props = defineProps({
    /** Minutes since midnight, or null. */
    modelValue: { type: Number, default: null },
})
const emit = defineEmits(['update:modelValue'])

const box = ref(null)
const text = computed(() => (props.modelValue === null ? '' : clock(props.modelValue)))

function read() {
    const minutes = parseClock(box.value.value, props.modelValue ?? 600)
    if (minutes !== null && minutes !== (props.modelValue ?? -1) % 1440) emit('update:modelValue', minutes)
    box.value.value = minutes === null ? text.value : clock(minutes)
}
</script>
