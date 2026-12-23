<template>
    <div class="sax-undo">
        <span class="sax-undo-text">{{ message }}</span>
        <button type="button" class="sax-undo-btn" @click.stop="undo"><i class="fa fa-undo"></i> Undo</button>
    </div>
</template>

<script setup>
/**
 * A toast's content after a change on the calendar: what changed, and an Undo
 * button that asks the calendar to put it back.
 */
defineProps({
    message: { type: String, required: true },
    /** Given by vue-toastification. */
    toastId: { type: [String, Number], default: null },
})
const emit = defineEmits(['undo', 'close-toast'])

function undo() {
    emit('undo')
    emit('close-toast')
}
</script>
