<template>
    <div class="stock-check-show-page">
        <LoadingOverlay :show="loading" :text="loadingText" />

        <div class="page-container">
            <StockCheckHeader :stock-check="stockCheck" :status-updating="statusUpdating"
                @status-change="handleHeaderStatusRequest" />

            <section class="section-card section-filters" aria-label="Filters">
                <StockCheckFilters :filters="filters" :categories="categories" :brands="brands"
                    @filter-changed="handleFilterChanged" />
            </section>

            <section class="section-card section-scanner" aria-label="Barcode scanner">
                <StockCheckBarcodeScanner :stock-check-id="stockCheckId" @scan-success="handleScanSuccess"
                    @scan-error="handleScanError" />
            </section>

            <section class="section-card section-table" aria-label="Stock check items">
                <div class="section-header">
                    <div class="d-flex align-items-center gap-2">
                        <h2 class="section-title">Items</h2>
                        <span v-if="pagination.total > 0" class="section-badge">{{ pagination.total }} item{{ pagination.total !== 1 ? 's' : '' }}</span>
                    </div>
                    <div class="d-flex align-items-center gap-2 ms-auto">
                        <button class="btn btn-sm btn-outline-success" @click="handleExport" :disabled="exporting">
                            <i class="bi bi-download me-1"></i>
                            {{ exporting ? 'Exporting...' : 'Export' }}
                        </button>
                        <label class="btn btn-sm btn-outline-primary mb-0" :class="{ disabled: importing }">
                            <i class="bi bi-upload me-1"></i>
                            {{ importing ? `Importing... ${importProgress}%` : 'Import' }}
                            <input type="file" ref="importFileInput" accept=".xlsx,.csv" class="d-none" @change="handleImport" :disabled="importing">
                        </label>
                    </div>
                </div>
                <StockCheckItemsTable :items="items" :loading="itemsLoading" :filters="filters" :pagination="pagination"
                    :can-edit-price="canEditPrice" :can-edit-barcode="canEditBarcode"
                    :can-refresh="stockCheck.status === 'pending'" :refreshing-item-id="refreshingItemId"
                    @refresh-item="handleRefreshItem"
                    @sort="handleSort" @page-change="handlePageChange" @update-quantity="handleUpdateQuantity"
                    @status-change-request="handleStatusChangeRequest" @update-product-field="handleProductFieldUpdate" />
            </section>

            <div class="action-bar">
                <div class="action-bar-inner">
                    <SaveStockCheckButton :loading="saving" :disabled="items.length === 0" @save="handleSave" />
                </div>
            </div>
        </div>

        <StatusChangeConfirmationModal :show="showStatusConfirmModal"
            :product-name="statusChangeData?.productName || ''"
            :current-status="statusChangeData?.currentStatus || 'pending'"
            :new-status="statusChangeData?.newStatus || 'completed'" @confirm="handleConfirmStatusChange"
            @cancel="handleCancelStatusChange" />

        <StatusChangeConfirmationModal :show="showHeaderStatusModal"
            :product-name="stockCheck.title || 'This stock check'"
            :current-status="stockCheck.status || 'pending'"
            :new-status="pendingHeaderStatus || 'completed'" @confirm="handleConfirmHeaderStatusChange"
            @cancel="handleCancelHeaderStatusChange" />
    </div>
</template>

<script setup>
import { ref, onMounted, onBeforeUnmount, computed } from 'vue'
import { useToast } from 'vue-toastification'
import StockCheckHeader from '../Components/StockCheckHeader.vue'
import StockCheckFilters from '../Components/StockCheckFilters.vue'
import StockCheckBarcodeScanner from '../Form/StockCheckBarcodeScanner.vue'
import StockCheckItemsTable from '../Components/StockCheckItemsTable.vue'
import SaveStockCheckButton from '../Form/SaveStockCheckButton.vue'
import LoadingOverlay from '../../../LoadingOverlay.vue'
import StatusChangeConfirmationModal from '../Components/StatusChangeConfirmationModal.vue'
import GetStockCheckAction from '../Apis/GetStockCheckAction.js'
import GetStockCheckItemsAction from '../Apis/GetStockCheckItemsAction.js'
import UpdateStockCheckAction from '../Apis/UpdateStockCheckAction.js'
import UpdateStockCheckStatusAction from '../Apis/UpdateStockCheckStatusAction.js'
import UpdateStockCheckItemProductAction from '../Apis/UpdateStockCheckItemProductAction.js'
import RefreshStockCheckItemAction from '../Apis/RefreshStockCheckItemAction.js'

