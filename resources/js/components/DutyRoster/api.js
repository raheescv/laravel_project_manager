import axios from 'axios'

const http = axios.create({
    headers: {
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        Accept: 'application/json',
    },
})

/** What the server told the page: today, branch, can.edit, urls. */
export const pageConfig = JSON.parse(document.getElementById('duty-roster-app')?.dataset.config || '{}')

/** The first readable message of a failed request. */
export const errorMessage = (error, fallback = 'Something went wrong. Please try again.') => {
    const data = error?.response?.data
    const firstFieldError = data?.errors ? Object.values(data.errors)[0]?.[0] : null

    return firstFieldError || data?.message || fallback
}

export const rosterApi = {
    week: (week) => http.get(pageConfig.urls.data, { params: { week } }).then((r) => r.data.data),
    save: (payload) => http.put(pageConfig.urls.save, payload).then((r) => r.data),
}
