<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import { fetchBills, fetchPreOrderReport, fetchPreOrders, fetchStatement } from '@/api/parent'
import { amount, currentMonth, dateTile, dayMonth, dayName, isMonth, isToday, money, monthLabel, shiftMonth } from '@/utils/format'

/**
 * A child's bills, card statement or pre-order report, month by month. With `tabs`
 * it switches between them in place (desktop child page; `preOrders` adds the
 * pre-order tab); without, it shows only `view` (their own pages). Tab and month live in the URL, so coming back
 * from a bill lands on the same list.
 */
const props = defineProps({
  studentId: { type: Number, required: true },
  view: { type: String, default: 'bills' },
  tabs: { type: Boolean, default: false },
  preOrders: { type: Boolean, default: false },
})

const TABS = ['bills', 'statement', 'pre-orders']

const route = useRoute()
const router = useRouter()

const tab = computed(() => {
  if (!props.tabs) return props.view
  const wanted = TABS.includes(route.query.tab) ? route.query.tab : 'bills'
  return wanted === 'pre-orders' && !props.preOrders ? 'bills' : wanted
})
const month = computed(() => (isMonth(route.query.month) && route.query.month <= currentMonth() ? route.query.month : currentMonth()))
const isCurrentMonth = computed(() => month.value >= currentMonth())

function setQuery(patch) {
  const query = { ...route.query, ...patch }
  if (query.tab === 'bills') delete query.tab
  if (query.month === currentMonth()) delete query.month
  router.replace({ query })
}

/* ---- Bills ---- */
const bills = ref([])
const billsPage = ref(null)
const billsLoading = ref(false)
const billsError = ref('')

async function loadBills(page = 1) {
  billsLoading.value = true
  billsError.value = ''
  const forMonth = month.value
  try {
    const result = await fetchBills(props.studentId, forMonth, page)
    if (forMonth !== month.value) return
    bills.value = page === 1 ? result.data : [...bills.value, ...result.data]
    billsPage.value = result.pagination
  } catch (e) {
    billsError.value = e.message
  } finally {
    billsLoading.value = false
  }
}

const billsTotal = computed(() => bills.value.reduce((sum, bill) => sum + Number(bill.grand_total || 0), 0))

/* ---- Statement ---- */
const statement = ref(null)
const statementLoading = ref(false)
const statementError = ref('')

async function loadStatement() {
  statementLoading.value = true
  statementError.value = ''
  const forMonth = month.value
  try {
    const result = await fetchStatement(props.studentId, forMonth)
    if (forMonth === month.value) statement.value = result
  } catch (e) {
    statementError.value = e.message
  } finally {
    statementLoading.value = false
  }
}

/** The running balance under a row's amount — no currency code, the amount above carries it. */
const runningBalance = (value) => `${value < 0 ? '−' : ''}${amount(value)}`

// The API words every row; the portal only picks its face.
const statementIcon = (row) =>
  ({
    topup: { icon: 'fa-plus', tone: 'pos' },
    refund: { icon: 'fa-reply', tone: 'neg' },
    purchase: { icon: 'fa-cutlery', tone: 'accent' },
    return: { icon: 'fa-undo', tone: 'warn' },
  })[row.kind] || { icon: row.amount > 0 ? 'fa-plus' : 'fa-minus', tone: 'muted' }

/* ---- Pre-order report ---- */
const report = ref(null)
/** Today and the next 6 days that have an order (paid or not), from the Meals schedule. */
const upcoming = ref([])
const reportLoading = ref(false)
const reportError = ref('')