const toast = useToast()
const getStockCheckAction = new GetStockCheckAction()
const getStockCheckItemsAction = new GetStockCheckItemsAction()
const updateStockCheckAction = new UpdateStockCheckAction()
const updateStockCheckStatusAction = new UpdateStockCheckStatusAction()
const updateStockCheckItemProductAction = new UpdateStockCheckItemProductAction()
const refreshStockCheckItemAction = new RefreshStockCheckItemAction()

const metaFlag = (name) => document.querySelector(`meta[name="${name}"]`)?.content === '1'
const canEditPrice = metaFlag('can-edit-stock-check-price')
const canEditBarcode = metaFlag('can-edit-stock-check-barcode')

const stockCheckId = ref(null)
const stockCheck = ref({})
const items = ref([])
const categories = ref([])
const brands = ref([])
const loading = ref(false)
const itemsLoading = ref(false)
const saving = ref(false)
const loadingText = ref('Loading...')
const showStatusConfirmModal = ref(false)
const statusChangeData = ref(null)
const showHeaderStatusModal = ref(false)
const pendingHeaderStatus = ref(null)
const statusUpdating = ref(false)
const exporting = ref(false)
const refreshingItemId = ref(null)
const importing = ref(false)
const importFileInput = ref(null)
const importProgress = ref(0)
let importChannel = null
let importChannelName = null
let importEventName = null

const filters = ref({
    category_id: '',
    brand_id: '',
    recorded_qty_condition: '',
    status: 'pending',
    difference_condition: '',
    search: '',
    per_page: 10,
    page: 1,
    sort_field: 'stock_check_items.updated_at',
    sort_direction: 'desc'
})

const pagination = ref({
    current_page: 1,
    last_page: 1,
    per_page: 20,
    total: 0
})

const initializeStockCheckId = () => {
    const metaId = document.querySelector('meta[name="stock-check-id"]')?.content
    if (metaId) {
        stockCheckId.value = parseInt(metaId)
    } else {
        const pathParts = window.location.pathname.split('/')
        const idIndex = pathParts.indexOf('stock-check')
        if (idIndex !== -1 && pathParts[idIndex + 1]) {
            stockCheckId.value = parseInt(pathParts[idIndex + 1])
        }
    }
}

const fetchStockCheck = async () => {
    if (!stockCheckId.value) return

    loading.value = true
    loadingText.value = 'Loading stock check...'
    try {
        const result = await getStockCheckAction.execute(stockCheckId.value)
        if (result.success) {
            stockCheck.value = result.data
        } else {
            toast.error(result.message)
        }
    } catch (error) {
        toast.error('Failed to load stock check')
        console.error(error)
    } finally {
        loading.value = false
    }
}

const fetchCategories = async () => {
    try {
        const response = await fetch('/api/v1/categories', {
            headers: {
                'Accept': 'application/json'
            }
        })
        const data = await response.json()
        categories.value = data?.data || []
    } catch (error) {
        console.error('Failed to fetch categories:', error)
        categories.value = []
    }
}

const fetchBrands = async () => {
    try {
        const response = await fetch('/api/v1/brands', {
            headers: {
                'Accept': 'application/json'
            }
        })
        const data = await response.json()
        brands.value = data?.data || []
    } catch (error) {
        console.error('Failed to fetch brands:', error)
        brands.value = []
    }
}

const fetchItems = async () => {
    if (!stockCheckId.value) return

    itemsLoading.value = true
    try {
        const params = {
            ...filters.value
        }

        const result = await getStockCheckItemsAction.execute(stockCheckId.value, params)

        if (result.success) {
            const data = result.data
            if (data.data) {
                // Replace items only after successful fetch to prevent jumping
                items.value = data.data
                pagination.value = {
                    current_page: data.current_page,
                    last_page: data.last_page,
                    per_page: data.per_page,
                    total: data.total
                }
            } else {
                items.value = Array.isArray(data) ? data : []
            }
        } else {
            toast.error(result.message)
            // Only clear items on error, not during loading
            items.value = []
        }
    } catch (error) {
        toast.error('Failed to load items')
        console.error(error)
        // Only clear items on error, not during loading
        items.value = []
    } finally {
        itemsLoading.value = false
    }
}

