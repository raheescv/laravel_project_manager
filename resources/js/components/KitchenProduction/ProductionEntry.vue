<template>
    <div class="kpx">
        <header class="kpx-card kpx-head">
            <span class="kpx-head-icon"><i class="fa fa-cutlery"></i></span>
            <div class="kpx-head-main">
                <div class="kpx-head-title">
                    <h1>{{ production ? production.reference : 'New Production' }}</h1>
                    <span class="kpx-pill" :class="statusClass">{{ statusLabel }}</span>
                </div>
                <div class="kpx-head-meta">
                    <span v-if="config.branch"><i class="fa fa-building-o"></i>{{ config.branch }}</span>
                    <span><i class="fa fa-calendar"></i>{{ longDate }}</span>
                </div>
            </div>
            <div class="kpx-date">
                <input v-model="form.date" type="date" class="kpx-inp kpx-tnum" :class="{ 'is-invalid': errors.date }" aria-label="Production date" />
                <span class="kpx-date-hint" :class="isToday ? 'is-today' : 'is-other'">
                    <i class="fa" :class="isToday ? 'fa-check-circle' : 'fa-clock-o'"></i> {{ dateHint }}
                </span>
                <span v-if="errors.date" class="kpx-err">{{ errors.date }}</span>
            </div>
        </header>

        <div class="kpx-grid">
            <section class="kpx-card kpx-items">
                <div class="kpx-items-head">
                    <h2>Produced items</h2>
                    <span v-if="lines.length" class="kpx-mute">{{ lines.length }} {{ lines.length === 1 ? 'product' : 'products' }}</span>
                </div>

                <ProductFinder ref="finder" :added-ids="addedIds" @pick="addProduct" />

                <div v-if="!lines.length" class="kpx-empty">
                    <span class="kpx-empty-icon"><i class="fa fa-cutlery"></i></span>
                    <h3>What did the kitchen make?</h3>
                    <p>Search or scan a product above, then enter the quantity produced.</p>
                    <span v-if="errors.items" class="kpx-err mt-2">{{ errors.items }}</span>
                </div>

                <div v-else class="table-responsive">
                    <table class="kpx-lines">
                        <thead>
                            <tr>
                                <th class="kpx-idx">#</th>
                                <th>Product</th>
                                <th class="kpx-r kpx-hide-md">Stock</th>
                                <th class="kpx-c">Produced qty</th>
                                <th class="kpx-hide-sm">Note</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(line, index) in lines" :key="line.key" :class="{ 'is-flash': flashKey === line.key }">
                                <td class="kpx-idx">{{ index + 1 }}</td>
                                <td>
                                    <div class="kpx-prod-name">{{ line.name }}</div>
                                    <div class="kpx-prod-sub">{{ line.code }}<template v-if="line.barcode"> · {{ line.barcode }}</template></div>
                                    <span v-if="lineErrors[index]" class="kpx-err">{{ lineErrors[index] }}</span>
                                </td>
                                <td class="kpx-r kpx-hide-md">
                                    <span class="kpx-flow kpx-tnum" :title="isCompleted ? 'Current stock already includes this production' : 'Stock now → after completing'">
                                        <template v-if="isCompleted">{{ formatQty(line.stock) }}</template>
                                        <template v-else>{{ formatQty(line.stock) }}<i class="fa fa-long-arrow-right"></i><b>{{ formatQty(line.stock + toNumber(line.quantity)) }}</b></template>
                                    </span>
                                </td>
                                <td class="kpx-c">
                                    <div class="kpx-step" :class="{ 'is-invalid': lineErrors[index] }">
                                        <button type="button" tabindex="-1" aria-label="Decrease" @click="step(line, -1)"><i class="fa fa-minus"></i></button>
                                        <input
                                            :ref="(el) => setQtyInput(line.key, el)"
                                            v-model="line.quantity"
                                            type="number"
                                            min="0"
                                            step="any"
                                            inputmode="decimal"
                                            class="kpx-tnum"
                                            aria-label="Produced quantity"
                                            @focus="$event.target.select()"
                                            @keydown.enter.prevent="finder?.focus()"
                                        />
                                        <button type="button" tabindex="-1" aria-label="Increase" @click="step(line, 1)"><i class="fa fa-plus"></i></button>
                                    </div>
                                </td>
                                <td class="kpx-hide-sm">
                                    <input v-model="line.remarks" type="text" class="kpx-inp kpx-note-inp" maxlength="255" placeholder="Add a note" />
                                </td>
                                <td class="kpx-r">
                                    <button type="button" class="kpx-icon-btn" title="Remove" @click="removeLine(line)"><i class="fa fa-trash-o"></i></button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

            <aside class="kpx-side">
                <section class="kpx-card kpx-panel">
                    <div class="kpx-field">
                        <label class="kpx-label" for="kpx-title">
                            <span>Title<em>*</em></span>
                            <span class="kpx-count">{{ form.title.length }}/255</span>
                        </label>
                        <input
                            id="kpx-title"
                            ref="titleInput"
                            v-model="form.title"
                            type="text"
                            maxlength="255"
                            class="kpx-inp"
                            :class="{ 'is-invalid': errors.title }"
                            placeholder="e.g. Morning batch"
                        />
                        <span v-if="errors.title" class="kpx-err">{{ errors.title }}</span>
                    </div>
                    <div class="kpx-field">
                        <label class="kpx-label" for="kpx-remarks"><span>Remarks</span></label>
                        <textarea id="kpx-remarks" v-model="form.remarks" rows="2" maxlength="2000" class="kpx-inp" placeholder="Chef, shift or any notes"></textarea>
                    </div>
                </section>

                <section class="kpx-card kpx-panel">
                    <div class="kpx-eyebrow mb-2">Summary</div>
                    <div class="kpx-stats">
                        <div class="kpx-stat"><span>Products</span><b class="kpx-tnum">{{ lines.length }}</b></div>
                        <div class="kpx-stat"><span>Total qty</span><b class="kpx-tnum">{{ formatQty(totalQuantity) }}</b></div>
                        <div class="kpx-stat" title="Products with a quantity above zero"><span>Ready</span><b class="kpx-tnum">{{ readyCount }}/{{ lines.length }}</b></div>
                        <div class="kpx-stat is-wide"><span>Stock value at cost</span><b class="kpx-tnum">{{ formatMoney(totalValue) }}</b></div>
                    </div>

                    <div v-if="isCompleted" class="kpx-callout is-warn mt-3">
                        <i class="fa fa-exclamation-triangle"></i>
                        <span>This production is completed. Updating takes the old quantities back out of stock and adds the new ones.</span>
                    </div>
                    <div v-else class="kpx-callout is-info mt-3">
                        <i class="fa fa-info-circle"></i>
                        <span><b>Draft</b> keeps it for later. <b>Complete</b> adds the quantities to stock.</span>
                    </div>

                    <div class="kpx-actions">
                        <button type="button" class="kpx-btn kpx-btn-primary kpx-btn-block" :disabled="saving" @click="save('completed')">
                            <span v-if="saving === 'completed'" class="kpx-spin"></span>
                            <i v-else class="fa" :class="isCompleted ? 'fa-refresh' : 'fa-check'"></i>
                            {{ isCompleted ? 'Update production' : 'Complete & add to stock' }}
                        </button>
                        <button v-if="!isCompleted" type="button" class="kpx-btn kpx-btn-ghost kpx-btn-block" :disabled="saving" @click="save('pending')">
                            <span v-if="saving === 'pending'" class="kpx-spin"></span>
                            <i v-else class="fa fa-floppy-o"></i>
                            Save as draft
                        </button>
                        <a :href="config.urls.view || config.urls.index" class="kpx-btn kpx-btn-ghost kpx-btn-block">Cancel</a>
                    </div>
                    <div class="kpx-shortcuts kpx-hide-sm">
                        <span><span class="kpx-kbd">/</span> search</span>
                        <span><span class="kpx-kbd">Enter</span> add · next</span>
                        <span><span class="kpx-kbd">Ctrl</span>+<span class="kpx-kbd">Enter</span> complete</span>
                        <span v-if="!isCompleted"><span class="kpx-kbd">Ctrl</span>+<span class="kpx-kbd">S</span> draft</span>
                    </div>
                </section>
            </aside>
        </div>
    </div>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import ProductFinder from './ProductFinder.vue'
