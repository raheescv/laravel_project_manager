<template>
    <div class="stock-adjustment-page">
        <!-- Loading Overlay -->
        <LoadingOverlay :show="loading" :text="loadingText" />

        <!-- Product Search Bar -->
        <ProductSearchBar :branch-id="branchId" @product-selected="handleProductSelect" @barcode-scanned="handleBarcodeScan"
            @code-searched="handleCodeSearch" />

        <!-- Selected Items Table -->
        <SelectedItemsTable :items="selectedItems" @remove="handleRemoveItem" @update-adjustment="handleUpdateAdjustment"
            @update-adjusted-quantity="handleUpdateAdjustedQuantity"
            @update-cost="handleUpdateCost" />

        <!-- Stock Adjustment Form -->
        <StockAdjustmentForm v-if="selectedItems.length > 0" :items="selectedItems" :branch-id="branchId"
            @success="handleSuccess" @error="handleError" @loading="handleFormLoading" />
    </div>
</template>

<script setup>
import { ref, onMounted, watch } from 'vue'
import { useToast } from 'vue-toastification'
import axios from 'axios'
import ProductSearchBar from '../../ProductSearchBar.vue'
import SelectedItemsTable from './SelectedItemsTable.vue'
import StockAdjustmentForm from './StockAdjustmentForm.vue'
import LoadingOverlay from '../../LoadingOverlay.vue'

// Constants
const LOADING_TEXTS = {
    PRODUCT_DETAILS: 'Loading product details...',
    SCANNING: 'Scanning barcode...',
    SAVING: 'Saving stock adjustment...',
    DEFAULT: 'Loading...',
}

// Composables
const toast = useToast()

// State
const selectedItems = ref([])
const loading = ref(false)
const loadingText = ref(LOADING_TEXTS.DEFAULT)
const branchId = ref(null)
const listLoaded = ref(false)

// Initialize branch ID
onMounted(() => {
    const metaBranchId = document.querySelector('meta[name="branch-id"]')?.content
    branchId.value = metaBranchId ? parseInt(metaBranchId) : (window.branchId || null)

    loadSelectedInventoryItemsFromSession()
})

// Keep the session-held list (filled from the inventory page) in step with this page
const syncListToSession = async (inventoryIds) => {
    try {
        await axios.post('/inventory/stock-adjustment/items', { inventory_ids: inventoryIds })
    } catch (error) {
        console.error('Error syncing stock adjustment list:', error)
    }
}

watch(
    () => selectedItems.value.map(item => item.inventory_id).join(','),
    () => {
        if (!listLoaded.value) return
        syncListToSession(selectedItems.value.map(item => item.inventory_id))
    }
)

// Helper: Get item identifier
const getItemId = (item) => item.inventory_id

// Helper: Find item by ID
const findItemById = (itemId) => {
    return selectedItems.value.find(item => getItemId(item) === itemId)
}

// Helper: Check if product already exists
const isProductAlreadyAdded = (product) => {
    const inventoryId = product.inventory_id
    return selectedItems.value.some(item => getItemId(item) === inventoryId)
}

// Helper: Transform inventory data to product format
const transformInventoryToProduct = (inventoryData) => ({
    id: inventoryData.id,
    product_id: inventoryData.product_id,
    inventory_id: inventoryData.inventory_id,
    code: inventoryData.code,
    name: inventoryData.name,
    barcode: inventoryData.barcode,
    cost: inventoryData.cost || 0,
    mrp: inventoryData.mrp || 0,
})

// Helper: Fetch inventory data
const fetchInventoryData = async (params) => {
    const normalizedBranchId = Number(branchId.value)
    const response = await axios.get('/inventory/product/getProduct', {
        params: {
            ...params,
            limit: 1,
            ...(Number.isInteger(normalizedBranchId) && normalizedBranchId > 0 ? { branch_id: normalizedBranchId } : {}),
        },
    })
    return response.data?.data?.[0] || null
}

// Helper: Create stock adjustment item
const createStockAdjustmentItem = (product, inventoryData) => ({
    id: product.inventory_id,
    product_id: product.product_id,
    inventory_id: product.inventory_id,
    code: product.code,
    name: product.name,
    barcode: inventoryData?.barcode || product.barcode,
    current_quantity: inventoryData?.quantity || 0,
    adjustment_quantity: 0,
    adjusted_quantity: inventoryData?.quantity || 0,
    difference: 0,
    cost: product.cost || inventoryData?.cost || 0,
    product_cost: product.cost,
    mrp: product.mrp,
    batch: inventoryData?.batch || 'General',
    branch_id: branchId.value || inventoryData?.branch_id,
})

// Helper: Add product with loading state
const addProductWithLoading = async (loadingMessage, fetchFn) => {
    loading.value = true
    loadingText.value = loadingMessage

    try {
        const inventoryData = await fetchFn()

        if (!inventoryData) {
            return null
        }

        const product = transformInventoryToProduct(inventoryData)

        if (isProductAlreadyAdded(product)) {
            toast.warning('Product already added to the list')
            return null
        }

        const newItem = createStockAdjustmentItem(product, inventoryData)
        selectedItems.value.push(newItem)
        toast.success(`Added: ${newItem.name}`)

        return newItem
    } catch (error) {
        console.error('Error fetching inventory:', error)
        toast.error('Error loading product inventory')
        return null
    } finally {
        loading.value = false
    }
}

