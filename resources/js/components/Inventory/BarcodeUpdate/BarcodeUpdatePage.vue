<template>
    <div class="barcode-update-page">
        <LoadingOverlay :show="loading" :text="loadingText" />

        <ProductSearchBar :branch-id="branchId" @product-selected="handleProductSelect" @barcode-scanned="handleBarcodeScan"
            @code-searched="handleCodeSearch" />

        <div v-if="items.length === 0" class="card mb-3">
            <div class="card-body text-center text-muted py-5">
                <i class="fa fa-barcode fa-3x mb-3"></i>
                <p class="mb-0">No items yet. Search above, or tick rows on the inventory list and choose <strong>Barcode Update</strong>.</p>
            </div>
        </div>

        <div v-else class="card mb-3">
            <div class="card-header bg-primary d-flex flex-wrap align-items-center justify-content-between gap-2">
                <h5 class="mb-0 text-white">
                    <i class="fa fa-list me-2"></i>
                    Items ({{ items.length }})
                </h5>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-light" @click="generateForAll" :disabled="loading"
                        title="Give every item a new number from the barcode counter">
                        <i class="fa fa-magic me-1"></i> Generate all
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-light" @click="resetAll" :disabled="changedCount === 0"
                        title="Put every barcode back to what it is now">
                        <i class="fa fa-undo me-1"></i> Reset
                    </button>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="px-3 pt-2 pb-1 text-muted small">
                    Type or scan the new barcode. <strong>Enter</strong> moves to the next item.
                    <span v-if="barcodePrefix">The prefix <code>{{ barcodePrefix }}</code> is added automatically.</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="border-0">#</th>
                                <th class="border-0">Product Code</th>
                                <th class="border-0">Product Name</th>
                                <th class="border-0">Batch</th>
                                <th class="border-0 text-end">Stock</th>
                                <th class="border-0">Current Barcode</th>
                                <th class="border-0" style="min-width: 260px;">New Barcode</th>
                                <th class="border-0 text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(item, index) in items" :key="item.inventory_id"
                                :class="{ 'table-warning': isChanged(item) && !rowError(item), 'table-danger': rowError(item) }">
                                <td><code class="text-primary">{{ index + 1 }}</code></td>
                                <td><code class="text-primary">{{ item.code }}</code></td>
                                <td>
                                    <a :href="`/inventory/product/view/${item.product_id}`" class="text-decoration-none fw-semibold link-primary"
                                        target="_blank" rel="noopener noreferrer">{{ item.name }}</a>
                                    <small v-if="item.size" class="text-muted ms-1">({{ item.size }})</small>
                                </td>
                                <td><span class="badge bg-light text-dark border">{{ item.batch || 'General' }}</span></td>
                                <td class="text-end">
                                    <span :class="`badge ${item.quantity > 0 ? 'bg-success' : 'bg-secondary'}`">{{ item.quantity }}</span>
                                </td>
                                <td><code class="text-muted">{{ item.barcode || '-' }}</code></td>
                                <td>
                                    <div class="input-group input-group-sm">
                                        <span v-if="item.next_prefix" class="input-group-text">{{ item.next_prefix }}</span>
                                        <input type="text" class="form-control font-monospace" :class="{ 'is-invalid': rowError(item) }"
                                            :ref="el => setInputRef(el, item.inventory_id)" v-model.trim="item.new_number"
                                            @input="item.server_error = ''" @keydown.enter.prevent="focusNext(index)"
                                            placeholder="New barcode" autocomplete="off" />
                                        <button type="button" class="btn btn-outline-secondary" @click="generateFor(item)" :disabled="loading"
                                            title="Generate a new number">
                                            <i class="fa fa-refresh"></i>
                                        </button>
                                    </div>
                                    <div v-if="rowError(item)" class="small text-danger mt-1">{{ rowError(item) }}</div>
                                </td>
                                <td class="text-center text-nowrap">
                                    <button v-if="isChanged(item)" class="btn btn-sm btn-outline-secondary me-1" @click="resetItem(item)" title="Undo change">
                                        <i class="fa fa-undo"></i>
                                    </button>
                                    <button class="btn btn-sm btn-outline-danger" @click="removeItem(item)" title="Remove item">
                                        <i class="fa fa-times"></i>
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div v-if="items.length > 0" class="card">
            <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
                <div class="d-flex gap-4">
                    <div>
                        <div class="text-muted small">Items</div>
                        <div class="fs-4 fw-semibold text-primary">{{ items.length }}</div>
                    </div>
                    <div>
                        <div class="text-muted small">Changed</div>
                        <div class="fs-4 fw-semibold text-warning">{{ changedCount }}</div>
                    </div>
                    <div v-if="errorCount > 0">
                        <div class="text-muted small">To fix</div>
                        <div class="fs-4 fw-semibold text-danger">{{ errorCount }}</div>
                    </div>
                </div>
                <button type="button" class="btn btn-success btn-lg text-white" @click="save"
                    :disabled="loading || changedCount === 0 || errorCount > 0">
                    <i class="fa fa-save me-2"></i>
                    {{ saving ? 'Saving...' : `Update ${changedCount} Barcode(s)` }}
                </button>
            </div>
        </div>
    </div>
