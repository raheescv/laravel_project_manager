<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { deleteWeeklyPreOrder, fetchPreOrderMenu, fetchPreOrders, fetchStudent, pauseWeeklyPreOrder, resumeWeeklyPreOrder, saveWeeklyPreOrder } from '@/api/parent'
import AppBar from '@/components/AppBar.vue'
import BottomSheet from '@/components/BottomSheet.vue'
import ChildSwitcher from '@/components/ChildSwitcher.vue'
import LoadError from '@/components/LoadError.vue'
import MealOption from '@/components/MealOption.vue'
import QuantityStepper from '@/components/QuantityStepper.vue'
import StudentAvatar from '@/components/StudentAvatar.vue'
import { refreshChild } from '@/children'
import { toast } from '@/toast'
import { firstName, money, shortDate, sortWeekdays, weekdayName } from '@/utils/format'
import { BOOKING_WINDOW_DAYS, dishesOn, flattenMenu, isoWeekday, mealThumbStyle, servedOn } from '@/utils/meals'
import { goBackOr } from '@/utils/nav'

/**
 * The weekly order as a week board: each school day is a card with its own meals.
 * The parent can pay the coming week now (card or bank card, as for one day) or
 * save it, and each day is then paid from the card when its orders close.
 */
const route = useRoute()
const router = useRouter()
const id = Number(route.params.id)
const listRoute = { name: 'pre-orders', params: { id } }

const student = ref(null)
const schedule = ref(null)
const meals = ref([])
const status = ref('loading')
const loadError = ref('')

/** weekday → { productId: quantity } */
const plan = ref({})
const note = ref('')
const payBy = ref('card')
const busy = ref('')
const error = ref('')
const pickerDay = ref(null)
const pickerSearch = ref('')
const moreDay = ref(null)
const weekOpen = ref(false)

const first = computed(() => firstName(student.value?.name))
const weekly = computed(() => schedule.value?.weekly || null)
const paused = computed(() => weekly.value?.status === 'paused')
const maxQuantity = computed(() => schedule.value?.max_quantity || 10)
const schoolDays = computed(() => sortWeekdays(schedule.value?.school_days || []))
const mealById = computed(() => new Map(meals.value.map((m) => [m.id, m])))

const linesOn = (weekday) =>
  Object.entries(plan.value[weekday] || {})
    .filter(([, quantity]) => quantity > 0)
    .map(([productId, quantity]) => ({ meal: mealById.value.get(Number(productId)), quantity }))
    .filter((line) => line.meal)
const dayTotal = (weekday) => linesOn(weekday).reduce((sum, line) => sum + Number(line.meal.mrp) * line.quantity, 0)
const dayCount = (weekday) => linesOn(weekday).reduce((sum, line) => sum + line.quantity, 0)
const daysWithMeals = computed(() => schoolDays.value.filter((d) => linesOn(d).length))
const planTotal = computed(() => schoolDays.value.reduce((sum, d) => sum + dayTotal(d), 0))

/** The day's dishes on the canteen menu for the meals picked that day. */
const dishesLine = (weekday) => [...new Set(linesOn(weekday).flatMap((line) => dishesOn(line.meal, weekday).map((dish) => dish.name)))].join(' · ')

/** The next date each weekday is served, and whether that date has its own order or skip. */
const nextDate = (weekday) => (schedule.value?.days || []).find((d) => !d.locked && isoWeekday(d.date) === weekday) || null

/* ---- What was saved, to tell what changed ---- */
const savedPlan = computed(() => {
  const saved = {}
  ;(weekly.value?.plan || []).forEach((day) => (saved[day.weekday] = Object.fromEntries(day.items.filter((item) => item.available).map((item) => [item.product_id, item.quantity]))))
  return saved
})
const dayKey = (lines) => JSON.stringify(Object.entries(lines || {}).filter(([, q]) => q > 0).map(([p, q]) => [Number(p), q]).sort((a, b) => a[0] - b[0]))
const changedDays = computed(() => schoolDays.value.filter((d) => dayKey(plan.value[d]) !== dayKey(savedPlan.value[d])))
const unsaved = computed(() => !weekly.value || changedDays.value.length > 0 || note.value.trim() !== (weekly.value?.note || ''))

