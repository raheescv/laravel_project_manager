<template>
    <div ref="root" class="kpx-finder">
        <div class="kpx-finder-box">
            <i class="fa fa-search"></i>
            <input
                ref="input"
                v-model="term"
                type="text"
                class="kpx-inp"
                placeholder="Search or scan a product…"
                title="Search by product name or code, or scan a barcode"
                autocomplete="off"
                spellcheck="false"
                @input="onInput"
                @click="showList"
                @keydown.down.prevent="move(1)"
                @keydown.up.prevent="move(-1)"
                @keydown.enter.prevent="onEnter"
                @keydown.esc="close"
            />
            <span class="kpx-finder-aside">
                <span v-if="loading" class="kpx-spin"></span>
                <span v-else class="kpx-kbd kpx-hide-sm" title="Press / to search">/</span>
            </span>
        </div>
        <div v-if="open" class="kpx-menu" role="listbox">
            <button
                v-for="(product, index) in results"
                :key="product.inventory_id"
                type="button"
                class="kpx-opt"
                :class="{ 'is-active': index === active }"
                role="option"
                @mouseenter="active = index"
                @mousedown.prevent="pick(product)"
            >
                <span class="kpx-opt-avatar">{{ (product.name || '?').charAt(0) }}</span>
                <span class="kpx-opt-main">
                    <span class="kpx-opt-name">{{ product.name }}</span>
                    <span class="kpx-opt-sub">
                        {{ product.code }}<template v-if="product.barcode"> · {{ product.barcode }}</template>
                    </span>
                </span>
                <span v-if="addedIds.includes(product.inventory_id)" class="kpx-opt-added"><i class="fa fa-check"></i> Added</span>
                <span class="kpx-opt-stock">In stock<b class="kpx-tnum">{{ formatQty(product.stock) }}</b></span>
            </button>
            <div v-if="!results.length && !loading" class="kpx-menu-empty">
                <template v-if="term">No product matches “{{ term }}”</template>
                <template v-else>Start typing to find a product</template>
            </div>
        </div>
    </div>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { useToast } from 'vue-toastification'
import { formatQty, productionApi } from './api.js'

defineProps({
    addedIds: { type: Array, default: () => [] },
})

const emit = defineEmits(['pick'])
const toast = useToast()

const root = ref(null)
const input = ref(null)
const term = ref('')
const results = ref([])
const open = ref(false)
const active = ref(0)
const loading = ref(false)

let debounceTimer = null
let controller = null

const search = async (value) => {
    controller?.abort()
    controller = new AbortController()
    loading.value = true
    try {
        results.value = await productionApi.products(value, controller.signal)
        active.value = 0
    } catch (error) {
        if (error?.code !== 'ERR_CANCELED') {
            toast.error('Could not load products. Please try again.')
        }
    } finally {
        loading.value = false
    }
}

const onInput = () => {
    open.value = true
    clearTimeout(debounceTimer)
    debounceTimer = setTimeout(() => search(term.value.trim()), 220)
}

/** Clicking the box (not focusing it from code or the keyboard loop) lists products to browse. */
const showList = () => {
    open.value = true
    if (!results.value.length) {
        search(term.value.trim())
    }
}

const move = (step) => {
    if (!open.value || !results.value.length) {
        showList()
        return
    }
    active.value = (active.value + step + results.value.length) % results.value.length
}

/** Enter: a scanner types the barcode and presses Enter, so search right away and prefer an exact barcode match. */
const onEnter = async () => {
    const value = term.value.trim()
    if (!value) {
        return
    }
    clearTimeout(debounceTimer)
    if (loading.value || results.value.length === 0) {
        await search(value)
    }
    const exact = results.value.find((product) => product.exact)
    const chosen = exact || results.value[active.value]
    if (chosen) {
        pick(chosen)
    } else {
        toast.warning(`No product found for “${value}”`)
    }
}

const pick = (product) => {
    emit('pick', product)
    term.value = ''
    open.value = false
    results.value = []
}

const close = () => {
    open.value = false
}

const focus = () => input.value?.focus()

const onDocumentClick = (event) => {
    if (root.value && !root.value.contains(event.target)) {
        close()
    }
}

onMounted(() => document.addEventListener('mousedown', onDocumentClick))
onBeforeUnmount(() => {
    document.removeEventListener('mousedown', onDocumentClick)
    clearTimeout(debounceTimer)
    controller?.abort()
})

defineExpose({ focus })
</script>
