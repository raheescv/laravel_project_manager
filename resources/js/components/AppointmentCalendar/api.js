import axios from 'axios'

const http = axios.create({
    headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        Accept: 'application/json',
    },
})

const dataset = document.getElementById('appointment-calendar-app')?.dataset ?? {}

/** What the server told the page: today, branch, currency, viewer (staff = scoped), can, statuses, urls. */
export const pageConfig = JSON.parse(dataset.config || '{}')

const withId = (url, id) => url.replace('__ID__', id)

export const formatMoney = (value) => {
    const decimals = Number.isInteger(pageConfig.decimals) ? pageConfig.decimals : 2
    const amount = Number(value || 0).toLocaleString('en-US', { minimumFractionDigits: decimals, maximumFractionDigits: decimals })

    return `${pageConfig.currency || ''} ${amount}`.trim()
}

/** The first readable message of a failed request. */
export const errorMessage = (error, fallback = 'Something went wrong. Please try again.') => {
    const data = error?.response?.data
    const firstFieldError = data?.errors ? Object.values(data.errors)[0]?.[0] : null

    return firstFieldError || data?.message || fallback
}

/** The service catalogue is fetched once per page and shared by every booking sheet. */
let servicesRequest = null

export const calendarApi = {
    data: (from, to, month) => http.get(pageConfig.urls.data, { params: { from, to, month } }).then((r) => r.data.data),
    services: () =>
        (servicesRequest ??= http
            .get(pageConfig.urls.services)
            .then((r) => r.data.data)
            .catch((error) => {
                servicesRequest = null
                throw error
            })),
    customers: (query, signal) =>
        http.get(pageConfig.urls.customers, { params: { query, model: 'customer' }, signal }).then((r) => r.data.items ?? []),
    book: (payload) => http.post(pageConfig.urls.book, payload).then((r) => r.data),
    update: (id, payload) => http.put(withId(pageConfig.urls.update, id), payload).then((r) => r.data),
    addServices: (id, items, extra = {}) => http.post(withId(pageConfig.urls.addServices, id), { items, ...extra }).then((r) => r.data),
    history: (id) => http.get(withId(pageConfig.urls.history, id)).then((r) => r.data.data),
    status: (id, status) => http.patch(withId(pageConfig.urls.status, id), { status }).then((r) => r.data),
    checkout: (id) => http.post(withId(pageConfig.urls.checkout, id)).then((r) => r.data),
    markOff: (payload) => http.post(pageConfig.urls.markOff, payload).then((r) => r.data),
}