import { formatMoney, formatQty, pageConfig, productionApi } from './api.js'

const toast = useToast()
const config = pageConfig
const production = config.production

const toNumber = (value) => {
    const number = Number.parseFloat(value)
    return Number.isFinite(number) ? number : 0
}

const form = reactive({
    date: production?.date || config.today,
    title: production?.title || '',
    remarks: production?.remarks || '',
})

const lines = ref((production?.items || []).map((item) => ({ ...item, key: item.inventory_id, remarks: item.remarks || '' })))
const errors = reactive({ date: '', title: '', items: '' })
const lineErrors = ref({})
const saving = ref(null)
const flashKey = ref(null)
const dirty = ref(false)
const finder = ref(null)
const titleInput = ref(null)
const qtyInputs = new Map()

const isCompleted = computed(() => production?.status === 'completed')
const statusLabel = computed(() => (!production ? 'New' : isCompleted.value ? 'Completed' : 'Draft'))
const statusClass = computed(() => (!production ? 'is-new' : isCompleted.value ? 'is-completed' : 'is-draft'))
const addedIds = computed(() => lines.value.map((line) => line.inventory_id))
const totalQuantity = computed(() => lines.value.reduce((sum, line) => sum + toNumber(line.quantity), 0))
const totalValue = computed(() => lines.value.reduce((sum, line) => sum + toNumber(line.quantity) * toNumber(line.cost), 0))
const readyCount = computed(() => lines.value.filter((line) => toNumber(line.quantity) > 0).length)

