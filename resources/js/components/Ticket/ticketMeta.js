import { computed, ref } from 'vue'

/**
 * The tenant's board columns, shared by the board, the detail and the import.
 * Every board load replaces it, so a column added in Manage board (here or on
 * another screen, via the live channel) shows up everywhere at once.
 */
export const statuses = ref([
    { key: 'open', label: 'Open', icon: 'fa-inbox', color: '#6b93c9' },
    { key: 'in_progress', label: 'In Progress', icon: 'fa-spinner', color: '#c9a35b' },
    { key: 'resolved', label: 'Resolved', icon: 'fa-check-circle', color: '#6aa88a' },
    { key: 'closed', label: 'Closed', icon: 'fa-archive', color: '#929aa6' },
])

export function setStatuses(list) {
    if (Array.isArray(list) && list.length) statuses.value = list
}

/** Mirrors Ticket::STATUS_CLOSED. */
export const CLOSED = 'closed'

/** The columns drawn on the board — mirrors TicketStatus::onBoard(): closed tickets live in the report. */
export const boardStatuses = computed(() => {
    const onBoard = statuses.value.filter((s) => s.key !== CLOSED)
    return onBoard.length ? onBoard : statuses.value
})

/** The Closed column when it is kept off the board, else null. */
export const reportStatus = computed(() => (boardStatuses.value.length < statuses.value.length ? statusOf(CLOSED) : null))

export const statusOf = (key) => statuses.value.find((s) => s.key === key) ?? { key, label: key || '—', icon: 'fa-circle-o', color: '#a3abb7' }

/** Colours and icons a column can take — the same muted family as everything else on the board. */
export const STATUS_COLORS = ['#6b93c9', '#c9a35b', '#6aa88a', '#929aa6', '#9787c4', '#c98ba3', '#c98b74', '#64a3a6', '#93a86a', '#c4736b']
export const STATUS_ICONS = [
    'fa-inbox', 'fa-spinner', 'fa-check-circle', 'fa-archive', 'fa-circle-o', 'fa-clock-o', 'fa-pause', 'fa-eye',
    'fa-search', 'fa-code', 'fa-bug', 'fa-flask', 'fa-wrench', 'fa-comments-o', 'fa-user', 'fa-paper-plane',
    'fa-truck', 'fa-flag', 'fa-star', 'fa-bolt', 'fa-rocket', 'fa-lock', 'fa-ban', 'fa-times-circle',
]

/** Mirrors Ticket::priorities(); a ticket may have none. */
export const PRIORITIES = [
    { key: 'low', label: 'Low', icon: 'fa-angle-double-down', color: '#929aa6' },
    { key: 'medium', label: 'Medium', icon: 'fa-minus', color: '#6b93c9' },
    { key: 'high', label: 'High', icon: 'fa-angle-double-up', color: '#c9a35b' },
    { key: 'urgent', label: 'Urgent', icon: 'fa-exclamation', color: '#c4736b' },
]

export const priorityOf = (key) => PRIORITIES.find((p) => p.key === key) ?? null

/** Filter value for tickets without a group — mirrors Ticket::NO_GROUP. */
export const NO_GROUP = '__none'

/** Muted, low-saturation tones — easy on the eyes for stripes, tags and dots on long sessions. */
const PALETTE = ['#6f95c8', '#6aa88f', '#c8a25f', '#9787c4', '#c98ba3', '#c98b74', '#64a3a6', '#8590c9', '#93a86a', '#c99a72']

/** Groups are free text, so the colour is derived from the name: the same group is always the same colour. */
export function groupColor(name) {
    if (!name) return '#a3abb7'
    let hash = 0
    for (const char of name.toLowerCase()) hash = (hash * 31 + char.charCodeAt(0)) >>> 0
    return PALETTE[hash % PALETTE.length]
}

export function initials(name) {
    return (name || '?').split(/\s+/).filter(Boolean).slice(0, 2).map((p) => p[0].toUpperCase()).join('')
}

export function relativeTime(iso) {
    if (!iso) return ''
    const seconds = Math.round((Date.now() - new Date(iso).getTime()) / 1000)
    if (seconds < 60) return 'just now'
    const units = [['y', 31536000], ['mo', 2592000], ['d', 86400], ['h', 3600], ['m', 60]]
    for (const [unit, size] of units) {
        if (seconds >= size) return `${Math.floor(seconds / size)}${unit} ago`
    }
    return 'just now'
}

export function formatDate(iso, withTime = false) {
    if (!iso) return ''
    return new Date(iso).toLocaleString('en-GB', {
        day: '2-digit', month: 'short', year: 'numeric',
        ...(withTime ? { hour: '2-digit', minute: '2-digit' } : {}),
    })
}

export function formatSize(bytes) {
    if (!bytes) return ''
    if (bytes < 1024) return `${bytes} B`
    if (bytes < 1048576) return `${(bytes / 1024).toFixed(0)} KB`
    return `${(bytes / 1048576).toFixed(1)} MB`
}

const URL_CANDIDATE = /\b(?:https?:\/\/|www\.)[^\s<>"']+/gi

/**
 * Split free text into plain and link segments. A candidate only becomes a link
 * if it parses as an http(s) URL; trailing punctuation stays as text.
 * Rendered as text nodes and <a> elements, never as HTML.
 *
 * @returns {Array<{ text: string, href?: string, external?: boolean }>}
 */
export function linkify(text) {
    const value = text ?? ''
    const parts = []
    let last = 0
    for (const match of value.matchAll(URL_CANDIDATE)) {
        const raw = match[0].replace(/[.,;:!?)\]}]+$/, '')
        const href = safeHref(raw)
        if (!href) continue
        if (match.index > last) parts.push({ text: value.slice(last, match.index) })
        parts.push({ text: raw, href, external: new URL(href).origin !== location.origin })
        last = match.index + raw.length
    }
    if (last < value.length) parts.push({ text: value.slice(last) })
    return parts
}

function safeHref(raw) {
    try {
        const url = new URL(raw.startsWith('www.') ? `https://${raw}` : raw)
        return ['http:', 'https:'].includes(url.protocol) && url.hostname ? url.href : null
    } catch {
        return null
    }
}
