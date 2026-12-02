<template>
    <div class="product-field-input" :class="{ 'is-saving': saving }">
        <span v-if="prefix" class="field-prefix">{{ prefix }}</span>
        <input :type="type" :value="value ?? ''" :min="type === 'number' ? 0 : undefined"
            :step="type === 'number' ? 'any' : undefined" :disabled="saving"
            class="form-control form-control-sm" :class="type === 'number' ? 'text-end' : ''"
            @change="handleChange" @keydown.enter.prevent="$event.target.blur()" />
    </div>
</template>

<script setup>
const props = defineProps({
    value: {
        type: [Number, String],
        default: ''
    },
    field: {
        type: String,
        required: true
    },
    itemId: {
        type: Number,
        required: true
    },
    type: {
        type: String,
        default: 'number'
    },
    prefix: {
        type: String,
        default: ''
    },
    saving: {
        type: Boolean,
        default: false
    }
})

const emit = defineEmits(['change'])

const normalise = (raw) => {
    if (props.type === 'number') {
        const number = parseFloat(raw)
        return Number.isNaN(number) ? null : number
    }
    return String(raw ?? '').trim()
}

const handleChange = (event) => {
    const next = normalise(event.target.value)
    const current = normalise(props.value)
    if (next === null || next === '' || next === current) {
        event.target.value = props.value ?? ''
        return
    }
    emit('change', props.itemId, props.field, next, () => {
        event.target.value = props.value ?? ''
    })
}
</script>

<style scoped>
.product-field-input {
    display: flex;
    align-items: center;
    gap: 0.25rem;
    min-width: 5.5rem;
}

.field-prefix {
    font-size: 0.75rem;
    color: #64748b;
}

.is-saving input {
    opacity: 0.6;
}
</style>