</template>

<script setup>
import { ref, computed, onMounted, watch, nextTick } from 'vue'
import { useToast } from 'vue-toastification'
import axios from 'axios'
import ProductSearchBar from '../../ProductSearchBar.vue'
import LoadingOverlay from '../../LoadingOverlay.vue'

const BARCODE_PATTERN = /^[A-Za-z0-9._-]+$/

const toast = useToast()

const items = ref([])
const loading = ref(false)
const saving = ref(false)
const loadingText = ref('Loading...')
const branchId = ref(null)
const barcodePrefix = ref('')
const listLoaded = ref(false)
const inputRefs = {}

const readMeta = (name) => document.querySelector(`meta[name="${name}"]`)?.content || ''

onMounted(() => {
    const metaBranchId = readMeta('branch-id')
    branchId.value = metaBranchId ? parseInt(metaBranchId) : (window.branchId || null)
    barcodePrefix.value = readMeta('barcode-prefix')

    loadSavedList()
})

// Keep the session-held list (filled from the inventory page) in step with this page
watch(
    () => items.value.map(item => item.inventory_id).join(','),
    () => {
        if (!listLoaded.value) return
        axios.post('/inventory/barcode-update/items', { inventory_ids: items.value.map(item => item.inventory_id) })
            .catch(error => console.error('Error syncing barcode update list:', error))
    }
)

const setInputRef = (el, inventoryId) => {
    if (el) inputRefs[inventoryId] = el
}

const focusInput = (item) => {
    nextTick(() => {
        const input = item && inputRefs[item.inventory_id]
        if (input) {
            input.focus()
            input.select()
        }
    })
}

const focusNext = (index) => focusInput(items.value[index + 1])

const resultingBarcode = (item) => `${item.next_prefix || ''}${item.new_number || ''}`

const isChanged = (item) => (item.new_number || '') !== (item.barcode_number || '')

const duplicateBarcodes = computed(() => {
    const productsByBarcode = {}
    items.value.filter(isChanged).forEach(item => {
        const barcode = resultingBarcode(item)
        productsByBarcode[barcode] = productsByBarcode[barcode] || new Set()
        productsByBarcode[barcode].add(item.product_id)
    })

    return new Set(Object.keys(productsByBarcode).filter(barcode => productsByBarcode[barcode].size > 1))
})

const rowError = (item) => {
    if (item.server_error) return item.server_error
    if (!isChanged(item)) return ''
    if (!item.new_number) return 'Enter a barcode.'
    if (!BARCODE_PATTERN.test(item.new_number)) return 'Only letters, numbers, dots, dashes and underscores.'
    if (item.new_number.length > 64) return 'At most 64 characters.'
    if (duplicateBarcodes.value.has(resultingBarcode(item))) return 'Same barcode entered for another product.'
    return ''
}

const changedCount = computed(() => items.value.filter(isChanged).length)
const errorCount = computed(() => items.value.filter(item => rowError(item)).length)

const toRow = (data) => ({
    ...data,
    new_number: data.barcode_number || '',
    server_error: '',
})

const fetchItems = async (params) => {
    const response = await axios.get('/inventory/barcode-update/items', { params })
    return response.data?.data || []
}

const addRows = (rows) => {
    const existing = new Set(items.value.map(item => item.inventory_id))
    const fresh = rows.filter(row => !existing.has(row.inventory_id)).map(toRow)
    items.value.push(...fresh)

    if (fresh.length > 0) focusInput(items.value[items.value.length - fresh.length])

    return fresh.length
}