const handleFilterChanged = (newFilters) => {
    filters.value = { ...filters.value, ...newFilters, page: 1 }
    fetchItems()
}

const handleSort = (field, direction) => {
    filters.value.sort_field = field
    filters.value.sort_direction = direction
    fetchItems()
}

const handlePageChange = (page) => {
    filters.value.page = page
    fetchItems()
}

const handleUpdateQuantity = async (itemId, quantity) => {
    const item = items.value.find(i => i.id === itemId)
    if (!item || !stockCheckId.value) return

    const previousQuantity = item.physical_quantity
    item.physical_quantity = quantity
    item.difference = item.physical_quantity - item.recorded_quantity

    const result = await updateStockCheckAction.execute(stockCheckId.value, [{ id: itemId, physical_quantity: quantity }])
    if (!result.success) {
        item.physical_quantity = previousQuantity
        item.difference = item.physical_quantity - item.recorded_quantity
        toast.error(result.message || 'Failed to save quantity')
        return
    }
    item.updated_at = new Date().toISOString()
    toast.success(`${item.product_name || 'Item'}: quantity saved`, { timeout: 1500 })
}

const productFieldLabels = { cost: 'Cost', mrp: 'MRP', barcode_number: 'Barcode' }

const handleProductFieldUpdate = async (itemId, field, value, revert) => {
    if (!stockCheckId.value) return
    const result = await updateStockCheckItemProductAction.execute(stockCheckId.value, itemId, { [field]: value })
    if (!result.success) {
        revert?.()
        toast.error(result.message)
        return
    }
    items.value
        .filter(i => i.product_id === result.data.product_id)
        .forEach(i => {
            if (canEditPrice) {
                i.cost = result.data.cost
                i.mrp = result.data.mrp
            }
            i.barcode_number = result.data.barcode_number
            i.barcode = result.data.barcode
        })
    toast.success(`${productFieldLabels[field] || 'Product'} updated`)
}

const handleRefreshItem = async (itemId) => {
    if (!stockCheckId.value || refreshingItemId.value) return
    refreshingItemId.value = itemId
    try {
        const result = await refreshStockCheckItemAction.execute(stockCheckId.value, itemId)
        if (!result.success) {
            toast.error(result.message)
            return
        }
        const item = items.value.find(i => i.id === itemId)
        if (item) {
            item.recorded_quantity = result.data.recorded_quantity
            item.live_quantity = result.data.recorded_quantity
            item.difference = item.physical_quantity - item.recorded_quantity
            item.updated_at = result.data.updated_at
        }
        toast.success(result.message)
    } finally {
        refreshingItemId.value = null
    }
}

const handleStatusChangeRequest = (data) => {
    statusChangeData.value = data
    showStatusConfirmModal.value = true
}

const handleConfirmStatusChange = async () => {
    if (!statusChangeData.value || !stockCheckId.value) {
        showStatusConfirmModal.value = false
        statusChangeData.value = null
        return
    }

    try {
        // Update the item status instantly in the database
        const item = items.value.find(i => i.id === statusChangeData.value.itemId)
        if (!item) {
            toast.error('Item not found')
            showStatusConfirmModal.value = false
            statusChangeData.value = null
            return
        }

        const result = await updateStockCheckAction.execute(stockCheckId.value, [{
            id: statusChangeData.value.itemId,
            physical_quantity: item.physical_quantity,
            status: statusChangeData.value.newStatus
        }])

        if (result.success) {
            // Update the item status locally for immediate UI feedback
            item.status = statusChangeData.value.newStatus
            toast.success(`Status changed to ${statusChangeData.value.newStatus === 'completed' ? 'Completed' : 'Pending'}`)
        } else {
            toast.error(result.message || 'Failed to update status')
        }
    } catch (error) {
        toast.error(error.message || 'Failed to update status')
        console.error(error)
    } finally {
        showStatusConfirmModal.value = false
        statusChangeData.value = null
    }
}

