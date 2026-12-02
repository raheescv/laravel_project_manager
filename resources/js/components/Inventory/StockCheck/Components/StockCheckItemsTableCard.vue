<template>
    <div class="col-12">
        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <div class="flex-grow-1">
                        <h6 class="card-title mb-1 fw-bold">{{ item.product_name || 'N/A' }}</h6>
                        <small class="text-muted d-block">{{ item.product_code || '' }}</small>
                    </div>
                    <StatusBadge :status="item.status" :item-id="item.id" :product-name="item.product_name"
                        @status-change="handleStatusChange" />
                </div>

                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <small class="text-muted d-block">Brand</small>
                        <span class="fw-medium">{{ item.brand_name || 'N/A' }}</span>
                    </div>
                    <div class="col-6">
                        <small class="text-muted d-block">Category</small>
                        <span class="fw-medium">{{ item.category_name || 'N/A' }}</span>
                    </div>
                </div>

                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <small class="text-muted d-block">Barcode</small>
                        <ProductFieldInput v-if="canEditBarcode" type="text" field="barcode_number" :item-id="item.id"
                            :value="item.barcode_number" :prefix="item.barcode_prefix || ''" @change="handleProductFieldUpdate" />
                        <span v-else class="fw-medium">{{ item.barcode || 'N/A' }}</span>
                    </div>
                    <div class="col-6">
                        <small class="text-muted d-block">Recorded Qty</small>
                        <span class="fw-medium">{{ formatNumber(item.recorded_quantity) }}</span>
                        <button v-if="canRefresh && item.status === 'pending' && hasStockChanged" type="button"
                            class="btn btn-link btn-sm p-0 ms-1 refresh-item-btn" :disabled="refreshing"
                            :title="`Current stock is ${formatNumber(item.live_quantity)} — click to update recorded qty`" @click="emit('refresh-item', item.id)">
                            <i class="fa fa-refresh" :class="{ 'fa-spin': refreshing }"></i>
                        </button>
                    </div>
                </div>

                <div v-if="canEditPrice" class="row g-2 mb-2">
                    <div class="col-6">
                        <small class="text-muted d-block mb-1">Cost</small>
                        <ProductFieldInput field="cost" :item-id="item.id" :value="item.cost" @change="handleProductFieldUpdate" />
                    </div>
                    <div class="col-6">
                        <small class="text-muted d-block mb-1">MRP</small>
                        <ProductFieldInput field="mrp" :item-id="item.id" :value="item.mrp" @change="handleProductFieldUpdate" />
                    </div>
                </div>

                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <small class="text-muted d-block mb-1">Physical Qty</small>
                        <PhysicalQuantityInput :value="item.physical_quantity" :item-id="item.id"
                            @change="handleQuantityUpdate" />
                    </div>
                    <div class="col-6">
                        <small class="text-muted d-block mb-1">Difference</small>
                        <DifferenceDisplay :physical-qty="item.physical_quantity" :recorded-qty="item.recorded_quantity" />
                    </div>
                </div>

                <div class="mt-2 pt-2 border-top">
                    <small class="text-muted">
                        <i class="fa fa-clock me-1"></i>
                        Updated: {{ formatDate(item.updated_at) }}
                    </small>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import PhysicalQuantityInput from '../Form/PhysicalQuantityInput.vue'
import ProductFieldInput from '../Form/ProductFieldInput.vue'
import DifferenceDisplay from './DifferenceDisplay.vue'
import StatusBadge from './StatusBadge.vue'

const props = defineProps({
    item: {
        type: Object,
        required: true
    },
    index: {
        type: Number,
        default: 0
    },
    canEditPrice: {
        type: Boolean,
        default: false
    },
    canEditBarcode: {
        type: Boolean,
        default: false
    },
    canRefresh: {
        type: Boolean,
        default: false
    },
    refreshing: {
        type: Boolean,
        default: false
    }
})

const hasStockChanged = computed(() => props.item.live_quantity !== undefined && props.item.live_quantity !== null
    && Number(props.item.live_quantity).toFixed(2) !== Number(props.item.recorded_quantity).toFixed(2))

const emit = defineEmits(['update-quantity', 'status-change-request', 'update-product-field', 'refresh-item'])

const handleProductFieldUpdate = (itemId, field, value, revert) => {
    emit('update-product-field', itemId, field, value, revert)
}

const handleStatusChange = (data) => {
    emit('status-change-request', data)
}

const handleQuantityUpdate = (itemId, quantity) => {
    emit('update-quantity', itemId, quantity)
}

const formatDate = (date) => {
    if (!date) return '_'
    return new Date(date).toLocaleString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true
    })
}

const formatNumber = (num) => {
    if (num === null || num === undefined) return '0.00'
    return parseFloat(num).toFixed(2)
}
</script>

<style scoped>
.card {
    border: 1px solid #dee2e6;
}

.refresh-item-btn {
    color: #64748b;
    line-height: 1;
    text-decoration: none;
}

.refresh-item-btn:hover:not(:disabled) {
    color: #0d6efd;
}

.card-title {
    font-size: 0.95rem;
    margin-bottom: 0.5rem;
}
</style>
