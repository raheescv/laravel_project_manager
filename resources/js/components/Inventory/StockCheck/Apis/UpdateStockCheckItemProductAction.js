import axios from 'axios'

class UpdateStockCheckItemProductAction {
    async execute(stockCheckId, itemId, changes) {
        try {
            const response = await axios.put(`/inventory/stock-check/${stockCheckId}/items/${itemId}/product`, changes)
            return {
                success: response.data.success,
                data: response.data.data,
                message: response.data.message
            }
        } catch (error) {
            return {
                success: false,
                data: null,
                message: error.response?.data?.message || 'Failed to update product details'
            }
        }
    }
}

export default UpdateStockCheckItemProductAction