/* ---- The coming week: what it costs and what is already paid ---- */
const week = computed(() => {
  const days = schedule.value?.days || []
  const fromDay = days.find((d) => !d.locked)
  if (!fromDay) return null
  const from = weekly.value?.week?.from || fromDay.date
  const last = new Date(`${from}T00:00:00`)
  last.setDate(last.getDate() + 6)
  const to = weekly.value?.week?.to || `${last.getFullYear()}-${String(last.getMonth() + 1).padStart(2, '0')}-${String(last.getDate()).padStart(2, '0')}`
  const paidDates = new Map((weekly.value?.week?.days || []).map((d) => [d.date, d]))
  const entries = days
    .filter((d) => d.date >= from && d.date <= to && !d.locked && d.source !== 'day' && d.source !== 'skipped')
    .map((d) => {
      const weekday = isoWeekday(d.date)
      const saved = paidDates.get(d.date)
      const keepsSale = Boolean(saved?.paid) && !changedDays.value.includes(weekday)
      return { date: d.date, weekday, lines: linesOn(weekday), amount: dayTotal(weekday), paid: keepsSale, refund: saved?.paid && !keepsSale ? saved.amount : 0 }
    })
    .filter((d) => d.lines.length || d.refund)
  return { from, to, days: entries }
})
const weekDays = computed(() => (week.value?.days || []).filter((d) => d.lines.length))
const weekTotal = computed(() => weekDays.value.reduce((sum, d) => sum + d.amount, 0))
const due = computed(() => (paused.value ? 0 : weekDays.value.filter((d) => !d.paid).reduce((sum, d) => sum + d.amount, 0)))
const anyPaid = computed(() => (weekly.value?.week?.days || []).some((d) => d.paid))
const allPaid = computed(() => weekDays.value.length > 0 && weekDays.value.every((d) => d.paid))
const paidDayOf = (weekday) => (weekly.value?.week?.days || []).find((d) => d.paid && isoWeekday(d.date) === weekday && !changedDays.value.includes(weekday))

/** Paid days whose meals change go back on the card first, so their money counts. */
const cardMoney = computed(() => Number(student.value?.balance ?? 0) + (week.value?.days || []).reduce((sum, d) => sum + d.refund, 0))
const cardCovers = computed(() => cardMoney.value + 0.001 >= due.value)
const bankCardOffered = computed(() => Boolean(student.value?.topup?.enabled))
const payingByBank = computed(() => bankCardOffered.value && (payBy.value === 'bank' || !cardCovers.value))
const cannotPay = computed(() => due.value > 0 && !cardCovers.value && !bankCardOffered.value)
const canPay = computed(() => due.value > 0 && !paused.value)

const thumbs = computed(() => [...new Map(daysWithMeals.value.flatMap((d) => linesOn(d).map((line) => [line.meal.id, line.meal]))).values()].slice(0, 3))
const pickerMeals = computed(() => {
  if (pickerDay.value === null) return []
  const search = pickerSearch.value.trim().toLowerCase()
  return meals.value.filter((m) => servedOn(m, pickerDay.value) && (!search || m.name.toLowerCase().includes(search)))
})

async function load() {
  status.value = 'loading'
  try {
    const [s, sch, menu] = await Promise.all([fetchStudent(id), fetchPreOrders(id, BOOKING_WINDOW_DAYS), fetchPreOrderMenu()])
    ;[student.value, schedule.value, meals.value] = [s, sch, flattenMenu(menu)]
    refreshChild(s)
    resetPlan()
    status.value = 'ready'
  } catch (e) {
    loadError.value = e.status === 404 ? "This child isn't linked to your login." : e.message
    status.value = 'error'
  }
}

/** Start from what is saved and still on the menu. */
function resetPlan() {
  const next = {}
  Object.entries(savedPlan.value).forEach(([weekday, lines]) => {
    next[weekday] = Object.fromEntries(Object.entries(lines).filter(([productId]) => mealById.value.has(Number(productId))))
  })
  plan.value = next
  note.value = weekly.value?.note || ''
}

