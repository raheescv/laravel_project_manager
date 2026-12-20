<template>
    <article class="tkx-tcard" :class="{ 'is-compact': compact, [`drop-${dropEdge}`]: dropEdge }" :style="{ '--g': color }" :draggable="draggable" :title="compact ? ticket.title : null"
        @dragstart="onDragStart" @dragend="$emit('dragend')" @click="$emit('open', ticket.id)">
        <div v-if="movable" class="tkx-move" @click.stop @dragstart.stop.prevent>
            <button type="button" :disabled="first" title="Move up" aria-label="Move up" @click="$emit('move', -1)"><i class="fa fa-chevron-up"></i></button>
            <button type="button" :disabled="last" title="Move down" aria-label="Move down" @click="$emit('move', 1)"><i class="fa fa-chevron-down"></i></button>
        </div>
        <template v-if="compact">
            <span class="tkx-row-bar" aria-hidden="true"></span>
            <div class="tkx-row-main">
                <div class="tkx-tcard-title">{{ ticket.title }}</div>
                <div class="tkx-row-sub">
                    <span v-if="priority" class="tkx-row-prio" :style="{ '--c': priority.color }" :title="`${priority.label} priority`"><i class="fa" :class="priority.icon"></i>{{ priority.label }}</span>
                    <span class="tkx-num">#{{ ticket.id }}</span>
                    <span v-if="ticket.comments_count" :title="`${ticket.comments_count} comments`"><i class="fa fa-comments-o"></i>{{ ticket.comments_count }}</span>
                    <span v-if="ticket.attachments_count" :title="`${ticket.attachments_count} attachments`"><i class="fa fa-paperclip"></i>{{ ticket.attachments_count }}</span>
                    <span class="tkx-row-time">{{ relativeTime(ticket.created_at) }}</span>
                </div>
            </div>
            <span class="tkx-av sm" :title="ticket.creator">{{ initials(ticket.creator) }}</span>
        </template>
        <template v-else>
            <div v-if="priority || ticket.group" class="tkx-tcard-tags">
                <span v-if="priority" class="tkx-prio" :style="{ '--c': priority.color }" :title="`${priority.label} priority`"><i class="fa" :class="priority.icon"></i>{{ priority.label }}</span>
                <span v-if="ticket.group" class="tkx-gtag"><span>{{ ticket.group }}</span></span>
            </div>
            <div class="tkx-tcard-title">{{ ticket.title }}</div>
            <div v-if="ticket.excerpt" class="tkx-tcard-desc">{{ ticket.excerpt }}</div>
            <img v-if="ticket.cover" :src="ticket.cover" class="tkx-tcard-thumb" alt="" loading="lazy" decoding="async">
            <div class="tkx-tcard-foot">
                <div class="tkx-meta">
                    <span class="tkx-num">#{{ ticket.id }}</span>
                    <span :title="formatDate(ticket.created_at, true)"><i class="fa fa-clock-o"></i>{{ relativeTime(ticket.created_at) }}</span>
                    <span v-if="ticket.comments_count" :title="`${ticket.comments_count} comments`"><i class="fa fa-comments-o"></i>{{ ticket.comments_count }}</span>
                    <span v-if="ticket.attachments_count" :title="`${ticket.attachments_count} attachments`"><i class="fa fa-paperclip"></i>{{ ticket.attachments_count }}</span>
                </div>
                <span class="tkx-av" :title="ticket.creator">{{ initials(ticket.creator) }}</span>
            </div>
        </template>
    </article>
</template>

<script setup>
import { computed } from 'vue'
import { formatDate, groupColor, initials, priorityOf, relativeTime } from './ticketMeta.js'

const props = defineProps({
    ticket: { type: Object, required: true },
    draggable: { type: Boolean, default: false },
    compact: { type: Boolean, default: false },
    /** Shows the up/down buttons; `first` and `last` switch off the one that has nowhere to go. */
    movable: { type: Boolean, default: false },
    first: { type: Boolean, default: false },
    last: { type: Boolean, default: false },
    /** Where a dragged card would land: 'before' or 'after' this one. */
    dropEdge: { type: String, default: null },
})
const emit = defineEmits(['open', 'dragstart', 'dragend', 'move'])

const color = computed(() => groupColor(props.ticket.group))
const priority = computed(() => priorityOf(props.ticket.priority))

function onDragStart(event) {
    event.dataTransfer.effectAllowed = 'move'
    event.dataTransfer.setData('text/plain', String(props.ticket.id))
    emit('dragstart', props.ticket)
}
</script>

