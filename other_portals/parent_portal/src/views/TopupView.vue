<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue'
import { useRoute } from 'vue-router'

import { fetchStudent, startTopup } from '@/api/parent'
import AppBar from '@/components/AppBar.vue'
import BottomSheet from '@/components/BottomSheet.vue'
import LoadError from '@/components/LoadError.vue'
import StudentAvatar from '@/components/StudentAvatar.vue'
import { refreshChild } from '@/children'
import { school } from '@/school'
import { amount as plainAmount, classLabel, date, dayName, firstName, money, shortDate } from '@/utils/format'
import { goToPayment } from '@/utils/checkout'
import { desktop } from '@/utils/viewport'

const route = useRoute()
const id = Number(route.params.id)
// Opened from a pre-order the parent chose to pay by bank card: the amount is the order's
// own total and cannot be changed (the server charges exactly that order). `for=pre-order-week`
// pays the weekly order's coming week (`from`–`to`) instead of one day.
const isDate = (value) => /^\d{4}-\d{2}-\d{2}$/.test(String(value || ''))
const preOrderDate = isDate(route.query.date) ? String(route.query.date) : ''
const forWeek = route.query.for === 'pre-order-week'
const weekFrom = isDate(route.query.from) ? String(route.query.from) : ''
const weekTo = isDate(route.query.to) ? String(route.query.to) : ''
const forPreOrder = forWeek || (route.query.for === 'pre-order' && Boolean(preOrderDate))
const askedAmount = Number(route.query.amount) || 0
/** "Pre-order · Monday", or "Weekly order · this week". */
const preOrderLabel = forWeek ? 'Weekly order · this week' : `Pre-order · ${dayName(preOrderDate)}`
const preOrderTitle = forWeek ? 'Weekly order for this week' : `Pre-order for ${dayName(preOrderDate)}`
const preOrderWhen = forWeek ? (weekFrom && weekTo ? `${shortDate(weekFrom)} – ${shortDate(weekTo)}` : 'The days still to pay') : date(preOrderDate)

const student = ref(null)
const status = ref('loading')
const loadError = ref('')

const input = ref('')
const touched = ref(false)
// 'debit' (QPay) or 'credit' (Mastercard Gateway) — whichever the school offers.
const method = ref('')
const paying = ref(false)
const payError = ref('')

// An unfinished top-up blocks a new one until QPay can be asked about it. The API
// says when that is, so the wait is a ticking clock here rather than a time to watch for.
const retryAt = ref(0)
const freed = ref(false)
// The reference of the top-up that is holding this one up: its page says where it stands.
const pendingPun = ref('')
const now = ref(Date.now())
let ticker = 0

