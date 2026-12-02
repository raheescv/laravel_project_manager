<template>
    <tr>
        <td class="d-none d-xl-table-cell">{{ item.id }}</td>
        <td class="d-none d-lg-table-cell text-center">{{ formatDate(item.updated_at) }}</td>
        <td class="d-none d-xl-table-cell">{{ item.brand_name || 'N/A' }}</td>
        <td class="d-none d-xl-table-cell">{{ item.category_name || 'N/A' }}</td>
        <td>
            <div>{{ item.product_name || 'N/A' }}</div>
            <small class="text-muted d-none d-md-inline">{{ item.product_code || '' }}</small>
        </td>
        <td class="text-end d-none d-lg-table-cell">
            <ProductFieldInput v-if="canEditBarcode" type="text" field="barcode_number" :item-id="item.id"
                :value="item.barcode_number" :prefix="item.barcode_prefix || ''" @change="handleProductFieldUpdate" />
            <template v-else>{{ item.barcode || 'N/A' }}</template>
        </td>
        <template v-if="canEditPrice">
            <td class="text-end d-none d-lg-table-cell">
                <ProductFieldInput field="cost" :item-id="item.id" :value="item.cost" @change="handleProductFieldUpdate" />
            </td>
            <td class="text-end d-none d-lg-table-cell">
                <ProductFieldInput field="mrp" :item-id="item.id" :value="item.mrp" @change="handleProductFieldUpdate" />
            </td>
        </template>
        <td class="text-end">
            <PhysicalQuantityInput :value="item.physical_quantity" :item-id="item.id"
                @change="handleQuantityUpdate" />
        </td>
        <td class="text-end d-none d-md-table-cell text-nowrap">
            {{ formatNumber(item.recorded_quantity) }}
            <button v-if="canRefresh && item.status === 'pending' && hasStockChanged" type="button"
                class="btn btn-link btn-sm p-0 ms-1 refresh-item-btn" :disabled="refreshing"
                :title="`Current stock is ${formatNumber(item.live_quantity)} — click to update recorded qty`" @click="emit('refresh-item', item.id)">
                <i class="fa fa-refresh" :class="{ 'fa-spin': refreshing }"></i>
            </button>
        </td>
        <td class="text-end">
            <DifferenceDisplay :physical-qty="item.physical_quantity" :recorded-qty="item.recorded_quantity" />
        </td>
        <td>
            <StatusBadge :status="item.status" :item-id="item.id" :product-name="item.product_name"
                @status-change="handleStatusChange" />
        </td>
    </tr>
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
.refresh-item-btn {
    color: #64748b;
    line-height: 1;
    text-decoration: none;
}

.refresh-item-btn:hover:not(:disabled) {
    color: #0d6efd;
}
</style>