const dayDifference = computed(() => {
    if (!form.date) {
        return null
    }
    const picked = new Date(`${form.date}T00:00`)
    const today = new Date(`${config.today}T00:00`)
    return Math.round((picked - today) / 86400000)
})
const isToday = computed(() => dayDifference.value === 0)
const dateHint = computed(() => {
    const days = dayDifference.value
    if (days === null) return 'Pick a date'
    if (days === 0) return 'Today'
    if (days === -1) return 'Yesterday'
    if (days === 1) return 'Tomorrow'
    return days < 0 ? `${-days} days ago` : `In ${days} days`
})
const longDate = computed(() => (form.date
    ? new Date(`${form.date}T00:00`).toLocaleDateString('en-GB', { weekday: 'long', day: '2-digit', month: 'short', year: 'numeric' })
    : '—'))

watch([form, lines], () => { dirty.value = true }, { deep: true })

const setQtyInput = (key, el) => {
    if (el) {
        qtyInputs.set(key, el)
    } else {
        qtyInputs.delete(key)
    }
}

const flash = (key) => {
    flashKey.value = null
    nextTick(() => {
        flashKey.value = key
        setTimeout(() => { if (flashKey.value === key) flashKey.value = null }, 1100)
    })
}

/** A new product lands with qty 1 and the qty box focused; picking it again adds one more. */
const addProduct = (product) => {
    const existing = lines.value.find((line) => line.inventory_id === product.inventory_id)
    if (existing) {
        existing.quantity = Math.round((toNumber(existing.quantity) + 1) * 1000) / 1000
    } else {
        lines.value.push({
            key: product.inventory_id,
            inventory_id: product.inventory_id,
            product_id: product.product_id,
            name: product.name,
            code: product.code,
            barcode: product.barcode,
            stock: toNumber(product.stock),
            cost: toNumber(product.cost),
            quantity: 1,
            remarks: '',
        })
    }
    errors.items = ''
    flash(product.inventory_id)
    nextTick(() => qtyInputs.get(product.inventory_id)?.focus())
}

