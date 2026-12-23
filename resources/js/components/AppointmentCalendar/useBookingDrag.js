import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

const MOUSE_SLACK = 5
const TOUCH_SLACK = 8
const TOUCH_HOLD = 350
const EDGE = 70
/** A dragged start time snaps to these minutes, and keeps its own until pulled this far from it. */
const SNAP = 15
const HOLD_TIME = 10

/**
 * Dragging a booking on a time grid: sideways to another column (an employee
 * on the day grid, a day on the week grid), up or down to another start time,
 * or by its bottom edge to end it earlier or later. A mouse drags at once; a
 * finger holds the card first, so swiping still scrolls.
 *
 * Each block carries `column` (the key of the column it is in), `from`, `to`
 * and `movable`; for a bottom edge also `shortestTo`.
 *
 * @param scroller   ref of the scrolling element; its columns carry data-column
 * @param hours      () => { start, end }, the hours the grid shows
 * @param keyOf      (data-column value) => the column's key, as the blocks carry it
 * @param whyNotTo   (block, column, from, { overtime }) => why the booking cannot go there, or '';
 *                   a bottom edge asks with overtime, so running past someone's hours is no reason
 * @param extraOf    (block) => why a new end runs into time off (extra hours), or ''
 * @param onDrop     (block, column, from) => void, only for a real and allowed move
 * @param onResize   (block, to, extra) => void, only for a real and allowed new end
 */