const addWithLoading = async (text, params, notFoundMessage) => {
    loading.value = true
    loadingText.value = text

    try {
        const rows = await fetchItems(params)
        if (rows.length === 0) {
            toast.warning(notFoundMessage)
            return
        }

        const added = addRows(rows)
        if (added === 0) {
            toast.warning('Already in the list')
        } else {
            toast.success(added === 1 ? `Added: ${rows[0].name}` : `Added ${added} batches of ${rows[0].name}`)
        }
    } catch (error) {
        console.error('Error loading items:', error)
        toast.error(error.response?.data?.message || 'Error loading product inventory')
    } finally {
        loading.value = false
    }
}

const handleProductSelect = (product) => {
    if (!product?.code) return
    addWithLoading('Loading product details...', { product_code: product.code }, `No stock rows found for ${product.code} in this branch`)
}

const handleBarcodeScan = (barcode) => {
    if (!barcode) return
    addWithLoading('Scanning barcode...', { barcode }, `Barcode not found: ${barcode}`)
}

const handleCodeSearch = (code) => {
    if (!code || code.length < 2) return
    addWithLoading('Loading...', { product_code: code }, `No stock rows found for ${code} in this branch`)
}

const loadSavedList = async () => {
    const savedIds = (() => {
        try {
            const parsed = JSON.parse(readMeta('selected-inventory-ids') || '[]')
            return Array.isArray(parsed) ? parsed.map(Number).filter(id => Number.isInteger(id) && id > 0) : []
        } catch {
            return []
        }
    })()

    if (savedIds.length === 0) {
        listLoaded.value = true
        return
    }

    loading.value = true
    loadingText.value = 'Loading product details...'

    try {
        const added = addRows(await fetchItems({ inventory_ids: savedIds }))
        if (added > 0) {
            toast.success(`${added} item(s) loaded from your barcode update list.`)
        } else {
            toast.warning('No items in your barcode update list are available in this branch.')
        }
    } catch (error) {
        console.error('Error loading saved list:', error)
        toast.error('Error loading your barcode update list')
    } finally {
        loading.value = false
        listLoaded.value = true
    }
}

const generateNumbers = async (count) => {
    const response = await axios.post('/inventory/barcode-update/generate', { count })
    return response.data?.data?.barcode_numbers || []
}

const generateFor = async (item) => {
    try {
        const [number] = await generateNumbers(1)
        if (number) {
            item.new_number = number
            item.server_error = ''
            focusInput(item)
        }
    } catch (error) {
        toast.error(error.response?.data?.message || 'Could not generate a barcode')
    }
}

const generateForAll = async () => {
    if (!window.confirm(`Give all ${items.value.length} item(s) a new barcode from the counter?`)) return

    loading.value = true
    loadingText.value = 'Generating barcodes...'
    try {
        for (let start = 0; start < items.value.length; start += 500) {
            const chunk = items.value.slice(start, start + 500)
            const numbers = await generateNumbers(chunk.length)
            chunk.forEach((item, offset) => {
                item.new_number = numbers[offset] || item.new_number
                item.server_error = ''
            })
        }
    } catch (error) {
        toast.error(error.response?.data?.message || 'Could not generate barcodes')
    } finally {
        loading.value = false
    }
}

const resetItem = (item) => {
    item.new_number = item.barcode_number || ''
    item.server_error = ''
}

const resetAll = () => items.value.forEach(resetItem)

const removeItem = (item) => {
    items.value = items.value.filter(row => row.inventory_id !== item.inventory_id)
    delete inputRefs[item.inventory_id]
}

const save = async () => {
    const changed = items.value.filter(isChanged)
    if (changed.length === 0 || errorCount.value > 0) return

    saving.value = true
    loading.value = true
    loadingText.value = 'Updating barcodes...'

    try {
        const response = await axios.post('/inventory/barcode-update/save', {
            items: changed.map(item => ({ inventory_id: item.inventory_id, barcode_number: item.new_number })),
        })

        toast.success(response.data?.message || 'Barcodes updated')
        items.value = []
    } catch (error) {
        const data = error.response?.data
        const rowErrors = Array.isArray(data?.data) ? data.data : []
        rowErrors.forEach(row => {
            const item = items.value.find(entry => entry.inventory_id === row.inventory_id)
            if (item) item.server_error = row.message
        })

        const validationMessage = data?.errors ? Object.values(data.errors).flat()[0] : null
        toast.error(validationMessage || data?.message || 'Could not update barcodes')
    } finally {
        saving.value = false
        loading.value = false
    }
}
</script>