function setQuantity(weekday, meal, quantity) {
  const day = { ...(plan.value[weekday] || {}) }
  if (quantity > 0) day[meal.id] = Math.min(quantity, maxQuantity.value)
  else delete day[meal.id]
  plan.value = { ...plan.value, [weekday]: day }
  error.value = ''
}

const addMeal = (meal) => setQuantity(pickerDay.value, meal, (plan.value[pickerDay.value]?.[meal.id] || 0) + 1)

function openPicker(weekday) {
  moreDay.value = null
  pickerSearch.value = ''
  pickerDay.value = weekday
}

function clearDay(weekday) {
  plan.value = { ...plan.value, [weekday]: {} }
  moreDay.value = null
}

/** Copy one day's meals to every other school day; meals not served there are left out. */
function copyToAll(fromDay) {
  const skipped = new Set()
  const next = { ...plan.value }
  schoolDays.value.filter((d) => d !== fromDay).forEach((d) => {
    next[d] = {}
    linesOn(fromDay).forEach((line) => (servedOn(line.meal, d) ? (next[d][line.meal.id] = line.quantity) : skipped.add(line.meal.name)))
  })
  plan.value = next
  moreDay.value = null
  toast(`${weekdayName(fromDay, true)}'s meals on every day${skipped.size ? ` · ${[...skipped].join(', ')} isn't served every day` : ''}`)
}

function clearWeek() {
  plan.value = {}
  moreDay.value = null
}

function payload(pay) {
  if (!daysWithMeals.value.length) {
    error.value = 'Add a meal to at least one day.'
    return null
  }
  return {
    plan: schoolDays.value.map((weekday) => ({ weekday, items: linesOn(weekday).map((line) => ({ product_id: line.meal.id, quantity: line.quantity })) })),
    note: note.value.trim() || null,
    pay,
  }
}

async function send(kind, pay, message, after) {
  const body = payload(pay)
  if (!body) return
  busy.value = kind
  error.value = ''
  try {
    schedule.value = await saveWeeklyPreOrder(id, body)
    toast(message)
    after()
  } catch (e) {
    error.value = e.message
    window.scrollTo({ top: 0, behavior: 'smooth' })
  } finally {
    busy.value = ''
  }
}

const reloadStudent = () =>
  fetchStudent(id)
    .then((s) => {
      student.value = s
      refreshChild(s)
    })
    .catch(() => {})

/** Save only: each day is paid from the card when its orders close. */
function saveOnly() {
  send('save-only', 'later', `${first.value}'s weekly order is saved`, () => {
    resetPlan()
    reloadStudent()
  })
}

/** Pay the coming week: from the card now, or save then open the bank card page for it. */
function pay() {
  if (!canPay.value) return saveOnly()
  if (payingByBank.value) {
    const query = { for: 'pre-order-week', amount: due.value.toFixed(2), from: week.value.from, to: week.value.to }
    return send('save', 'bank', 'Weekly order saved. Now pay by bank card', () => router.replace({ name: 'topup', params: { id }, query }))
  }
  send('save', 'card', `This week is paid · ${money(due.value)} from ${first.value}'s card`, () => {
    resetPlan()
    reloadStudent()
  })
}

async function setStatus(kind, request, message) {
  busy.value = kind
  error.value = ''
  try {
    await request()
    toast(message)
    if (kind === 'remove') return goBackOr(router, listRoute)
    const [s, sch] = await Promise.all([fetchStudent(id), fetchPreOrders(id, BOOKING_WINDOW_DAYS)])
    ;[student.value, schedule.value] = [s, sch]
    refreshChild(s)
  } catch (e) {
    error.value = e.message
  } finally {
    busy.value = ''
  }
}

const refundNote = () => (anyPaid.value ? '. The paid days went back on the card' : '')
const pause = () => setStatus('pause', () => pauseWeeklyPreOrder(id), `Weekly order paused${refundNote()}`)
const resume = () => setStatus('resume', () => resumeWeeklyPreOrder(id), 'Weekly order is on again')
function removeWeekly() {
  const refund = anyPaid.value ? ' The days already paid for this week go back on the card.' : ''
  if (!window.confirm(`Remove ${first.value}'s weekly order? Days you ordered one by one stay ordered.${refund}`)) return
  setStatus('remove', () => deleteWeeklyPreOrder(id), `Weekly order removed${refundNote()}`)
}

const primaryLabel = computed(() => {
  if (busy.value === 'save') return 'Saving…'
  if (!canPay.value) return weekly.value ? (unsaved.value ? 'Save changes' : allPaid.value ? 'This week is paid' : 'Saved') : 'Save weekly order'
  if (payingByBank.value) return 'Save and pay by bank card'
  return anyPaid.value ? `Save and pay ${money(due.value)}` : `Pay ${money(due.value)}`
})

onMounted(load)
</script>

<template>
  <AppBar :back="listRoute" back-label="Meals" :title="status === 'ready' ? 'Every week' : ''" />

  <LoadError v-if="status === 'error'" title="We couldn't open this" :message="loadError" @retry="load">
    <RouterLink class="pp-link" :to="listRoute">Back to meals</RouterLink>
  </LoadError>

  <main v-else-if="status === 'loading'" aria-busy="true">
    <div class="pp-largetitle"><span class="pp-skel pp-skel--title"></span></div>
    <div class="pp-wk-board">
      <span v-for="n in 3" :key="n" class="pp-skel" style="display: block; height: 180px; border-radius: 16px"></span>
    </div>
  </main>

  <template v-else>
    <main class="pp-order pp-wk">
      <ChildSwitcher label="Ordering for" :current="id" :unsaved="unsaved && daysWithMeals.length > 0" />
      <div class="pp-largetitle">
        <div class="pp-largetitle__text">
          <h1>Weekly order</h1>
          <p>Choose {{ first }}'s meals for each school day. They're ordered every week until you pause it, and you can change any day whenever you need.</p>
        </div>
      </div>

      <div class="pp-wk-status">
        <span v-if="weekly" class="pp-wk-pill" :class="paused ? 'pp-wk-pill--warn' : 'pp-wk-pill--pos'"><i class="fa" :class="paused ? 'fa-pause' : 'fa-circle'"></i>{{ paused ? 'Paused' : 'Active' }}</span>
        <span class="pp-wk-pill"><i class="fa fa-calendar-check-o"></i>{{ daysWithMeals.length }} of {{ schoolDays.length }} days</span>
        <span v-if="allPaid && !unsaved" class="pp-wk-pill pp-wk-pill--pos"><i class="fa fa-check"></i>Paid to {{ shortDate(weekDays[weekDays.length - 1].date) }}</span>
        <span v-if="week" class="pp-wk-pill pp-wk-pill--amber"><i class="fa fa-clock-o"></i>Changes start {{ shortDate(week.from) }}</span>
      </div>

      <div v-if="error" class="pp-alert" role="alert">
        <i class="fa fa-exclamation-circle"></i><span class="pp-alert__main">{{ error }}</span>
      </div>

      <div v-if="paused" class="pp-alert pp-alert--warn">
        <i class="fa fa-pause"></i>
        <span class="pp-alert__main"><span class="pp-alert__title">Weekly order paused</span>Nothing is ordered until you switch it back on.</span>
        <button class="pp-alert__btn" type="button" :disabled="Boolean(busy)" @click="resume">Resume</button>
      </div>

      <div v-else-if="anyPaid && !unsaved" class="pp-alert pp-alert--info">
        <i class="fa fa-check-circle"></i>
        <span class="pp-alert__main">
          <span class="pp-alert__title">{{ allPaid ? 'This week is paid' : 'Part of this week is paid' }}</span>Changing a paid day before its orders close puts it back on {{ first }}'s card and takes the new total. Days you don't pay now are paid from the card when their orders close.
        </span>
      </div>

      <div v-if="!meals.length" class="pp-alert pp-alert--warn">
        <i class="fa fa-exclamation-triangle"></i><span class="pp-alert__main">There are no meals to order right now.</span>
      </div>

      <template v-else>
        <div class="pp-wk-quick">
          <button v-if="daysWithMeals.length" class="pp-chip" type="button" @click="copyToAll(daysWithMeals[0])">
            <i class="fa fa-repeat"></i> {{ weekdayName(daysWithMeals[0], true) }}'s meals every day
          </button>
          <button v-if="daysWithMeals.length" class="pp-chip" type="button" @click="clearWeek"><i class="fa fa-eraser"></i> Clear week</button>
        </div>

        <h2 class="pp-group__head pp-wk-head">This week's plan<span>Tap a day to change it</span></h2>
        <div class="pp-wk-board" data-tour="weekdays">
          <article v-for="weekday in schoolDays" :key="weekday" class="pp-wk-day" :class="{ 'is-off': !linesOn(weekday).length }">
            <header class="pp-wk-day__head">
              <span class="pp-wk-day__badge">
                <small>{{ weekdayName(weekday) }}</small><b>{{ nextDate(weekday) ? Number(nextDate(weekday).date.slice(8)) : '–' }}</b>
              </span>
              <span class="pp-wk-day__title">
                <b>{{ weekdayName(weekday, true) }}</b>
                <span v-if="linesOn(weekday).length" class="pp-wk-day__sum"><span>{{ dayCount(weekday) }} {{ dayCount(weekday) === 1 ? 'item' : 'items' }}</span><span>{{ money(dayTotal(weekday)) }}</span></span>
                <span v-else>No meal</span>
                <span v-if="paidDayOf(weekday)" class="pp-wk-day__paid"><i class="fa fa-check"></i> Paid</span>
              </span>
              <span v-if="paidDayOf(weekday)" class="pp-tag pp-tag--pos pp-wk-day__tag">Paid</span>
              <button class="pp-wk-day__more" type="button" :aria-expanded="moreDay === weekday" :aria-label="`More for ${weekdayName(weekday, true)}`" @click="moreDay = moreDay === weekday ? null : weekday">
                <i class="fa fa-ellipsis-h"></i>
              </button>
            </header>

            <div v-if="moreDay === weekday" class="pp-wk-day__menu">
              <button v-if="linesOn(weekday).length" class="pp-chip" type="button" @click="copyToAll(weekday)"><i class="fa fa-files-o"></i> Copy to every day</button>
              <button v-if="linesOn(weekday).length" class="pp-chip" type="button" @click="clearDay(weekday)"><i class="fa fa-ban"></i> No meal</button>
              <RouterLink v-if="nextDate(weekday)" class="pp-chip" :to="{ name: 'pre-order-day', params: { id, date: nextDate(weekday).date } }">
                <i class="fa fa-calendar-o"></i> {{ shortDate(nextDate(weekday).date) }} only
              </RouterLink>
            </div>

            <p v-if="nextDate(weekday)?.source === 'day' || nextDate(weekday)?.source === 'skipped'" class="pp-wk-day__own">
              <i class="fa fa-info-circle"></i>{{ shortDate(nextDate(weekday).date) }} has {{ nextDate(weekday).source === 'skipped' ? 'no meal' : 'its own order' }}
            </p>
            <p v-if="dishesLine(weekday)" class="pp-wk-day__dishes"><i class="fa fa-book"></i>{{ dishesLine(weekday) }}</p>

            <div v-for="line in linesOn(weekday)" :key="line.meal.id" class="pp-wk-line">
              <span class="pp-thumb" :style="mealThumbStyle(line.meal)"><i v-if="!mealThumbStyle(line.meal)" class="fa fa-cutlery"></i></span>
              <span class="pp-wk-line__main">
                <span class="pp-wk-line__name">{{ line.meal.name }}</span>
                <span class="pp-wk-line__sub">{{ money(line.meal.mrp) }}</span>
              </span>
              <QuantityStepper :value="line.quantity" :max="maxQuantity" :label="line.meal.name" @change="setQuantity(weekday, line.meal, $event)" />
            </div>

            <button class="pp-wk-day__add" type="button" @click="openPicker(weekday)">
              <i class="fa fa-plus"></i> {{ linesOn(weekday).length ? 'Add meal' : 'Choose a meal' }}
            </button>
          </article>
        </div>

        <section class="pp-group pp-wk-note">
          <div class="pp-group__body">
            <div class="pp-field">
              <label class="pp-field__body">
                <span class="pp-field__label">Note for the canteen (optional)</span>
                <textarea v-model="note" class="pp-textarea" rows="2" maxlength="200" placeholder="For example, no sauce"></textarea>
              </label>
            </div>
          </div>
        </section>

        <div v-if="cannotPay" class="pp-alert pp-alert--warn">
          <i class="fa fa-exclamation-triangle"></i>
          <span class="pp-alert__main">
            <span class="pp-alert__title">Not enough on the card for this week</span>{{ first }}'s card has {{ money(student.balance) }}, and this week is {{ money(due) }}. Online payment isn't available right now, so top up at the school office, or save and each day is paid from the card when its orders close.
          </span>
        </div>
      </template>

      <div v-if="weekly" class="pp-inline-actions">
        <button v-if="!paused" class="pp-link" type="button" :disabled="Boolean(busy)" @click="pause"><i class="fa fa-pause"></i>&nbsp;Pause weekly order</button>
        <button class="pp-link pp-text-neg" type="button" :disabled="Boolean(busy)" @click="removeWeekly">Remove weekly order</button>
      </div>
    </main>

    <footer v-if="meals.length" class="pp-actionbar pp-wk-bar" data-tour="order-bar">
      <button class="pp-order-sum" type="button" :disabled="!weekDays.length" :aria-label="`See this week: ${money(weekTotal)}`" @click="weekOpen = true">
        <span class="pp-order-sum__thumbs" aria-hidden="true">
          <span v-for="meal in thumbs" :key="meal.id" class="pp-thumb" :style="mealThumbStyle(meal)"><i v-if="!mealThumbStyle(meal)" class="fa fa-cutlery"></i></span>
        </span>
        <span class="pp-order-sum__label">
          <span>{{ money(planTotal) }} <small class="pp-wk-bar__per">/wk</small></span>
          <small v-if="week && weekDays.length">This week {{ shortDate(week.from) }} – {{ shortDate(week.to) }} · {{ weekDays.length }} {{ weekDays.length === 1 ? 'day' : 'days' }} <i class="fa fa-angle-up" aria-hidden="true"></i></small>
          <small v-else>{{ daysWithMeals.length ? 'Paid from the card each day' : 'Add meals to the days' }}</small>
        </span>
      </button>
      <div v-if="canPay" class="pp-order-total">
        <span>To pay now</span>
        <b>{{ money(due) }}</b>
      </div>

      <div v-if="canPay" class="pp-paywith" role="radiogroup" aria-label="Pay with">
        <button
          class="pp-paywith__opt"
          type="button"
          role="radio"
          :aria-checked="!payingByBank && cardCovers"
          :disabled="!cardCovers"
          :title="cardCovers ? `Pay from ${first}'s card` : 'Not enough on the card for this week'"
          @click="payBy = 'card'"
        >
          <StudentAvatar :name="student.name" :image="student.image_url" />
          <span class="pp-paywith__text">
            <b>{{ first }}'s card</b>
            <small>{{ cardCovers ? money(student.balance) : `Short · ${money(student.balance)}` }}</small>
          </span>
          <i class="fa fa-check-circle pp-paywith__check" aria-hidden="true"></i>
        </button>
        <button v-if="bankCardOffered" class="pp-paywith__opt" type="button" role="radio" :aria-checked="payingByBank" title="Pay on the bank's secure page" @click="payBy = 'bank'">
          <span class="pp-paywith__icon"><i class="fa fa-university" aria-hidden="true"></i></span>
          <span class="pp-paywith__text">
            <b>Bank card</b>
            <small>Secure bank page</small>
          </span>
          <i class="fa fa-check-circle pp-paywith__check" aria-hidden="true"></i>
        </button>
      </div>

      <div class="pp-order-actions">
        <button
          v-if="canPay"
          class="pp-btn pp-btn--tinted pp-order-actions__save"
          :class="{ 'is-busy': busy === 'save-only' }"
          type="button"
          :disabled="Boolean(busy) || !unsaved"
          title="Save without paying now: each day is paid from the card when its orders close"
          @click="saveOnly"
        >
          <span v-if="busy === 'save-only'" class="pp-spinner pp-spinner--sm" aria-hidden="true"></span>{{ busy === 'save-only' ? 'Saving…' : unsaved ? 'Save' : 'Saved' }}
        </button>
        <button
          class="pp-btn pp-btn--primary"
          :class="{ 'is-busy': busy === 'save' }"
          type="button"
          :disabled="Boolean(busy) || !daysWithMeals.length || (!canPay && !unsaved) || cannotPay"
          @click="pay"
        >
          <span v-if="busy === 'save'" class="pp-spinner pp-spinner--sm" aria-hidden="true"></span>{{ primaryLabel }}
        </button>
      </div>
      <p v-if="canPay" class="pp-wk-bar__hint">Pay the whole week now, or <b>Save</b> and each day is paid from {{ first }}'s card when its orders close.</p>
    </footer>

    <BottomSheet :open="pickerDay !== null" :label="pickerDay ? `${weekdayName(pickerDay, true)}'s meals` : 'Meals'" @close="pickerDay = null">
      <div class="pp-sheet__grabber"></div>
      <div class="pp-sheet__bar pp-cart-sheet__bar">
        <div class="pp-sheet__title">{{ pickerDay ? `${weekdayName(pickerDay, true)}'s meals` : '' }}</div>
        <button class="pp-navbtn" type="button" @click="pickerDay = null">Done</button>
      </div>
      <div v-if="pickerDay" class="pp-wk-picker">
        <label class="pp-meal-search">
          <i class="fa fa-search" aria-hidden="true"></i>
          <input v-model="pickerSearch" type="search" placeholder="Search meals" aria-label="Search meals" autocomplete="off" />
        </label>
        <div v-if="pickerMeals.length" class="pp-group__body pp-meals--list" role="group" aria-label="Meals">
          <MealOption
            v-for="meal in pickerMeals"
            :key="meal.id"
            :meal="meal"
            :quantity="plan[pickerDay]?.[meal.id] || 0"
            :max="maxQuantity"
            :note="dishesOn(meal, pickerDay).map((dish) => dish.name).join(' · ') ? `${money(meal.mrp)} · ${dishesOn(meal, pickerDay).map((dish) => dish.name).join(' · ')}` : ''"
            @add="addMeal"
          />
        </div>
        <p v-else class="pp-meal-none">{{ pickerSearch ? 'No meals match your search.' : `No meal is served on ${weekdayName(pickerDay, true)}s.` }}</p>
        <p class="pp-wk-picker__total">{{ weekdayName(pickerDay, true) }} · <b>{{ money(dayTotal(pickerDay)) }}</b></p>
      </div>
    </BottomSheet>

    <BottomSheet :open="weekOpen" label="This week" @close="weekOpen = false">
      <div class="pp-sheet__grabber"></div>
      <div class="pp-sheet__bar pp-cart-sheet__bar">
        <div class="pp-sheet__title">This week</div>
        <button class="pp-navbtn" type="button" @click="weekOpen = false">Done</button>
      </div>
      <div v-if="week" class="pp-wk-sheet">
        <p class="pp-wk-sheet__range">{{ shortDate(week.from) }} – {{ shortDate(week.to) }}</p>
        <div class="pp-group__body">
          <div v-for="d in weekDays" :key="d.date" class="pp-row">
            <span class="pp-row__main">
              <span class="pp-row__title">{{ shortDate(d.date) }}</span>
              <span class="pp-row__sub">{{ d.lines.map((line) => (line.quantity > 1 ? `${line.quantity} × ${line.meal.name}` : line.meal.name)).join(' · ') }}</span>
            </span>
            <span class="pp-row__end">
              <span v-if="d.paid" class="pp-tag pp-tag--pos">Paid</span>
              <span class="pp-amt">{{ money(d.amount) }}</span>
            </span>
          </div>
          <div class="pp-row pp-row--total">
            <span class="pp-row__main"><span class="pp-row__title">Week total</span></span>
            <span class="pp-row__end"><span class="pp-amt">{{ money(weekTotal) }}</span></span>
          </div>
        </div>
        <p class="pp-group__foot">
          <i class="fa fa-info-circle" aria-hidden="true"></i> Pay now and the whole week is taken at once. Choose Save instead and each day is paid from {{ first }}'s card when its orders close; a day the card can't cover isn't ordered.
        </p>
      </div>
    </BottomSheet>
  </template>
</template>