const handleCancelStatusChange = () => {
    showStatusConfirmModal.value = false
    statusChangeData.value = null
}

const handleHeaderStatusRequest = (status) => {
    pendingHeaderStatus.value = status
    showHeaderStatusModal.value = true
}

const handleConfirmHeaderStatusChange = async () => {
    const status = pendingHeaderStatus.value
    showHeaderStatusModal.value = false
    pendingHeaderStatus.value = null
    if (!status || !stockCheckId.value) return

    statusUpdating.value = true
    try {
        const result = await updateStockCheckStatusAction.execute(stockCheckId.value, status)
        if (result.success) {
            stockCheck.value = { ...stockCheck.value, status }
            toast.success(result.message)
        } else {
            toast.error(result.message || 'Failed to update status')
        }
    } catch (error) {
        toast.error(error.message || 'Failed to update status')
        console.error(error)
    } finally {
        statusUpdating.value = false
    }
}

const handleCancelHeaderStatusChange = () => {
    showHeaderStatusModal.value = false
    pendingHeaderStatus.value = null
}

const handleScanSuccess = (item) => {
    const name = item?.product?.name || item?.product?.code || 'Item'
    const counted = Number(item?.physical_quantity ?? 0)
    toast.success(`${name}: counted ${counted}`, { timeout: 2500 })
    filters.value = { ...filters.value, page: 1, sort_field: 'stock_check_items.updated_at', sort_direction: 'desc' }
    fetchItems()
}

const handleScanError = (error) => {
    toast.error(error || 'Barcode scan failed')
}

const handleSave = async () => {
    saving.value = true
    try {
        const itemsToUpdate = items.value.map(item => ({
            id: item.id,
            physical_quantity: item.physical_quantity,
            status: item.status
        }))

        const result = await updateStockCheckAction.execute(stockCheckId.value, itemsToUpdate)

        if (result.success) {
            toast.success('Stock check updated successfully')
            fetchItems()
        } else {
            toast.error(result.message || 'Failed to update stock check')
        }
    } catch (error) {
        toast.error(error.message || 'Failed to update stock check')
        console.error(error)
    } finally {
        saving.value = false
    }
}

const handleExport = async () => {
    if (!stockCheckId.value) return
    exporting.value = true
    try {
        const response = await fetch(`/inventory/stock-check/${stockCheckId.value}/export`, {
            headers: { 'Accept': 'application/octet-stream' }
        })
        if (!response.ok) throw new Error('Export failed')
        const blob = await response.blob()
        const url = window.URL.createObjectURL(blob)
        const a = document.createElement('a')
        a.href = url
        a.download = `stock-check-${stockCheckId.value}-${new Date().toISOString().slice(0, 10)}.xlsx`
        document.body.appendChild(a)
        a.click()
        a.remove()
        window.URL.revokeObjectURL(url)
        toast.success('Export downloaded successfully')
    } catch (error) {
        toast.error('Failed to export stock check items')
        console.error(error)
    } finally {
        exporting.value = false
    }
}

const handleImport = async (event) => {
    const file = event.target.files[0]
    if (!file || !stockCheckId.value) return

    importing.value = true
    importProgress.value = 0
    try {
        const formData = new FormData()
        formData.append('file', file)

        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content
        const response = await fetch(`/inventory/stock-check/${stockCheckId.value}/import`, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            body: formData
        })

        const result = await response.json()

        if (result.success) {
            toast.info(result.message)
        } else {
            toast.error(result.message || 'Import failed')
            importing.value = false
        }
    } catch (error) {
        toast.error('Failed to import stock check items')
        console.error(error)
        importing.value = false
    } finally {
        if (importFileInput.value) {
            importFileInput.value.value = ''
        }
    }
}

const subscribeToPusher = () => {
    const userId = document.querySelector('meta[name="auth-user-id"]')?.content

    if (!userId || !window.Echo) {
        return
    }

    importChannelName = `file-import-channel-${userId}`
    importEventName = `.file-import-event-${userId}`
    importChannel = window.Echo.channel(importChannelName)

    importChannel.listen(importEventName, (data) => {
        if (data.type !== 'StockCheck') return

        importProgress.value = Math.max(0, Math.round(data.progress ?? 0))

        if (data.message && data.progress < 100) {
            toast.info(data.message)
        }

        if (data.progress >= 100) {
            importing.value = false
            importProgress.value = 0
            fetchItems()
            toast.success('Import completed!')
        }
    })
}