/** The coming week only, as on the Meals page. */
const UPCOMING_DAYS = 7
const localDate = (d = new Date()) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`

/** What a coming day's order is waiting on, in the Meals page's words. */
function upcomingStatus(day) {
  if (day.paid) return { tag: ['pos', 'Paid'], note: day.source === 'weekly' ? 'Weekly order' : 'This day only' }
  if (day.source === 'weekly' && !day.locked) return { tag: ['accent', 'Weekly'], note: 'Paid from the card when orders close' }
  if (day.locked) return { tag: ['neg', 'Not paid'], note: day.source === 'weekly' ? 'Not enough on the card' : 'Not paid in time · cancelled' }
  return { tag: ['warn', 'Not paid'], note: 'Pay before orders close' }
}
const upcomingTotal = computed(() => upcoming.value.reduce((sum, day) => sum + Number(day.order.total || 0), 0))
/** The month's paid days, day by day; in this month only those before today (today on is under Upcoming). */
const paidDays = computed(() => {
  const days = report.value?.days || []
  return isCurrentMonth.value ? days.filter((day) => day.date < localDate()) : days
})

async function loadUpcoming() {
  try {
    const schedule = await fetchPreOrders(props.studentId, UPCOMING_DAYS)
    const end = new Date()
    end.setDate(end.getDate() + UPCOMING_DAYS)
    const [from, to] = [localDate(), localDate(end)]
    return schedule?.enabled ? (schedule.days || []).filter((day) => day.date >= from && day.date < to && day.order && day.source !== 'skipped') : []
  } catch {
    // The month's paid days still show; only the coming week is missing.
    return []
  }
}

async function loadReport() {
  reportLoading.value = true
  reportError.value = ''
  const forMonth = month.value
  try {
    const [result, ahead] = await Promise.all([fetchPreOrderReport(props.studentId, forMonth), isCurrentMonth.value ? loadUpcoming() : []])
    if (forMonth === month.value) [report.value, upcoming.value] = [result, ahead]
  } catch (e) {
    reportError.value = e.message
  } finally {
    reportLoading.value = false
  }
}

const count = (value) => Number(value).toLocaleString(undefined, { maximumFractionDigits: 2 })
const dayItems = (day) => day.items.map((item) => (item.quantity > 1 ? `${count(item.quantity)} × ${item.name}` : item.name)).join(', ') || 'Meal'

function loadTab() {
  if (tab.value === 'bills') loadBills()
  else if (tab.value === 'statement') loadStatement()
  else loadReport()
}

watch([tab, month], loadTab)
onMounted(loadTab)
</script>

<template>
  <section class="pp-activity">
    <div class="pp-activity__head">
      <div v-if="tabs" class="pp-seg" :class="{ 'pp-seg--3': preOrders }" data-tour="activity-tabs" role="tablist" aria-label="Bills, statement or pre-orders">
        <button class="pp-seg__tab" type="button" role="tab" :aria-selected="tab === 'bills'" @click="setQuery({ tab: 'bills' })">Bills</button>
        <button class="pp-seg__tab" type="button" role="tab" :aria-selected="tab === 'statement'" @click="setQuery({ tab: 'statement' })">Statement</button>
        <button v-if="preOrders" class="pp-seg__tab" type="button" role="tab" :aria-selected="tab === 'pre-orders'" @click="setQuery({ tab: 'pre-orders' })">Pre-orders</button>
      </div>
      <div class="pp-month" data-tour="month">
        <button class="pp-month__btn" type="button" aria-label="Previous month" @click="setQuery({ month: shiftMonth(month, -1) })">
          <i class="fa fa-chevron-left"></i>
        </button>
        <span class="pp-month__label" aria-live="polite">{{ monthLabel(month) }}</span>
        <button class="pp-month__btn" type="button" aria-label="Next month" :disabled="isCurrentMonth" @click="setQuery({ month: shiftMonth(month, 1) })">
          <i class="fa fa-chevron-right"></i>
        </button>
      </div>
    </div>

    <!-- Bills -->
    <div v-if="tab === 'bills'" class="pp-group" data-tour="activity-list" role="tabpanel" :class="{ 'is-loading': billsLoading && bills.length }">
      <div class="pp-group__body">
        <template v-if="billsLoading && !billsPage">
          <div v-for="n in 3" :key="n" class="pp-row pp-bill-row" aria-hidden="true">
            <span class="pp-skel" style="width: 44px; height: 44px"></span>
            <span class="pp-row__main"><span class="pp-skel pp-skel--line" style="width: 40%"></span><span class="pp-skel pp-skel--line" style="width: 65%"></span></span>
          </div>
        </template>
        <button v-else-if="billsError && !bills.length" class="pp-row pp-row--empty" type="button" @click="loadBills()">
          {{ billsError }} Tap to try again.
        </button>
        <div v-else-if="!bills.length" class="pp-row pp-row--empty">No purchases in {{ monthLabel(month) }}</div>
        <template v-else>
          <RouterLink
            v-for="bill in bills"
            :key="bill.id"
            class="pp-row pp-bill-row"
            :to="{ name: 'bill', params: { id: studentId, saleId: bill.id } }"
          >
            <span class="pp-date"><small>{{ dateTile(bill.date).month }}</small><b>{{ dateTile(bill.date).day }}</b></span>
            <span class="pp-row__main">
              <span class="pp-row__title">{{ bill.items_count }} {{ bill.items_count === 1 ? 'item' : 'items' }}</span>
              <span class="pp-row__sub">#{{ bill.invoice_no }}{{ bill.branch ? ` · ${bill.branch}` : '' }}</span>
            </span>
            <span class="pp-row__end"><span class="pp-amt">{{ money(bill.grand_total) }}</span><i class="fa fa-angle-right pp-chev"></i></span>
          </RouterLink>
          <button
            v-if="billsPage?.has_more_pages"
            class="pp-row pp-row--more"
            type="button"
            :disabled="billsLoading"
            @click="loadBills(billsPage.current_page + 1)"
          >
            {{ billsLoading ? 'Loading…' : 'Show more bills' }}
          </button>
        </template>
      </div>
      <p v-if="bills.length && billsPage" class="pp-group__foot">
        {{ billsPage.total }} {{ billsPage.total === 1 ? 'bill' : 'bills' }}<template v-if="!billsPage.has_more_pages">
          · {{ money(billsTotal) }} spent in {{ monthLabel(month).split(' ')[0] }}</template
        >
      </p>
    </div>

    <!-- Statement -->
    <div v-else-if="tab === 'statement'" class="pp-group" data-tour="activity-list" role="tabpanel" :class="{ 'is-loading': statementLoading && statement }">
      <div class="pp-group__body">
        <template v-if="statementLoading && !statement">
          <div v-for="n in 3" :key="n" class="pp-row pp-row--icon" aria-hidden="true">
            <span class="pp-skel" style="width: 30px; height: 30px; border-radius: 8px"></span>
            <span class="pp-row__main"><span class="pp-skel pp-skel--line" style="width: 35%"></span><span class="pp-skel pp-skel--line" style="width: 60%"></span></span>
          </div>
        </template>
        <button v-else-if="statementError && !statement" class="pp-row pp-row--empty" type="button" @click="loadStatement">
          {{ statementError }} Tap to try again.
        </button>
        <template v-else-if="statement">
          <div class="pp-row pp-row--quiet">
            <span class="pp-row__main">
              <span class="pp-row__title">Starting balance</span>
              <span class="pp-row__sub">Brought forward from {{ monthLabel(shiftMonth(month, -1)).split(' ')[0] }}</span>
            </span>
            <span class="pp-row__end"><span class="pp-amt">{{ money(statement.opening) }}</span></span>
          </div>
          <div v-if="!statement.rows.length" class="pp-row pp-row--empty">Nothing moved on the card in {{ monthLabel(month) }}</div>
          <component
            :is="row.sale_id ? 'RouterLink' : 'div'"
            v-for="row in statement.rows"
            :key="row.id"
            class="pp-row pp-row--icon pp-stmt-row"
            :to="row.sale_id ? { name: 'bill', params: { id: studentId, saleId: row.sale_id } } : undefined"
          >
            <span class="pp-row__icon" :class="`pp-row__icon--${statementIcon(row).tone}`"><i class="fa" :class="statementIcon(row).icon"></i></span>
            <span class="pp-row__main">
              <span class="pp-row__title">{{ row.title }}</span>
              <span class="pp-row__sub">{{ dayMonth(row.date) }}{{ row.detail ? ` · ${row.detail}` : '' }}</span>
            </span>
            <span class="pp-row__end">
              <span class="pp-amt" :class="{ 'pp-amt--in': row.amount > 0 }">{{ money(row.amount, { sign: true }) }}</span>
              <span class="pp-run">Balance {{ runningBalance(row.balance) }}</span>
            </span>
            <i v-if="row.sale_id" class="fa fa-angle-right pp-chev"></i>
          </component>
          <div class="pp-row pp-row--total">
            <span class="pp-row__main">
              <span class="pp-row__title">{{ isCurrentMonth ? 'On the card now' : 'Closing balance' }}</span>
              <span class="pp-row__sub">{{ isCurrentMonth ? `As of ${dayMonth(new Date())}` : `End of ${monthLabel(month).split(' ')[0]}` }}</span>
            </span>
            <span class="pp-row__end"><span class="pp-amt">{{ money(statement.closing) }}</span></span>
          </div>
        </template>
      </div>
      <p v-if="statement?.rows.length" class="pp-group__foot">
        {{ money(statement.added) }} added · {{ money(statement.spent) }} spent in {{ monthLabel(month).split(' ')[0] }}
      </p>
    </div>

    <!-- Pre-order report -->
    <div v-else class="pp-preorder-report" data-tour="activity-list" role="tabpanel" :class="{ 'is-loading': reportLoading && report }">
      <div v-if="reportLoading && !report" class="pp-group">
        <div class="pp-group__body">
          <div v-for="n in 3" :key="n" class="pp-row pp-row--icon" aria-hidden="true">
            <span class="pp-skel" style="width: 44px; height: 44px"></span>
            <span class="pp-row__main"><span class="pp-skel pp-skel--line" style="width: 40%"></span><span class="pp-skel pp-skel--line" style="width: 65%"></span></span>
          </div>
        </div>
      </div>
      <div v-else-if="reportError && !report" class="pp-group">
        <div class="pp-group__body">
          <button class="pp-row pp-row--empty" type="button" @click="loadReport">{{ reportError }} Tap to try again.</button>
        </div>
      </div>
      <template v-else-if="report">
        <div class="pp-report-stats">
          <div><small>Days</small><b>{{ report.days_count }}</b></div>
          <div><small>Meals</small><b>{{ count(report.items_count) }}</b></div>
          <div><small>Spent</small><b>{{ money(report.total) }}</b></div>
        </div>

        <section v-if="isCurrentMonth" class="pp-group">
          <h3 class="pp-group__head">Upcoming · next 7 days<span v-if="upcoming.length">{{ money(upcomingTotal) }}</span></h3>
          <div class="pp-group__body">
            <div v-if="!upcoming.length" class="pp-row pp-row--empty">Nothing ordered for the coming week</div>
            <RouterLink v-for="day in upcoming" :key="day.date" class="pp-row pp-bill-row" :to="{ name: 'pre-order-day', params: { id: studentId, date: day.date } }">
              <span class="pp-date" :class="{ 'pp-date--today': isToday(day.date) }"><small>{{ isToday(day.date) ? 'Today' : dateTile(day.date).month }}</small><b>{{ dateTile(day.date).day }}</b></span>
              <span class="pp-row__main">
                <span class="pp-row__title">{{ dayItems(day.order) }}</span>
                <span class="pp-row__sub">{{ isToday(day.date) ? 'Today' : dayName(day.date) }} · {{ upcomingStatus(day).note }}</span>
              </span>
              <span class="pp-row__end">
                <span class="pp-upcoming__money">
                  <span class="pp-amt">{{ money(day.order.total) }}</span>
                  <span class="pp-tag" :class="`pp-tag--${upcomingStatus(day).tag[0]}`">{{ upcomingStatus(day).tag[1] }}</span>
                </span>
                <i class="fa fa-angle-right pp-chev"></i>
              </span>
            </RouterLink>
          </div>
        </section>

        <section class="pp-group">
          <h3 class="pp-group__head">{{ isCurrentMonth ? 'Earlier this month' : 'Day by day' }}</h3>
          <div class="pp-group__body">
            <div v-if="!paidDays.length" class="pp-row pp-row--empty">No paid pre-orders {{ isCurrentMonth ? 'earlier this month' : `in ${monthLabel(month)}` }}</div>
            <RouterLink v-for="day in paidDays" :key="day.sale_id" class="pp-row pp-bill-row" :to="{ name: 'bill', params: { id: studentId, saleId: day.sale_id } }">
              <span class="pp-date"><small>{{ dateTile(day.date).month }}</small><b>{{ dateTile(day.date).day }}</b></span>
              <span class="pp-row__main">
                <span class="pp-row__title">{{ dayItems(day) }}</span>
                <span class="pp-row__sub">#{{ day.invoice_no }}{{ day.source === 'weekly' ? ' · Weekly order' : '' }}</span>
              </span>
              <span class="pp-row__end"><span class="pp-amt">{{ money(day.total) }}</span><i class="fa fa-angle-right pp-chev"></i></span>
            </RouterLink>
          </div>
          <p v-if="paidDays.length" class="pp-group__foot">The totals count the month's paid orders. A cancelled order isn't listed: its money was refunded to the wallet.</p>
        </section>
      </template>
    </div>
  </section>
</template>