const step = (line, delta) => {
    line.quantity = Math.max(0, Math.round((toNumber(line.quantity) + delta) * 1000) / 1000)
}

const removeLine = (line) => {
    lines.value = lines.value.filter((item) => item.key !== line.key)
    lineErrors.value = {}
}

const clearErrors = () => {
    errors.date = ''
    errors.title = ''
    errors.items = ''
    lineErrors.value = {}
}

const validate = () => {
    clearErrors()
    if (!form.date) errors.date = 'Pick the production date.'
    if (!form.title.trim()) errors.title = 'Give this production a title.'
    if (!lines.value.length) errors.items = 'Add at least one product.'
    lines.value.forEach((line, index) => {
        if (toNumber(line.quantity) <= 0) lineErrors.value[index] = 'Enter a quantity above zero.'
    })

    if (errors.title) {
        titleInput.value?.focus()
    } else if (errors.items) {
        finder.value?.focus()
    }

    return !errors.date && !errors.title && !errors.items && !Object.keys(lineErrors.value).length
}

const confirmSave = async (status) => {
    if (status !== 'completed') {
        return true
    }
    const summary = `${lines.value.length} ${lines.value.length === 1 ? 'product' : 'products'} · ${formatQty(totalQuantity.value)} qty`
    const title = isCompleted.value ? 'Update this production?' : 'Complete this production?'
    const text = isCompleted.value
        ? `The old quantities are taken out of stock and the new ones added (${summary}).`
        : `${summary} will be added to stock for ${dateHint.value.toLowerCase()}.`
    if (window.Swal) {
        const result = await window.Swal.fire({
            title,
            text,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: isCompleted.value ? 'Yes, update' : 'Yes, complete',
            cancelButtonText: 'Not yet',
            reverseButtons: true,
        })
        return result.isConfirmed
    }
    return window.confirm(`${title}\n${text}`)
}

const applyServerErrors = (serverErrors) => {
    Object.entries(serverErrors || {}).forEach(([field, messages]) => {
        const message = Array.isArray(messages) ? messages[0] : messages
        const lineMatch = field.match(/^items\.(\d+)\./)
        if (lineMatch) {
            lineErrors.value[Number(lineMatch[1])] = message
        } else if (field in errors) {
            errors[field] = message
        }
    })
}

const save = async (status) => {
    if (saving.value) {
        return
    }
    if (!validate()) {
        toast.warning('Please check the highlighted fields.')
        return
    }
    if (!(await confirmSave(status))) {
        return
    }
    saving.value = status
    try {
        const response = await productionApi.save({
            date: form.date,
            title: form.title.trim(),
            remarks: form.remarks,
            status,
            items: lines.value.map((line) => ({
                id: line.id || null,
                inventory_id: line.inventory_id,
                quantity: toNumber(line.quantity),
                remarks: line.remarks || null,
            })),
        })
        dirty.value = false
        toast.success(response.message)
        window.location.href = response.data.redirect
    } catch (error) {
        const data = error?.response?.data || {}
        applyServerErrors(data.errors)
        toast.error(data.message || 'Could not save the production. Please try again.')
        saving.value = null
    }
}

const onKeydown = (event) => {
    const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(event.target?.tagName)
    if (event.key === '/' && !typing) {
        event.preventDefault()
        finder.value?.focus()
    } else if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') {
        event.preventDefault()
        save('completed')
    } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's' && !isCompleted.value) {
        event.preventDefault()
        save('pending')
    }
}

const onBeforeUnload = (event) => {
    if (dirty.value && !saving.value) {
        event.preventDefault()
        event.returnValue = ''
    }
}

onMounted(() => {
    document.addEventListener('keydown', onKeydown)
    window.addEventListener('beforeunload', onBeforeUnload)
    nextTick(() => {
        dirty.value = false
        if (production) {
            finder.value?.focus()
        } else {
            titleInput.value?.focus()
        }
    })
})

onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKeydown)
    window.removeEventListener('beforeunload', onBeforeUnload)
})
</script>