const unsubscribeFromPusher = () => {
    if (window.Echo && importChannelName) {
        window.Echo.leave(importChannelName)
    }

    importChannel = null
    importChannelName = null
    importEventName = null
}

onMounted(() => {
    initializeStockCheckId()
    fetchStockCheck()
    fetchItems()
    fetchCategories()
    fetchBrands()
    subscribeToPusher()
})

onBeforeUnmount(() => {
    unsubscribeFromPusher()
})
</script>

<style scoped>
.stock-check-show-page {
    --page-bg: linear-gradient(165deg, #f0f4f8 0%, #e2e8f0 35%, #f8fafc 100%);
    --section-bg: #ffffff;
    --section-shadow: 0 1px 3px rgba(0, 0, 0, 0.06);
    --section-shadow-hover: 0 4px 12px rgba(0, 0, 0, 0.08);
    --border-subtle: rgba(0, 0, 0, 0.06);
    --accent: #0d6efd;
    --accent-muted: rgba(13, 110, 253, 0.12);
    min-height: 100vh;
    padding: 1.5rem 1rem 5rem;
    background: var(--page-bg);
    background-attachment: fixed;
}

.page-container {
    max-width: 1400px;
    margin: 0 auto;
}

.section-card {
    background: var(--section-bg);
    border-radius: 12px;
    box-shadow: var(--section-shadow);
    border: 1px solid var(--border-subtle);
    margin-bottom: 1.25rem;
    overflow: hidden;
    transition: box-shadow 0.2s ease, transform 0.2s ease;
}

.section-card:hover {
    box-shadow: var(--section-shadow-hover);
}

.section-card :deep(.card) {
    border: none !important;
    box-shadow: none !important;
    margin-bottom: 0 !important;
    border-radius: 0 !important;
}

.section-table :deep(.stock-check-items-table .card) {
    border: none !important;
    box-shadow: none !important;
    background: transparent !important;
}

.section-filters :deep(.card-body),
.section-scanner :deep(.card-body) {
    padding: 1rem 1.25rem;
}

.section-table {
    padding: 1.25rem 1.25rem 1rem;
}

.section-header {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    margin-bottom: 1rem;
    padding-bottom: 0.75rem;
    border-bottom: 1px solid var(--border-subtle);
}

.section-title {
    font-size: 1.125rem;
    font-weight: 600;
    color: #1e293b;
    margin: 0;
    letter-spacing: -0.01em;
}

.section-badge {
    font-size: 0.8125rem;
    font-weight: 500;
    color: #64748b;
    background: var(--accent-muted);
    color: var(--accent);
    padding: 0.25rem 0.625rem;
    border-radius: 999px;
}

.action-bar {
    position: sticky;
    bottom: 0;
    left: 0;
    right: 0;
    padding: 1rem 0 0;
    margin: 0.5rem 0 -1rem;
    background: linear-gradient(to top, rgba(240, 244, 248, 0.98) 60%, transparent);
    backdrop-filter: blur(8px);
    -webkit-backdrop-filter: blur(8px);
}

.action-bar-inner {
    max-width: 1400px;
    margin: 0 auto;
    display: flex;
    justify-content: flex-end;
}

.action-bar-inner :deep(button) {
    border-radius: 10px;
    font-weight: 600;
    padding: 0.625rem 1.5rem;
    box-shadow: 0 2px 8px rgba(13, 110, 253, 0.25);
    transition: transform 0.15s ease, box-shadow 0.2s ease;
}

.action-bar-inner :deep(button:hover:not(:disabled)) {
    transform: translateY(-1px);
    box-shadow: 0 4px 12px rgba(13, 110, 253, 0.35);
}

.action-bar-inner :deep(button:active:not(:disabled)) {
    transform: translateY(0);
}

@media (max-width: 576px) {
    .stock-check-show-page {
        padding: 0.75rem 0.5rem 4.5rem;
    }

    .section-table {
        padding: 1rem;
    }

    .section-title {
        font-size: 1rem;
    }
}
</style>
