<template>
    <input type="number" :value="value" @input="handleInput" @change="commit" @blur="commit"
        @keydown.enter.prevent="$event.target.blur()" class="form-control text-end form-control-sm"
        min="0" step="1" style="width: 100%; text-align: right;" />
</template>

<script setup>
import { ref, watch } from 'vue'

const props = defineProps({
    value: {
        type: [Number, String],
        default: 0
    },
    itemId: {
        type: Number,
        required: true
    }
})

const emit = defineEmits(['update:value', 'change'])

const lastCommitted = ref(parseFloat(props.value) || 0)

watch(() => props.value, (newValue) => {
    lastCommitted.value = parseFloat(newValue) || 0
})

const handleInput = (event) => {
    emit('update:value', parseFloat(event.target.value) || 0)
}

/** Fires on change and on blur; only emits when the value actually moved, so one edit saves once. */
const commit = (event) => {
    const newValue = parseFloat(event.target.value) || 0
    if (newValue === lastCommitted.value) {
        return
    }
    lastCommitted.value = newValue
    emit('change', props.itemId, newValue)
}
</script>