<style>
.tkx-tcard { position: relative; content-visibility: auto; contain-intrinsic-size: auto 110px; background: var(--surf); border: 1px solid var(--line); border-inline-start: 3px solid var(--g); border-radius: 12px; padding: 11px 12px; box-shadow: 0 1px 2px rgba(15, 21, 34, .05); cursor: pointer; transition: transform .15s, box-shadow .15s, border-color .15s; }
.tkx-tcard[draggable="true"] { cursor: grab; }
.tkx-tcard:hover { transform: translateY(-2px); box-shadow: 0 12px 24px -14px color-mix(in srgb, var(--acc) 55%, transparent); border-color: var(--acc-line); border-inline-start-color: var(--g); }
/* Drop marker: a bar in the gap above or below the card, drawn with a shadow so nothing shifts while dragging. */
.tkx-tcard.drop-before { box-shadow: 0 -6px 0 -3px var(--acc), 0 1px 2px rgba(15, 21, 34, .05); }
.tkx-tcard.drop-after { box-shadow: 0 6px 0 -3px var(--acc), 0 1px 2px rgba(15, 21, 34, .05); }
.tkx-move { position: absolute; top: 6px; inset-inline-end: 6px; z-index: 1; display: flex; gap: 2px; padding: 2px; border: 1px solid var(--line); border-radius: 8px; background: var(--surf); box-shadow: 0 4px 10px -6px rgba(15, 21, 34, .3); opacity: 0; pointer-events: none; transition: opacity .15s; }
.tkx-tcard:hover .tkx-move, .tkx-move:focus-within { opacity: 1; pointer-events: auto; }
.tkx-move button { width: 24px; height: 22px; border: 0; border-radius: 6px; background: transparent; color: var(--mute); font-size: 10px; cursor: pointer; display: grid; place-items: center; }
.tkx-move button:hover:not(:disabled) { background: var(--acc-soft); color: var(--acc-ink); }
.tkx-move button:disabled { opacity: .35; cursor: default; }
.tkx-tcard.is-compact .tkx-move { top: 50%; transform: translateY(-50%); }
@media (hover: none) {
    .tkx-move { opacity: 1; pointer-events: auto; position: static; float: inline-end; margin: -4px -4px 4px 8px; box-shadow: none; }
    .tkx-tcard.is-compact .tkx-move { order: 3; float: none; transform: none; margin: 0; }
}
.tkx-num { font-size: 11px; color: var(--mute); font-weight: 500; flex: none; }
.tkx-tcard-tags { display: flex; align-items: center; gap: 6px; min-width: 0; margin-bottom: 7px; }
.tkx-tcard-tags .tkx-gtag { min-width: 0; }
.tkx-tcard-title { font-weight: 600; color: var(--ink); line-height: 1.35; margin: 0 0 3px; overflow-wrap: anywhere; }
.tkx-tcard-desc { color: var(--mute); font-size: 12px; line-height: 1.45; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.tkx-tcard-thumb { display: block; width: 100%; height: 84px; object-fit: cover; border-radius: 8px; margin-top: 9px; background: var(--surf-2); }
.tkx-tcard-foot { display: flex; align-items: center; justify-content: space-between; margin-top: 10px; gap: 8px; }
.tkx-meta { display: flex; align-items: center; gap: 10px; min-width: 0; color: var(--mute); font-size: 11.5px; }
.tkx-meta i { margin-inline-end: 4px; }
/* ---------- title-only rows: the column becomes one sheet of hairline-divided rows ---------- */
.tkx-tcard.is-compact { contain-intrinsic-size: auto 46px; position: relative; display: flex; align-items: center; gap: 10px; padding: 8px 10px 8px 14px; border: 0; border-radius: 9px; background: transparent; }
.tkx-tcard.is-compact + .tkx-tcard.is-compact::before { content: ""; position: absolute; inset: 0 10px auto 14px; height: 1px; background: var(--line); }
.tkx-tcard.is-compact:hover { transform: none; box-shadow: none; background: color-mix(in srgb, var(--g) 9%, transparent); }
.tkx-tcard.is-compact:hover::before, .tkx-tcard.is-compact:hover + .tkx-tcard.is-compact::before { opacity: 0; }
.tkx-row-bar { position: absolute; inset-inline-start: 5px; top: 9px; bottom: 9px; width: 3px; border-radius: 3px; background: var(--g); transition: top .15s, bottom .15s; }
.tkx-tcard.is-compact:hover .tkx-row-bar { top: 5px; bottom: 5px; }
.tkx-row-main { flex: 1; min-width: 0; }
.tkx-tcard.is-compact .tkx-tcard-title { margin: 0; font-weight: 500; font-size: 13px; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; transition: color .15s; }
.tkx-tcard.is-compact:hover .tkx-tcard-title { color: var(--acc-ink); }
.tkx-row-sub { display: flex; align-items: center; gap: 9px; margin-top: 2px; font-size: 10.5px; color: var(--mute); white-space: nowrap; }
.tkx-row-sub i { margin-inline-end: 3px; }
.tkx-row-sub .tkx-num { font-size: 10.5px; font-variant-numeric: tabular-nums; }
.tkx-row-time { margin-inline-start: auto; }
.tkx-row-prio { color: color-mix(in srgb, var(--c), var(--ink) 25%); font-weight: 600; }
.tkx-av.sm { width: 22px; height: 22px; font-size: 9px; background: color-mix(in srgb, var(--g) 22%, var(--surf)); color: color-mix(in srgb, var(--g), var(--ink) 35%); box-shadow: 0 0 0 2px var(--surf); }
</style>