// Handlers
const handleProductSelect = async (product) => {
    if (!product) return

    if (isProductAlreadyAdded(product)) {
        toast.warning('Product already added to the list')
        return
    }

    await addProductWithLoading( LOADING_TEXTS.PRODUCT_DETAILS, () => fetchInventoryData({ productCode: product.code }) )
}

const handleBarcodeScan = async (barcode) => {
    if (!barcode) return

    const result = await addProductWithLoading( LOADING_TEXTS.SCANNING, () => fetchInventoryData({ productBarcode: barcode }) )

    if (!result) {
        toast.warning(`Barcode not found: ${barcode}`)
    }
}

const handleCodeSearch = async (code) => {
    if (!code || code.length < 2) return

    await addProductWithLoading( LOADING_TEXTS.DEFAULT, () => fetchInventoryData({ productCode: code }) )
}

const getSelectedInventoryIdsFromMeta = () => {
    const metaContent = document.querySelector('meta[name="selected-inventory-ids"]')?.content

    if (!metaContent) {
        return []
    }

    try {
        const parsedIds = JSON.parse(metaContent)
        if (!Array.isArray(parsedIds)) {
            return []
        }

        return parsedIds
            .map((id) => Number.parseInt(id, 10))
            .filter((id) => Number.isInteger(id) && id > 0)
    } catch (error) {
        console.error('Error parsing selected inventory IDs:', error)
        return []
    }
}

const loadSelectedInventoryItemsFromSession = async () => {
    const selectedInventoryIds = getSelectedInventoryIdsFromMeta()

    if (selectedInventoryIds.length === 0) {
        listLoaded.value = true
        return
    }

    loading.value = true
    loadingText.value = LOADING_TEXTS.PRODUCT_DETAILS

    try {
        const normalizedBranchId = Number(branchId.value)
        const response = await axios.get('/inventory/product/getProduct', {
            params: {
                inventory_ids: selectedInventoryIds.join(','),
                limit: selectedInventoryIds.length,
                page: 1,
                ...(Number.isInteger(normalizedBranchId) && normalizedBranchId > 0 ? { branch_id: normalizedBranchId } : {}),
            },
        })

        const products = response.data?.data || []
        const existingInventoryIds = new Set(selectedItems.value.map(item => item.inventory_id))
        let addedCount = 0

        products.forEach((inventoryData) => {
            if (existingInventoryIds.has(inventoryData.inventory_id)) {
                return
            }

            const product = transformInventoryToProduct(inventoryData)
            const newItem = createStockAdjustmentItem(product, inventoryData)
            selectedItems.value.push(newItem)
            existingInventoryIds.add(inventoryData.inventory_id)
            addedCount++
        })

        if (addedCount > 0) {
            toast.success(`${addedCount} item(s) loaded from your stock adjustment list.`)
        } else {
            toast.warning('No items in your stock adjustment list are available in this branch.')
        }
    } catch (error) {
        console.error('Error loading selected inventory items:', error)
        toast.error('Error loading selected inventory items')
    } finally {
        loading.value = false
        loadingText.value = LOADING_TEXTS.DEFAULT
        listLoaded.value = true
    }
}

const handleRemoveItem = (itemId) => {
    selectedItems.value = selectedItems.value.filter(
        item => getItemId(item) !== itemId
    )
    toast.info('Item removed')
}

const handleUpdateAdjustment = (itemId, adjustmentQuantity) => {
    const item = findItemById(itemId)
    if (item) {
        const currentQuantity = parseFloat(item.current_quantity) || 0
        const normalizedAdjustment = parseFloat(adjustmentQuantity) || 0

        item.adjustment_quantity = normalizedAdjustment
        item.adjusted_quantity = currentQuantity + normalizedAdjustment
        item.difference = normalizedAdjustment
    }
}

const handleUpdateAdjustedQuantity = (itemId, adjustedQuantity) => {
    const item = findItemById(itemId)
    if (item) {
        const currentQuantity = parseFloat(item.current_quantity) || 0
        const normalizedAdjustedQuantity = parseFloat(adjustedQuantity) || 0
        const adjustmentQuantity = normalizedAdjustedQuantity - currentQuantity

        item.adjusted_quantity = normalizedAdjustedQuantity
        item.adjustment_quantity = adjustmentQuantity
        item.difference = adjustmentQuantity
    }
}

const handleUpdateCost = (itemId, cost) => {
    const item = findItemById(itemId)
    if (item) {
        item.cost = cost
        item.product_cost = cost
    }
}

const handleSuccess = (message) => {
    toast.success(message || 'Stock adjustment saved successfully!')
    setTimeout(() => {
        selectedItems.value = []
    }, 2000)
}

const handleError = (message) => {
    toast.error(message || 'Error saving stock adjustment')
}

const handleFormLoading = (isLoading) => {
    loading.value = isLoading
    loadingText.value = isLoading ? LOADING_TEXTS.SAVING : LOADING_TEXTS.DEFAULT
}
</script>

<style scoped>
/* Component-specific styles if needed */
</style>
