import axios from 'axios'

class RefreshStockCheckItemAction {
    async execute(stockCheckId, itemId) {
        try {
            const response = await axios.post(`/inventory/stock-check/${stockCheckId}/items/${itemId}/refresh`)
            return {
                success: response.data.success,
                data: response.data.data,
                message: response.data.message
            }
        } catch (error) {
            return {
                success: false,
                data: null,
                message: error.response?.data?.message || 'Failed to refresh item'
            }
        }
    }
}

export default RefreshStockCheckItemAction