const waiting = computed(() => Math.max(0, retryAt.value - now.value))
const held = computed(() => waiting.value > 0)
const countdown = computed(() => {
  const seconds = Math.ceil(waiting.value / 1000)
  return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`
})

const first = computed(() => firstName(student.value?.name))
const limits = computed(() => student.value?.topup || { min: 0, max: 0, suggestions: [], methods: [], enabled: false })
const methods = computed(() => limits.value.methods || [])
const chosen = computed(() => methods.value.find((option) => option.key === method.value) || methods.value[0] || null)
// The hold is QPay's: a credit card top-up may go ahead once the parent confirms (see creditConfirm).
const blocked = computed(() => held.value && chosen.value?.key !== 'credit')
const methodIcon = { debit: 'fa-university', credit: 'fa-credit-card' }
const trust = computed(() =>
  chosen.value?.key === 'credit'
    ? "You'll pay on your bank's secure Mastercard Gateway page, not in this app."
    : "You'll pay on QPay's secure page, not in this app.",
)
const value = computed(() => {
  if (forPreOrder) return askedAmount
  const cleaned = String(input.value).replace(/,/g, '').trim()
  return /^\d+(\.\d{0,2})?$/.test(cleaned) ? Number(cleaned) : null
})
const valid = computed(() =>
  forPreOrder ? askedAmount > 0 : value.value !== null && value.value >= limits.value.min && value.value <= limits.value.max,
)
const newBalance = computed(() => Number(student.value?.balance || 0) + (value.value || 0))
/** The number written on the card face: what has been typed, or a resting zero. */
const faceAmount = computed(() => plainAmount(value.value ?? 0))
const cardState = computed(() => (!student.value?.has_card ? 'none' : student.value.card_blocked ? 'blocked' : 'active'))
const payLabel = computed(() => {
  if (blocked.value) return `Try again in ${countdown.value}`
  if (paying.value) return 'Opening the payment page…'
  const by = chosen.value ? ` by ${chosen.value.label.toLowerCase()}` : ''
  return valid.value ? `Pay ${money(value.value)}${by}` : `Pay${by}`
})

const hint = computed(() => {
  if (touched.value && input.value !== '' && !valid.value) {
    return { text: `Enter an amount between ${money(limits.value.min)} and ${money(limits.value.max)}.`, error: true }
  }
  return { text: `Between ${money(limits.value.min)} and ${money(limits.value.max)}.`, error: false }
})

function stopTicker() {
  clearInterval(ticker)
  ticker = 0
}

/** Count down to `at` (ISO 8601 from the API); at zero the parent may pay again. */
function holdUntil(at) {
  stopTicker()
  const until = at ? new Date(at).getTime() : 0
  now.value = Date.now()
  retryAt.value = Number.isFinite(until) ? until : 0
  if (!held.value) {
    retryAt.value = 0
    return
  }
  ticker = setInterval(() => {
    now.value = Date.now()
    if (held.value) return
    stopTicker()
    retryAt.value = 0
    payError.value = ''
    freed.value = true
  }, 1000)
}

/** Typing or picking an amount dismisses a stale message — never a wait that is still running. */
function dismiss() {
  freed.value = false
  if (!held.value) payError.value = ''
}

const METHOD_KEY = 'pp.topupMethod'

/** The card type chosen last time on this device, if the school still offers it. */
function rememberedMethod(options) {
  let saved = ''
  try {
    saved = localStorage.getItem(METHOD_KEY) || ''
  } catch {
    saved = ''
  }
  return (options.find((option) => option.key === saved) || options[0])?.key || ''
}

function chooseMethod(key) {
  method.value = key
  dismiss()
  try {
    localStorage.setItem(METHOD_KEY, key)
  } catch {
    // Remembering the choice is a convenience only.
  }
}

function pick(suggestion) {
  input.value = plainAmount(suggestion)
  touched.value = true
  dismiss()
}

async function load() {
  status.value = 'loading'
  try {
    student.value = await fetchStudent(id)
    refreshChild(student.value)
    const { suggestions } = student.value.topup
    if (!forPreOrder && !input.value && suggestions.length) input.value = plainAmount(suggestions[Math.min(1, suggestions.length - 1)])
    if (!methods.value.some((option) => option.key === method.value)) method.value = rememberedMethod(methods.value)
    status.value = 'ready'
  } catch (e) {
    loadError.value = e.status === 404 ? "This child isn't linked to your login." : e.message
    status.value = 'error'
  }
}

// Debit card only: what leaving QPay's page half-way costs, said when the parent presses Pay.
const noticeOpen = ref(false)

function pay() {
  touched.value = true
  dismiss()
  if (!valid.value || blocked.value) return
  if (chosen.value?.notice) {
    noticeOpen.value = true
    return
  }
  startPayment()
}

function continueToPayment() {
  noticeOpen.value = false
  startPayment()
}

// Credit card while a debit card top-up is still being confirmed: the API words the risk, the parent decides.
const creditConfirm = ref('')

function confirmCredit() {
  creditConfirm.value = ''
  startPayment(true)
}

async function startPayment(confirmPending = false) {
  paying.value = true
  try {
    const { payment } = await startTopup(id, value.value, chosen.value?.key, confirmPending, forWeek ? 'week' : forPreOrder ? preOrderDate : null)
    // Leaves the portal for the gateway's page; it brings the parent back to #/topups/{pun}.
    await goToPayment(payment)
  } catch (e) {
    paying.value = false
    if (e.errors?.confirmable) {
      creditConfirm.value = e.message
      return
    }
    payError.value = e.message
    pendingPun.value = e.errors?.pun || ''
    holdUntil(e.errors?.retry_at)
  }
}

onMounted(load)
onUnmounted(stopTicker)
</script>

<template>
  <AppBar
    :back="forWeek ? { name: 'pre-order-weekly', params: { id } } : forPreOrder ? { name: 'pre-orders', params: { id } } : { name: 'student', params: { id } }"
    :back-label="forWeek ? 'Weekly order' : forPreOrder ? 'Pre-order' : first || 'Back'"
    :title="forPreOrder ? 'Pay for pre-order' : 'Top up'"
  />

  <LoadError v-if="status === 'error'" title="We couldn't open top-up" :message="loadError" @retry="load" />

  <template v-else>
    <main>
      <div class="pp-largetitle">
        <h1 v-if="student">{{ forPreOrder ? `Pay for ${first}'s pre-order` : `Top up ${first}'s card` }}</h1>
        <span v-else class="pp-skel pp-skel--title"></span>
      </div>

      <div v-if="forPreOrder && student" class="pp-alert pp-alert--info">
        <i class="fa fa-check-circle"></i>
        <span class="pp-alert__main">
          <template v-if="forWeek"><span class="pp-alert__title">Your weekly order is saved, this week isn't paid yet</span>Pay by bank card below. As soon as the payment goes through, the week is paid and {{ first }}'s meals are booked.</template>
          <template v-else><span class="pp-alert__title">Your pre-order is saved, not paid yet</span>Pay by bank card below. As soon as the payment goes through, the order is paid and {{ first }}'s meal is booked.</template>
        </span>
      </div>

      <div v-if="!desktop && !student" class="pp-face pp-face--skel" aria-hidden="true">
        <div class="pp-face__top">
          <span class="pp-skel pp-avatar"></span>
          <span class="pp-face__who"><span class="pp-skel pp-skel--line" style="width: 120px"></span></span>
        </div>
        <span class="pp-face__label">Adding to balance</span>
        <div class="pp-face__amt"><small>{{ school.currency.code }}</small><b>0.00</b></div>
      </div>

      <!-- The card the parent is filling: the amount is written onto its face. -->
      <div v-else-if="!desktop" class="pp-face">
        <div class="pp-face__top">
          <StudentAvatar :name="student.name" :image="student.image_url" />
          <span class="pp-face__who">
            <b>{{ student.name }}</b>
            <small v-if="student.class">{{ classLabel(student.class) }}</small>
          </span>
          <span v-if="cardState === 'active'" class="pp-face__chip"><i class="fa fa-check-circle"></i>Active</span>
          <span v-else-if="cardState === 'blocked'" class="pp-face__chip"><i class="fa fa-ban"></i>Blocked</span>
        </div>
        <span class="pp-face__label">{{ forPreOrder ? preOrderLabel : 'Adding to balance' }}</span>
        <div class="pp-face__amt" :class="{ 'is-empty': !valid }">
          <small>{{ school.currency.code }}</small><b>{{ faceAmount }}</b>
        </div>
        <div class="pp-face__strip">
          <span class="pp-face__stat">
            <small><i class="fa fa-credit-card"></i>Balance now</small>
            <b>{{ money(student.balance) }}</b>
          </span>
          <span v-if="forPreOrder" class="pp-face__stat">
            <small><i class="fa fa-check-circle"></i>After paying</small>
            <b>{{ money(student.balance) }}</b>
          </span>
          <span v-else class="pp-face__stat">
            <small><i class="fa fa-arrow-circle-o-up"></i>After top-up</small>
            <b>{{ valid ? money(newBalance) : '—' }}</b>
          </span>
        </div>
      </div>

      <div v-if="student && !limits.enabled" class="pp-alert pp-alert--warn" role="alert">
        <i class="fa fa-exclamation-triangle"></i>
        <span class="pp-alert__main">
          <span class="pp-alert__title">Online top-up isn't available</span>Please contact the school office to add money to {{ first }}'s card.
        </span>
      </div>

      <div v-else-if="student" class="pp-checkout">
        <form id="topup-form" novalidate @submit.prevent="pay">
          <div v-if="freed" class="pp-alert pp-alert--info" role="alert">
            <i class="fa fa-check-circle"></i><span class="pp-alert__main">The earlier top-up has waited long enough — you can try again now.</span>
          </div>

          <div v-else-if="payError" class="pp-alert" :class="{ 'pp-alert--warn': held }" role="alert">
            <i class="fa" :class="held ? 'fa-clock-o' : 'fa-exclamation-circle'"></i>
            <span class="pp-alert__main">
              {{ payError }}
              <!-- The sentence above already names the time; the clock ticks silently for screen readers. -->
              <span v-if="held" class="pp-countdown" aria-hidden="true">
                <span class="pp-countdown__pulse"></span>
                <b class="pp-countdown__time">{{ countdown }}</b>
                <span>until you can try again</span>
              </span>
              <RouterLink v-if="pendingPun" class="pp-alert__btn pp-alert__btn--below" :to="{ name: 'topup-result', params: { pun: pendingPun } }">
                See that top-up<i class="fa fa-angle-right"></i>
              </RouterLink>
            </span>
          </div>

          <section v-if="forPreOrder" class="pp-group" data-tour="amount">
            <h2 class="pp-group__head"><span class="pp-group__lead"><i class="fa fa-money"></i>Amount</span></h2>
            <div class="pp-group__body">
              <div class="pp-row">
                <span class="pp-row__main">
                  <span class="pp-row__title">{{ preOrderTitle }}</span>
                  <span class="pp-row__sub">{{ preOrderWhen }}</span>
                </span>
                <span class="pp-row__end"><span class="pp-amt">{{ money(askedAmount) }}</span></span>
              </div>
            </div>
            <p class="pp-group__foot">
              <i class="fa fa-info-circle" aria-hidden="true"></i>{{ forWeek ? "What is left to pay for this week. It pays those days" : "The order's exact total. It pays the order" }} and leaves {{ first }}'s card balance as it is.
            </p>
          </section>

          <section v-else class="pp-group" data-tour="amount">
            <h2 class="pp-group__head"><span class="pp-group__lead"><i class="fa fa-money"></i>Amount</span></h2>
            <div v-if="limits.suggestions.length" class="pp-chips" role="group" aria-label="Quick amounts">
              <button
                v-for="suggestion in limits.suggestions"
                :key="suggestion"
                class="pp-chip"
                type="button"
                :aria-pressed="value === suggestion"
                @click="pick(suggestion)"
              >
                {{ suggestion }}
              </button>
            </div>
            <div class="pp-group__body">
              <label class="pp-amount-field">
                <span class="pp-amount-field__cur">{{ school.currency.code }}</span>
                <input
                  v-model="input"
                  type="text"
                  inputmode="decimal"
                  autocomplete="off"
                  placeholder="0.00"
                  :aria-label="`Amount in ${school.currency.code}`"
                  :aria-invalid="hint.error || undefined"
                  @input="dismiss()"
                  @blur="touched = true"
                />
              </label>
            </div>
            <p class="pp-group__foot" :class="{ 'is-error': hint.error }" aria-live="polite">
              <i class="fa" :class="hint.error ? 'fa-exclamation-circle' : 'fa-info-circle'" aria-hidden="true"></i>{{ hint.text }}
            </p>
          </section>

          <!-- Debit (QPay) or credit (Mastercard Gateway): shown as a choice only when the school offers both. -->
          <section v-if="methods.length" class="pp-group" data-tour="paywith">
            <h2 class="pp-group__head"><span class="pp-group__lead"><i class="fa fa-credit-card"></i>Pay with</span></h2>
            <div v-if="methods.length > 1" class="pp-tiles" role="radiogroup" aria-label="Card type">
              <button
                v-for="option in methods"
                :key="option.key"
                class="pp-tile"
                type="button"
                role="radio"
                :aria-checked="chosen?.key === option.key"
                @click="chooseMethod(option.key)"
              >
                <span class="pp-tile__icon"><i class="fa" :class="methodIcon[option.key] || 'fa-credit-card'"></i></span>
                <span>
                  <span class="pp-tile__title">{{ option.label }}</span>
                  <span class="pp-tile__sub">{{ option.detail }}</span>
                </span>
                <span class="pp-tile__check" aria-hidden="true"><i class="fa fa-check"></i></span>
              </button>
            </div>
            <div v-else class="pp-group__body">
              <div class="pp-row pp-row--icon">
                <span class="pp-row__icon"><i class="fa" :class="methodIcon[chosen.key] || 'fa-credit-card'"></i></span>
                <span class="pp-row__main">
                  <span class="pp-row__title">{{ chosen.label }}</span>
                  <span class="pp-row__sub">{{ chosen.detail }}</span>
                </span>
              </div>
            </div>
          </section>

        </form>

        <!-- Desktop: the phone's pay bar becomes a summary beside the form -->
        <aside v-if="desktop" class="pp-panel pp-summary">
          <div class="pp-summary__who">
            <StudentAvatar :name="student.name" :image="student.image_url" />
            <span class="pp-row__main"><b>{{ student.name }}</b><small v-if="student.class">{{ classLabel(student.class) }}</small></span>
            <span v-if="cardState === 'active'" class="pp-status pp-status--soft pp-status--active">Card active</span>
            <span v-else-if="cardState === 'blocked'" class="pp-tag pp-tag--neg">Card blocked</span>
          </div>
          <dl class="pp-summary__rows">
            <template v-if="forPreOrder">
              <div><dt>{{ preOrderLabel }}</dt><dd>{{ money(askedAmount) }}</dd></div>
              <div><dt>Card balance</dt><dd :class="{ 'pp-text-neg': student.balance < 0 }">{{ money(student.balance) }} · unchanged</dd></div>
              <div class="is-total"><dt>To pay</dt><dd>{{ money(askedAmount) }}</dd></div>
            </template>
            <template v-else>
              <div><dt>Current balance</dt><dd :class="{ 'pp-text-neg': student.balance < 0 }">{{ money(student.balance) }}</dd></div>
              <div><dt>Top-up</dt><dd>{{ valid ? money(value, { sign: true }) : '—' }}</dd></div>
              <div class="is-total"><dt>New balance</dt><dd>{{ valid ? money(newBalance) : '—' }}</dd></div>
            </template>
          </dl>
          <button class="pp-btn pp-btn--pay" :class="{ 'is-busy': paying }" type="submit" form="topup-form" data-tour="pay" :disabled="paying || blocked">
            <span v-if="paying" class="pp-spinner pp-spinner--sm" aria-hidden="true"></span><i v-else class="fa" :class="blocked ? 'fa-clock-o' : 'fa-lock'"></i>
            {{ payLabel }}
          </button>
          <p class="pp-trust"><i class="fa fa-shield"></i>{{ trust }}</p>
        </aside>
      </div>
    </main>

    <footer v-if="!desktop && student && limits.enabled" class="pp-actionbar" data-tour="pay">
      <button class="pp-btn pp-btn--pay" :class="{ 'is-busy': paying }" type="submit" form="topup-form" :disabled="paying || blocked">
        <span v-if="paying" class="pp-spinner pp-spinner--sm" aria-hidden="true"></span><i v-else class="fa" :class="blocked ? 'fa-clock-o' : 'fa-lock'"></i>
        {{ payLabel }}
      </button>
      <p class="pp-trust"><i class="fa fa-shield"></i>{{ trust }}</p>
    </footer>
  </template>

  <!-- Pressing Pay with a debit card: the hold that leaving QPay half-way causes (the API words it). -->
  <BottomSheet :open="noticeOpen" label="Before you go to QPay" @close="noticeOpen = false">
    <div class="pp-sheet__grabber"></div>
    <div class="pp-lede pp-lede--sheet pp-lede--info">
      <div class="pp-hero-icon pp-hero-icon--warn"><i class="fa fa-clock-o"></i></div>
      <h2>Before you go to QPay</h2>
      <p>{{ chosen?.notice }}</p>
    </div>
    <div class="pp-sheet__actions pp-sheet__actions--stack">
      <button class="pp-btn pp-btn--pay" type="button" @click="continueToPayment"><i class="fa fa-lock"></i>Continue to QPay</button>
      <button class="pp-link" type="button" @click="noticeOpen = false">Cancel</button>
    </div>
  </BottomSheet>

  <!-- Credit card while a debit card top-up is unconfirmed: paying twice is the parent's call (the API words it). -->
  <BottomSheet :open="!!creditConfirm" label="Pay by credit card?" @close="creditConfirm = ''">
    <div class="pp-sheet__grabber"></div>
    <div class="pp-lede pp-lede--sheet pp-lede--info">
      <div class="pp-hero-icon pp-hero-icon--warn"><i class="fa fa-exclamation-triangle"></i></div>
      <h2>Pay by credit card?</h2>
      <p>{{ creditConfirm }}</p>
    </div>
    <div class="pp-sheet__actions pp-sheet__actions--stack">
      <button class="pp-btn pp-btn--pay" type="button" @click="confirmCredit"><i class="fa fa-credit-card"></i>Continue with credit card</button>
      <button class="pp-link" type="button" @click="creditConfirm = ''">Cancel</button>
    </div>
  </BottomSheet>
</template>
