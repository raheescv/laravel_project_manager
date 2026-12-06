import axios from 'axios'

const http = axios.create({
    headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        Accept: 'application/json',
    },
})

const dataset = document.getElementById('kitchen-production-app')?.dataset ?? {}

/** What the server told the page: production (null when new), today, branch, currency, decimals, urls. */
export const pageConfig = JSON.parse(dataset.config || '{}')

export const formatQty = (value) => Number(value || 0).toLocaleString('en-US', { maximumFractionDigits: 3 })

export const formatMoney = (value) => {
    const decimals = Number.isInteger(pageConfig.decimals) ? pageConfig.decimals : 2
    const amount = Number(value || 0).toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals })

    return `${pageConfig.currency || ''} ${amount}`.trim()
}

export const productionApi = {
    products: (search, signal) => http.get(pageConfig.urls.products, { params: { search }, signal }).then((response) => response.data.data),
    save: (payload) => {
        const request = pageConfig.production ? http.put(pageConfig.urls.save, payload) : http.post(pageConfig.urls.save, payload)

        return request.then((response) => response.data)
    },
}