export function useBookingDrag({ scroller, hours, keyOf = Number, whyNotTo, extraOf = () => '', onDrop, onResize = () => {} }) {
    /**
     * While a card is dragged: { mode, block, x, y, over, from, to, changed, reason, extra }.
     * mode is 'move' or 'resize'; x and y in px; from and to in minutes; extra
     * is set when a new end runs on into extra hours.
     */
    const drag = ref(null)
    let press = null
    let holdTimer = null
    let frame = null
    let justDragged = false

    const columnAt = (x, y) => {
        const box = scroller.value.getBoundingClientRect()
        if (x < box.left || x > box.right || y < box.top || y > box.bottom) return null
        const column = [...scroller.value.querySelectorAll('[data-column]')].find((el) => {
            const rect = el.getBoundingClientRect()
            return x >= rect.left && x < rect.right
        })
        return column ? keyOf(column.dataset.column) : null
    }

    function follow() {
        const { block } = press
        if (press.mode === 'resize') {
            const to = endAt(block, press.y - press.startY + scroller.value.scrollTop - press.startTop)
            const changed = to !== block.to
            const reason = changed ? whyNotTo({ ...block, to }, block.column, block.from, { overtime: true }) : ''
            const extra = changed && !reason && to > block.to ? extraOf({ ...block, to }) : ''
            drag.value = { mode: 'resize', block, x: 0, y: 0, over: block.column, from: block.from, to, changed, reason, extra }
            return
        }
        const over = columnAt(press.x, press.y)
        const from = startAt(block, press.y - press.startY + scroller.value.scrollTop - press.startTop)
        const changed = over !== null && (over !== block.column || from !== block.from)
        drag.value = {
            mode: 'move',
            block,
            x: press.x - press.startX + scroller.value.scrollLeft - press.startLeft,
            y: ((from - block.from) / 60) * press.hourPx,
            over,
            from,
            to: from + block.to - block.from,
            changed,
            reason: changed ? whyNotTo(block, over, from) : '',
        }
    }

    /** The start time a vertical pull of the card asks for, inside the shown hours. */
    function startAt(block, pulled) {
        const minutes = (pulled / press.hourPx) * 60
        if (Math.abs(minutes) < HOLD_TIME) return block.from
        const { start, end } = hours()
        const latest = Math.floor((end * 60 - (block.to - block.from)) / SNAP) * SNAP
        return Math.max(start * 60, Math.min(latest, Math.round((block.from + minutes) / SNAP) * SNAP))
    }

    /** The end time a pull of the bottom edge asks for: never before block.shortestTo, nor after the shown hours. */
    function endAt(block, pulled) {
        const minutes = (pulled / press.hourPx) * 60
        if (Math.abs(minutes) < HOLD_TIME) return block.to
        const snapped = Math.round((block.to + minutes) / SNAP) * SNAP
        return Math.max(block.shortestTo, Math.min(hours().end * 60, snapped))
    }

    /** Keeps scrolling while the card is held near an edge. */
    function edgeScroll() {
        if (!drag.value) return
        const box = scroller.value.getBoundingClientRect()
        const { scrollLeft, scrollTop } = scroller.value
        // A bottom edge only goes up and down.
        const sideways = press.mode === 'move'
        if (sideways && press.x > box.right - EDGE) scroller.value.scrollLeft += 12
        else if (sideways && press.x < box.left + EDGE) scroller.value.scrollLeft -= 12
        // Only once the card is really pulled that way: a sideways drag low on the page keeps its time.
        const pulled = press.y - press.startY
        if (pulled > EDGE / 2 && press.y > box.bottom - EDGE / 2) scroller.value.scrollTop += 8
        else if (pulled < -EDGE / 2 && press.y < box.top + press.headPx + EDGE / 2) scroller.value.scrollTop -= 8
        if (scroller.value.scrollLeft !== scrollLeft || scroller.value.scrollTop !== scrollTop) follow()
        frame = requestAnimationFrame(edgeScroll)
    }

    function begin() {
        follow()
        frame = requestAnimationFrame(edgeScroll)
    }

    function onMove(event) {
        if (event.pointerId !== press?.pointerId) return
        press.x = event.clientX
        press.y = event.clientY
        if (drag.value) {
            follow()
            return
        }
        const moved = Math.hypot(press.x - press.startX, press.y - press.startY)
        if (press.touch) {
            if (moved > TOUCH_SLACK) stop()
        } else if (moved > MOUSE_SLACK) {
            begin()
        }
    }

    function onUp(event) {
        if (event.pointerId !== press?.pointerId) return
        const dropped = drag.value
        stop()
        if (!dropped?.changed || dropped.reason) return
        if (dropped.mode === 'resize') onResize(dropped.block, dropped.to, dropped.extra)
        else onDrop(dropped.block, dropped.over, dropped.from)
    }

    function stop() {
        if (drag.value) {
            // The release also clicks the card: that must not open it.
            justDragged = true
            setTimeout(() => (justDragged = false))
        }
        clearTimeout(holdTimer)
        cancelAnimationFrame(frame)
        press = null
        drag.value = null
        window.removeEventListener('pointermove', onMove)
        window.removeEventListener('pointerup', onUp)
        window.removeEventListener('pointercancel', stop)
        window.removeEventListener('keydown', onKey)
    }

    const onKey = (event) => event.key === 'Escape' && stop()

    /** mode 'move' drags the whole card; 'resize' drags its bottom edge. */
    function start(event, block, mode = 'move') {
        if (!block.movable || event.button !== 0 || press) return
        press = {
            mode,
            block,
            pointerId: event.pointerId,
            touch: event.pointerType !== 'mouse',
            startX: event.clientX,
            startY: event.clientY,
            x: event.clientX,
            y: event.clientY,
            startLeft: scroller.value.scrollLeft,
            startTop: scroller.value.scrollTop,
            hourPx: scroller.value.querySelector('[data-column]').offsetHeight / (hours().end - hours().start),
            headPx: scroller.value.querySelector('.sax-hrow')?.offsetHeight ?? 0,
        }
        if (press.touch) holdTimer = setTimeout(begin, TOUCH_HOLD)
        window.addEventListener('pointermove', onMove)
        window.addEventListener('pointerup', onUp)
        window.addEventListener('pointercancel', stop)
        window.addEventListener('keydown', onKey)
    }

    // A held card keeps the finger: no page scroll and no long-press menu.
    const holdStill = (event) => drag.value && event.preventDefault()
    onMounted(() => {
        scroller.value?.addEventListener('touchmove', holdStill, { passive: false })
        scroller.value?.addEventListener('contextmenu', holdStill)
    })
    onBeforeUnmount(stop)

    return {
        drag: computed(() => drag.value),
        start,
        wasDragged: () => justDragged,
    }
}
