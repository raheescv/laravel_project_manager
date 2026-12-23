<template>
    <div ref="root" class="rst" :class="{ anim, phone }" @keydown.esc="escape">
        <!-- toolbar -->
        <div class="tb">
            <div class="ttl">
                <span class="ic"><i class="fa fa-calendar"></i></span>
                <div>
                    <h3>Duty Roster</h3>
                    <small>Who works when, week by week{{ pageConfig.branch ? ` · ${pageConfig.branch}` : '' }}</small>
                </div>
            </div>
            <span class="sp"></span>
            <div class="wk">
                <button type="button" class="rst-ib" title="Previous week" :disabled="busy" @click="goWeek(-1)"><i class="fa fa-chevron-left"></i></button>
                <span class="lbl">{{ rangeLabel }}<small>{{ weekNote }}</small></span>
                <button type="button" class="rst-ib" title="Next week" :disabled="busy" @click="goWeek(1)"><i class="fa fa-chevron-right"></i></button>
                <button v-if="!isThisWeek" type="button" class="rst-btn ghost" :disabled="busy" @click="goWeek(0)">Today</button>
            </div>
            <span v-if="canEdit && people.length" class="acts">
                <button type="button" class="rst-btn" :class="{ on: selecting }" title="Select several days to change together" @click="toggleSelecting">
                    <i class="fa fa-check-square-o"></i><span class="txt">{{ selecting ? 'Selecting' : 'Select' }}</span>
                </button>
            </span>
        </div>

        <div v-if="failed" class="rst-empty">
            <i class="fa fa-exclamation-triangle"></i>
            <b>Could not load the roster</b>
            <span>{{ failed }}</span>
            <button type="button" class="rst-btn pri" @click="load(weekStartIso)"><i class="fa fa-refresh"></i>Try again</button>
        </div>

        <template v-else-if="!data">
            <div class="kpis"><div v-for="i in 4" :key="i" class="kpi skel"></div></div>
            <div class="rst-skel"><i v-for="i in 7" :key="i"></i></div>
        </template>

        <div v-else-if="!people.length" class="rst-empty">
            <i class="fa fa-users"></i>
            <b>No employees on this branch</b>
            <span>Active employees assigned to {{ pageConfig.branch || 'this branch' }} appear here.</span>
        </div>

        <template v-else>
            <!-- KPIs -->
            <div class="kpis">
                <div class="kpi" style="--i: 0; --kc: var(--acc)">
                    <span class="ki"><i class="fa fa-clock-o"></i></span>
                    <div class="l">Scheduled</div>
                    <div class="n">{{ hoursText(totalMinutes) }}<small>this week</small></div>
                    <div class="meter" :title="`${Math.round(coverShare * 100)}% of the hours the salon is open × staff`"><i :style="{ width: `${Math.min(100, coverShare * 100)}%` }"></i></div>
                </div>
                <div class="kpi" style="--i: 1; --kc: #16a34a">
                    <span class="ki"><i class="fa fa-users"></i></span>
                    <template v-if="hasToday">
                        <div class="l">On duty now</div>
                        <div class="n">{{ onNow }}<small>/ {{ people.length }}</small></div>
                        <div class="s">at {{ clock(nowMinute) }} · {{ workingToday }} working today</div>
                    </template>
                    <template v-else>
                        <div class="l">Team</div>
                        <div class="n">{{ people.length }}</div>
                        <div class="s">{{ workingDays }} working days this week</div>
                    </template>
                </div>
                <div class="kpi" style="--i: 2; --kc: #b45309">
                    <span class="ki"><i class="fa fa-moon-o"></i></span>
                    <div class="l">Days off</div>
                    <div class="n">{{ daysOff }}</div>
                    <div class="s">{{ oneDayChanges ? `${oneDayChanges} one-day change${oneDayChanges === 1 ? '' : 's'}` : 'All on the weekly pattern' }}</div>
                </div>
                <button type="button" class="kpi click" style="--i: 3" :style="{ '--kc': allGaps.length ? '#e11d48' : '#16a34a' }" @click="jumpToGap()">
                    <span class="ki"><i class="fa" :class="allGaps.length ? 'fa-exclamation-triangle' : 'fa-check'"></i></span>
                    <div class="l">Coverage gaps</div>
                    <div class="n">{{ allGaps.length }}</div>
                    <div class="s">{{ allGaps.length ? `on ${gapDays} day${gapDays === 1 ? '' : 's'} · tap to see` : 'Every service covered' }}</div>
                </button>
            </div>

            <!-- filters -->
            <div class="fs">
                <template v-if="categories.length">
                    <button type="button" class="fc" :class="{ on: category === 'all' }" @click="category = 'all'">All staff <em>{{ people.length }}</em></button>
                    <button v-for="c in categories" :key="c.id" type="button" class="fc" :class="{ on: category === c.id }" @click="category = c.id">
                        <span class="dt" :style="{ '--c': staffColour(c.id + 3) }"></span>{{ c.name }} <em>{{ people.filter((p) => p.categories.includes(c.id)).length }}</em>
                    </button>
                </template>
                <span class="grow"></span>
                <label class="srch"><i class="fa fa-search"></i><input v-model="query" type="search" placeholder="Find employee" aria-label="Find employee" /></label>
                <span v-if="categories.length" class="rst-tog" :class="{ on: grouped }" role="switch" :aria-checked="grouped" tabindex="0" @click="grouped = !grouped" @keydown.enter.prevent="grouped = !grouped">
                    <i class="sw"></i>Group by service
                </span>
            </div>

            <!-- desktop / tablet grid -->
            <div v-if="!phone" ref="grid" class="gw" :class="{ scx: scrolledX }" @scroll="scrolledX = $event.target.scrollLeft > 0">
                <table class="rt">
                    <colgroup>
                        <col class="cw" />
                        <col v-for="day in days" :key="day.date" />
                        <col class="ch" />
                    </colgroup>
                    <thead>
                        <tr>
                            <th class="fz"><div class="whoh">Team<b>{{ shown.length }} {{ shown.length === 1 ? 'person' : 'people' }}</b></div></th>
                            <th v-for="day in days" :key="day.date" :class="{ flash: flashDate === day.date }">
                                <button type="button" class="dh" :class="{ today: day.date === today, closed: !hoursOf(day) }" :title="canEdit ? 'Select this day for everyone' : ''" :disabled="!canEdit" @click="selectColumn(day)">
                                    <span class="dw">{{ WEEKDAYS[day.weekday] }}<span v-if="day.date === today" class="tday">Today</span></span>
                                    <span class="dn">{{ dayNumber(day) }}<small>{{ monthName(day) }}</small></span>
                                    <span class="bz">
                                        <template v-if="hoursOf(day)"><i class="fa fa-clock-o"></i>{{ fromTo(hoursOf(day).open, hoursOf(day).close) }}</template>
                                        <template v-else><i class="fa fa-lock"></i>{{ day.holiday || 'Closed' }}</template>
                                    </span>
                                </button>
                            </th>
                            <th><div class="whoh">Hours<b>week</b></div></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="biz" style="--i: 0">
                            <td class="fz">
                                <component :is="pageConfig.urls.workingDay ? 'a' : 'div'" :href="pageConfig.urls.workingDay" class="who">
                                    <span class="rst-av" style="--c: #211b14"><i class="fa fa-home"></i></span>
                                    <div><div class="nm">Salon hours</div><div class="ct">Settings → Working Day</div></div>
                                </component>
                            </td>
                            <td v-for="day in days" :key="day.date">
                                <div class="bc" :class="{ cl: !hoursOf(day) }">
                                    <b>{{ hoursOf(day) ? fromTo(hoursOf(day).open, hoursOf(day).close) : 'Closed' }}</b>
                                    {{ hoursOf(day) ? `${hoursText(hoursOf(day).close - hoursOf(day).open)} open` : day.holiday || 'Not a working day' }}
                                </div>
                            </td>
                            <td></td>
                        </tr>
                        <template v-for="(row, index) in rows" :key="row.key">
                            <tr v-if="row.group" class="grp" :style="{ '--i': index + 1 }">
                                <td :colspan="days.length + 2"><span class="gl"><span class="dt" :style="{ '--c': row.colour }"></span>{{ row.group }}<small>{{ row.note }}</small></span></td>
                            </tr>
                            <tr v-else :style="{ '--i': index + 1 }">
                                <td class="fz">
                                    <button type="button" class="who" :aria-label="`${row.person.name} — options`" @click="whoClicked(row.person, $event)">
                                        <span class="rst-av" :style="{ '--c': staffColour(row.person.id) }">{{ initials(row.person.name) }}</span>
                                        <div class="min0">
                                            <div class="nm">{{ row.person.name }}</div>
                                            <div class="ct">{{ row.person.role || categoryNames(row.person) || 'Employee' }}</div>
                                        </div>
                                        <i v-if="canEdit" class="fa fa-ellipsis-h mo"></i>
                                    </button>
                                </td>
                                <td v-for="day in days" :key="day.date" :class="{ 'today-c': day.date === today, flash: flashDate === day.date }">
                                    <RosterCell v-bind="cellProps(row.person, day)" @pick="cellPicked(row.person, day, $event)" />
                                </td>
                                <td><HoursSummary :minutes="weekMinutes(row.person)" :open="openMinutes" :off="offCount(row.person)" /></td>
                            </tr>
                        </template>
                        <tr v-if="!shown.length">
                            <td :colspan="days.length + 2" class="none"><i class="fa fa-search"></i> Nobody matches “{{ query }}”</td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td class="fz"><div class="cvh"><b>On duty</b><small>red = a service with nobody on</small></div></td>
                            <td v-for="day in days" :key="day.date">
                                <div v-if="cover[day.date].closed" class="cv"><div class="n cl"><i class="fa fa-lock"></i>Closed</div></div>
                                <button v-else type="button" class="cv" :title="gapTitle(day)" @click="jumpToGap(day.date)">
                                    <div class="n">{{ cover[day.date].working }}<small>/ {{ people.length }} working</small></div>
                                    <div class="heat"><i v-for="slot in cover[day.date].slots" :key="slot.t" :class="{ g: slot.gap }" :style="{ '--a': heat(slot) }"></i></div>
                                    <span v-if="cover[day.date].gaps.length" class="gp bad"><i class="fa fa-exclamation-triangle"></i>{{ cover[day.date].gaps.length }} gap{{ cover[day.date].gaps.length === 1 ? '' : 's' }}</span>
                                    <span v-else class="gp ok"><i class="fa fa-check"></i>Covered</span>
                                </button>
                            </td>
                            <td><div class="hc total"><div class="v">{{ hoursText(totalMinutes) }}</div><div class="s">all staff</div></div></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <!-- phone -->
            <div v-else class="mob">
                <div class="mbar">
                    <div class="rst-seg wide">
                        <button type="button" :class="{ on: phoneView === 'day' }" @click="phoneView = 'day'"><i class="fa fa-calendar-o"></i>By day</button>
                        <button type="button" :class="{ on: phoneView === 'person' }" @click="phoneView = 'person'"><i class="fa fa-user"></i>By person</button>
                    </div>
                </div>
                <template v-if="phoneView === 'day'">
                    <div class="days">
                        <button v-for="day in days" :key="day.date" type="button" class="dp" :class="{ on: day.date === phoneDay.date, td: day.date === today, cl: cover[day.date].closed }" @click="phoneDate = day.date">
                            <i v-if="cover[day.date].gaps.length" class="g"></i>
                            <span class="w">{{ WEEKDAYS[day.weekday] }}</span>
                            <span class="n">{{ dayNumber(day) }}</span>
                            <span class="c">{{ cover[day.date].closed ? 'Closed' : `${cover[day.date].working} on` }}</span>
                        </button>
                    </div>
                    <div class="mhd">
                        <h4>{{ longDay(phoneDay) }}</h4>
                        <div class="ln">
                            <template v-if="hoursOf(phoneDay)">
                                <span><i class="fa fa-clock-o"></i> Salon {{ fromTo(hoursOf(phoneDay).open, hoursOf(phoneDay).close) }}</span>
                                <span>· {{ cover[phoneDay.date].working }} of {{ people.length }} working</span>
                            </template>
                            <span v-else class="cl"><i class="fa fa-lock"></i> {{ phoneDay.holiday || 'Closed' }}</span>
                        </div>
                        <template v-if="hoursOf(phoneDay)">
                            <div class="heat big"><i v-for="slot in cover[phoneDay.date].slots" :key="slot.t" :class="{ g: slot.gap }" :style="{ '--a': heat(slot) }"></i></div>
                            <div class="ax">
                                <span>{{ clock(hoursOf(phoneDay).open) }}</span>
                                <b :class="cover[phoneDay.date].gaps.length ? 'bad' : 'ok'">{{ cover[phoneDay.date].gaps.length ? `${cover[phoneDay.date].gaps.length} gap${cover[phoneDay.date].gaps.length === 1 ? '' : 's'}` : 'Covered' }}</b>
                                <span>{{ clock(hoursOf(phoneDay).close) }}</span>
                            </div>
                        </template>
                    </div>
                    <div class="mlist">
                        <div v-for="person in phoneDayPeople" :key="person.id" class="mcard">
                            <div class="top">
                                <span class="rst-av sm" :style="{ '--c': staffColour(person.id) }">{{ initials(person.name) }}</span>
                                <div class="min0"><div class="nm">{{ person.name }}</div><div class="ct">{{ person.role || categoryNames(person) || 'Employee' }}</div></div>
                                <div class="hr"><b>{{ hoursText(weekMinutes(person)) }}</b>this week</div>
                            </div>
                            <RosterCell v-bind="cellProps(person, phoneDay)" @pick="cellPicked(person, phoneDay, $event)" />
                        </div>
                        <div v-if="!phoneDayPeople.length" class="none"><i class="fa fa-search"></i> Nobody matches</div>
                    </div>
                </template>
                <template v-else>
                    <div class="mppl">
                        <button v-for="person in shown" :key="person.id" type="button" class="pp" :class="{ on: person.id === phonePerson?.id }" @click="phonePersonId = person.id">
                            <span class="rst-av" :style="{ '--c': staffColour(person.id) }">{{ initials(person.name) }}</span>{{ person.name.split(' ')[0] }}
                        </button>
                    </div>
                    <template v-if="phonePerson">
                        <div class="mhd person">
                            <span class="rst-av" :style="{ '--c': staffColour(phonePerson.id) }">{{ initials(phonePerson.name) }}</span>
                            <div class="grow"><h4>{{ phonePerson.name }}</h4><div class="ln">{{ phonePerson.role || categoryNames(phonePerson) || 'Employee' }}</div></div>
                            <HoursSummary class="slim" :minutes="weekMinutes(phonePerson)" :open="openMinutes" :off="offCount(phonePerson)" />
                        </div>
                        <div class="mweek">
                            <div v-for="day in days" :key="day.date" class="mday" :class="{ td: day.date === today }">
                                <div class="dl"><span class="w">{{ WEEKDAYS[day.weekday] }}</span><span class="n">{{ dayNumber(day) }}</span></div>
                                <RosterCell v-bind="cellProps(phonePerson, day)" @pick="cellPicked(phonePerson, day, $event)" />
                            </div>
                        </div>
                        <div v-if="canEdit" class="mfoot">
                            <button type="button" class="rst-btn wide" @click="selectRow(phonePerson)"><i class="fa fa-check-square-o"></i>Change several of {{ phonePerson.name.split(' ')[0] }}'s days</button>
                        </div>
                    </template>
                </template>
            </div>

            <!-- gaps + legend -->
            <div v-if="!phone || phoneView === 'day'" ref="gapsBox" class="below">
                <div class="gaps">
                    <h4>
                        <i class="fa" :class="listedGaps.length ? 'fa-exclamation-triangle' : 'fa-check-circle'"></i>
                        {{ listedGaps.length ? `Coverage gaps ${phone ? 'this day' : 'this week'}` : 'Fully covered' }}
                    </h4>
                    <div v-if="listedGaps.length" class="gl2">
                        <button v-for="gap in listedGaps" :key="`${gap.date}${gap.key}${gap.from}`" type="button" class="gi" @click="jumpToGap(gap.date, true)">
                            <span class="d">{{ WEEKDAYS[dayOf(gap.date).weekday] }}<small>{{ dayNumber(dayOf(gap.date)) }} {{ monthName(dayOf(gap.date)) }}</small></span>
                            <span>
                                <b>{{ gap.category ? gap.category.name : 'Whole salon' }} · {{ fromTo(gap.from, gap.to) }}</b>
                                <span>{{ gap.category ? `no ${gap.category.name} staff on duty` : 'nobody on duty' }}</span>
                            </span>
                        </button>
                    </div>
                    <div v-else class="hint"><i class="fa fa-info-circle"></i>Someone is on duty for every service, every open hour.</div>
                    <div v-if="!categories.length && pageConfig.urls.serviceStaff" class="hint">
                        <i class="fa fa-lightbulb-o"></i><span>Map employees to services in <a :href="pageConfig.urls.serviceStaff">Employee → Service Staff</a> to see gaps per service.</span>
                    </div>
                </div>
                <div class="lgd">
                    <b>Legend</b>
                    <span class="lg"><i class="sw biz"></i>Salon hours</span>
                    <span class="lg"><i class="sw own"></i>Own hours</span>
                    <span class="lg"><i class="sw off"></i>Off / salon closed</span>
                    <span class="lg"><i class="fa fa-thumb-tack ico"></i>This day only</span>
                    <span class="lg"><i class="ico"><span class="dot"></span></i>Not saved yet</span>
                </div>
            </div>
        </template>

        <!-- bulk bar / save bar -->
        <div v-if="selecting" class="dock">
            <div class="in">
                <span class="t"><b>{{ selected.size }}</b> day{{ selected.size === 1 ? '' : 's' }} selected</span>
                <template v-if="selected.size">
                    <span class="vs"></span>
                    <button type="button" class="rst-btn" @click="bulk('business')"><i class="fa fa-clock-o"></i>Salon hours</button>
                    <button type="button" class="rst-btn" @click="bulk('own')"><i class="fa fa-pencil"></i>Own hours…</button>
                    <button type="button" class="rst-btn" @click="bulk('off')"><i class="fa fa-moon-o"></i>Off</button>
                    <span class="rst-tog" :class="{ on: repeatWeekly }" role="switch" :aria-checked="repeatWeekly" tabindex="0" title="Off = only these dates. On = becomes the weekly pattern." @click="repeatWeekly = !repeatWeekly" @keydown.enter.prevent="repeatWeekly = !repeatWeekly">
                        <i class="sw"></i><span class="txt">Repeat weekly</span>
                    </span>
                    <span class="vs"></span>
                </template>
                <span v-else class="t dim">Tap days, a day header or a name</span>
                <button type="button" class="rst-btn" @click="stopSelecting"><i class="fa fa-times"></i>Done</button>
            </div>
        </div>
        <div v-else-if="changes" class="dock">
            <div class="in">
                <span class="dot"></span>
                <span class="t"><b>{{ changes }}</b> change{{ changes === 1 ? '' : 's' }} · not saved</span>
                <button type="button" class="rst-btn" :disabled="saving" @click="discard"><i class="fa fa-undo"></i>Discard</button>
                <button type="button" class="rst-btn pri" :disabled="saving" @click="save"><i class="fa" :class="saving ? 'fa-spinner fa-spin' : 'fa-check'"></i>Save roster</button>
            </div>
        </div>

        <!-- row menu -->
        <div v-if="menu" class="rst-menu" :style="{ left: `${menu.x}px`, top: `${menu.y}px` }" role="menu">
            <button type="button" role="menuitem" @click="selectRow(menu.person)"><i class="fa fa-check-square-o"></i>Select {{ firstName(menu.person) }}'s week</button>
            <button type="button" role="menuitem" @click="copyDay(menu.person)"><i class="fa fa-files-o"></i>Copy {{ WEEKDAYS[referenceDay.weekday] }} to the whole week</button>
            <button type="button" role="menuitem" :disabled="!hasDates(menu.person)" @click="resetWeek(menu.person)"><i class="fa fa-undo"></i>Reset week to weekly pattern</button>
        </div>

        <DutyEditor
            v-if="editor"
            :key="editor.key"
            :targets="editor.targets"
            :anchor="editor.anchor"
            :sheet="phone"
            :sheet-width="sheetWidth"
            :repeat="repeatWeekly"
            :mode="editor.mode"
            @close="editor = null"
            @apply="applyEditor"
        />
    </div>
</template>

<script setup>
import { computed, defineComponent, h, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useToast } from 'vue-toastification'
import { addDays, clock, fromTo, initials, parseDate, staffColour } from '../AppointmentCalendar/calendar.js'
import { errorMessage, pageConfig, rosterApi } from './api.js'
import DutyEditor from './DutyEditor.vue'
import RosterCell from './RosterCell.vue'
import { clone, coverage, dutyOf, hoursOf, hoursText, isWorkingAt, resolve, sameDuty, signature, tidy } from './roster.js'

const WEEKDAYS = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec']

/** The week's hours next to a person: total, share of the salon's open hours, days off. */
const HoursSummary = defineComponent({
    props: { minutes: Number, open: Number, off: Number },
    setup: (props) => () =>
        h('div', { class: 'hc' }, [
            h('div', { class: 'v' }, hoursText(props.minutes)),
            h('div', { class: 'm', title: `${Math.round((props.minutes / Math.max(1, props.open)) * 100)}% of the salon's open hours` }, [h('i', { style: { width: `${Math.min(100, (props.minutes / Math.max(1, props.open)) * 100)}%` } })]),
            h('div', { class: 's' }, props.off ? `${props.off} day${props.off === 1 ? '' : 's'} off` : 'No days off'),
        ]),
})

const toast = useToast()
const canEdit = Boolean(pageConfig.can?.edit)
const today = pageConfig.today

const root = ref(null)
const grid = ref(null)
const gapsBox = ref(null)
const width = ref(1200)
const phone = computed(() => width.value < 720)
const sheetWidth = computed(() => Math.min(window.innerWidth, 560))

const data = ref(null)
const failed = ref('')
const busy = ref(false)
const saving = ref(false)
/** Seven days from ?week=YYYY-MM-DD (the salon calendar links here), else from today. */
const weekStartIso = ref(pageConfig.week || today)
const draft = ref({})
const saved = ref({})
const anim = ref(true)
const scrolledX = ref(false)

const category = ref('all')
const query = ref('')
const grouped = ref(false)
const selecting = ref(false)
const selected = reactive(new Set())
const repeatWeekly = ref(false)
const editor = ref(null)
const menu = ref(null)
const hot = ref(new Set())
const flashDate = ref(null)
const phoneView = ref('day')
const phoneDate = ref(pageConfig.week || today)
const phonePersonId = ref(null)
const nowMinute = ref(minuteNow())

function minuteNow() {
    const now = new Date()
    return now.getHours() * 60 + now.getMinutes()
}

/* ── loading ─────────────────────────────────────────────────────────── */
let requestId = 0
async function load(week) {
    const id = ++requestId
    busy.value = true
    failed.value = ''
    try {
        const payload = await rosterApi.week(week)
        if (id !== requestId) return
        take(payload)
    } catch (error) {
        if (id === requestId) failed.value = errorMessage(error, 'Please check your connection and try again.')
    } finally {
        if (id === requestId) busy.value = false
    }
}

function take(payload) {
    const people = Object.fromEntries(payload.staff.map((p) => [p.id, { pattern: p.pattern, dates: Array.isArray(p.dates) ? {} : p.dates }]))
    data.value = payload
    weekStartIso.value = payload.week
    saved.value = clone(people)
    draft.value = clone(people)
    anim.value = true
    setTimeout(() => (anim.value = false), 900)
    if (!payload.days.some((d) => d.date === phoneDate.value)) phoneDate.value = payload.days.find((d) => d.date === today)?.date ?? payload.days[0].date
}

function goWeek(step) {
    if (changes.value && !window.confirm('You have changes that are not saved. Leave this week and lose them?')) return
    stopSelecting()
    editor.value = null
    load(step === 0 ? today : addDays(weekStartIso.value, step * 7))
}

/* ── the week ────────────────────────────────────────────────────────── */
const days = computed(() => data.value?.days ?? [])
const categories = computed(() => data.value?.categories ?? [])
const dayOf = (date) => days.value.find((d) => d.date === date)
const people = computed(() => (data.value?.staff ?? []).map((p) => ({ ...p, ...(draft.value[p.id] ?? { pattern: p.pattern, dates: {} }) })))
const savedPeople = computed(() => Object.fromEntries((data.value?.staff ?? []).map((p) => [p.id, { ...p, ...(saved.value[p.id] ?? {}) }])))
const states = computed(() => {
    const map = {}
    people.value.forEach((p) => days.value.forEach((d) => (map[`${p.id}|${d.date}`] = resolve(p, d))))
    return map
})
const stateOf = (person, day) => states.value[`${person.id}|${day.date}`] ?? resolve(person, day)
const isDirty = (person, day) => signature(stateOf(person, day)) !== signature(resolve(savedPeople.value[person.id], day))

const isThisWeek = computed(() => days.value[0]?.date === today)
const hasToday = computed(() => days.value.some((d) => d.date === today))
const rangeLabel = computed(() => {
    if (!days.value.length) return '…'
    const a = parseDate(days.value[0].date)
    const z = parseDate(days.value[6].date)
    return `${a.getDate()} ${MONTHS[a.getMonth()]} – ${z.getDate()} ${MONTHS[z.getMonth()]} ${z.getFullYear()}`
})
const weekNote = computed(() => (busy.value ? 'Loading…' : isThisWeek.value ? 'Next 7 days' : hasToday.value ? 'Includes today' : weekStartIso.value < today ? 'Past days' : 'Upcoming days'))
const dayNumber = (day) => parseDate(day.date).getDate()
const monthName = (day) => MONTHS[parseDate(day.date).getMonth()]
const longDay = (day) => parseDate(day.date).toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'short' })
const firstName = (person) => person.name.split(' ')[0]
const categoryNames = (person) => categories.value.filter((c) => person.categories.includes(c.id)).map((c) => c.name).join(', ')

const shown = computed(() => {
    const q = query.value.trim().toLowerCase()
    return people.value.filter((p) => (category.value === 'all' || p.categories.includes(category.value)) && (!q || p.name.toLowerCase().includes(q)))
})
const rows = computed(() => {
    if (!grouped.value || !categories.value.length) return shown.value.map((person) => ({ key: `p${person.id}`, person }))
    const list = []
    categories.value.forEach((c) => {
        const members = shown.value.filter((p) => p.categories.includes(c.id))
        if (!members.length) return
        list.push({ key: `g${c.id}`, group: c.name, colour: staffColour(c.id + 3), note: `${members.length} staff` })
        members.forEach((person) => list.push({ key: `g${c.id}p${person.id}`, person }))
    })
    const rest = shown.value.filter((p) => !p.categories.length)
    if (rest.length) {
        list.push({ key: 'g0', group: 'Any service', colour: '#94a3b8', note: `${rest.length} staff · not mapped in Service Staff` })
        rest.forEach((person) => list.push({ key: `g0p${person.id}`, person }))
    }
    return list
})

const cover = computed(() => Object.fromEntries(days.value.map((d) => [d.date, coverage(people.value, d, categories.value)])))
const allGaps = computed(() => days.value.flatMap((d) => cover.value[d.date].gaps))
const gapDays = computed(() => new Set(allGaps.value.map((g) => g.date)).size)
const listedGaps = computed(() => (phone.value ? allGaps.value.filter((g) => g.date === phoneDay.value?.date) : allGaps.value))
const heat = (slot) => Math.min(1, (slot.n / Math.max(1, people.value.length)) * 1.6).toFixed(2)
const gapTitle = (day) => cover.value[day.date].gaps.map((g) => `${g.category ? g.category.name : 'Nobody'} ${fromTo(g.from, g.to)}`).join(', ') || 'Fully covered'

const weekMinutes = (person) => days.value.reduce((sum, d) => sum + (stateOf(person, d).kind === 'on' ? stateOf(person, d).minutes : 0), 0)
const offCount = (person) => days.value.filter((d) => stateOf(person, d).kind === 'off').length
const openMinutes = computed(() => days.value.reduce((sum, d) => sum + (hoursOf(d) ? hoursOf(d).close - hoursOf(d).open : 0), 0))
const totalMinutes = computed(() => people.value.reduce((sum, p) => sum + weekMinutes(p), 0))
const coverShare = computed(() => totalMinutes.value / Math.max(1, openMinutes.value * people.value.length))
const todayDay = computed(() => dayOf(today))
const onNow = computed(() => (todayDay.value ? people.value.filter((p) => isWorkingAt(stateOf(p, todayDay.value), nowMinute.value)).length : 0))
const workingToday = computed(() => (todayDay.value ? people.value.filter((p) => stateOf(p, todayDay.value).kind === 'on').length : 0))
const workingDays = computed(() => days.value.filter((d) => hoursOf(d)).length)
const daysOff = computed(() => people.value.reduce((sum, p) => sum + offCount(p), 0))
const oneDayChanges = computed(() => people.value.reduce((sum, p) => sum + days.value.filter((d) => p.dates[d.date]).length, 0))
const referenceDay = computed(() => (todayDay.value && hoursOf(todayDay.value) ? todayDay.value : days.value.find((d) => hoursOf(d)) ?? days.value[0]))

const phoneDay = computed(() => dayOf(phoneDate.value) ?? days.value[0])
const phonePerson = computed(() => shown.value.find((p) => p.id === phonePersonId.value) ?? shown.value[0] ?? null)
const ORDER = { on: 0, off: 1, closed: 2 }
const phoneDayPeople = computed(() => [...shown.value].sort((a, b) => ORDER[stateOf(a, phoneDay.value).kind] - ORDER[stateOf(b, phoneDay.value).kind]))

/* ── draft changes ───────────────────────────────────────────────────── */
const changedPeople = computed(() =>
    (data.value?.staff ?? []).filter((p) => {
        const a = draft.value[p.id]
        const b = saved.value[p.id]
        return JSON.stringify(a.pattern.map(tidy)) !== JSON.stringify(b.pattern.map(tidy)) || days.value.some((d) => JSON.stringify(a.dates[d.date] ?? null) !== JSON.stringify(b.dates[d.date] ?? null))
    }),
)
const changes = computed(() => {
    const cells = people.value.reduce((sum, p) => sum + days.value.filter((d) => isDirty(p, d)).length, 0)
    return cells || changedPeople.value.length
})

const key = (person, day) => `${person.id}|${day.date}`
const cellProps = (person, day) => ({
    person,
    day,
    state: stateOf(person, day),
    selected: selected.has(key(person, day)),
    dirty: isDirty(person, day),
    hot: hot.value.has(key(person, day)),
    editable: canEdit,
})

function flash(keys) {
    hot.value = new Set(keys)
    setTimeout(() => (hot.value = new Set()), 1300)
}

/** Put one duty on cells: only those dates, the weekday every week, or every working day. Closed days are left alone. */
function change(targets, duty, scope) {
    const touched = []
    let skipped = 0
    targets.forEach(({ person, day }) => {
        if (!hoursOf(day)) {
            skipped++
            return
        }
        const own = draft.value[person.id]
        if (scope === 'once') {
            if (sameDuty(duty, own.pattern[day.weekday])) delete own.dates[day.date]
            else own.dates[day.date] = tidy(duty)
        } else if (scope === 'week') {
            own.pattern[day.weekday] = tidy(duty)
            delete own.dates[day.date]
        } else {
            own.pattern = own.pattern.map((p) => (p.mode === 'off' ? p : tidy(duty)))
            delete own.dates[day.date]
            days.value.forEach((d) => touched.push(key(person, d)))
        }
        touched.push(key(person, day))
    })
    flash(touched)
    const done = targets.length - skipped
    toast.info(`${done} day${done === 1 ? '' : 's'} changed${skipped ? ` · ${skipped} closed day${skipped === 1 ? '' : 's'} left as they are` : ''} — save to publish`, { timeout: 2500 })
}

function applyEditor({ duty, scope }) {
    change(editor.value.targets, duty, scope)
    editor.value = null
    stopSelecting()
}

/* ── interaction ─────────────────────────────────────────────────────── */
function anchorFor(element) {
    if (!element || phone.value) return null
    const box = root.value.getBoundingClientRect()
    const r = element.getBoundingClientRect()
    return { x: Math.max(8, Math.min(r.left - box.left, box.width - 362)), y: r.bottom - box.top + 6, above: r.top - box.top }
}

let editorKey = 0
function openEditor(targets, element = null, mode = null) {
    menu.value = null
    editor.value = { key: ++editorKey, targets, anchor: anchorFor(element), mode }
}

function cellPicked(person, day, event) {
    if (!canEdit) return
    if (selecting.value) {
        const k = key(person, day)
        selected.has(k) ? selected.delete(k) : selected.add(k)
        return
    }
    if (!hoursOf(day)) {
        toast.info(day.holiday ? `${day.holiday}: the salon is closed. Change it in Settings → Holidays.` : 'The salon is closed that day. Change it in Settings → Working Day.')
        return
    }
    const current = editor.value
    if (current && current.targets.length === 1 && current.targets[0].person.id === person.id && current.targets[0].day.date === day.date) {
        editor.value = null
        return
    }
    openEditor([{ person, day }], event.currentTarget)
}

function toggleSet(keys) {
    const all = keys.every((k) => selected.has(k))
    keys.forEach((k) => (all ? selected.delete(k) : selected.add(k)))
}

function selectColumn(day) {
    if (!canEdit) return
    selecting.value = true
    editor.value = null
    toggleSet(shown.value.map((p) => key(p, day)))
}

function selectRow(person) {
    selecting.value = true
    editor.value = null
    menu.value = null
    toggleSet(days.value.map((d) => key(person, d)))
}

function whoClicked(person, event) {
    if (!canEdit) return
    if (selecting.value) return selectRow(person)
    if (menu.value?.person.id === person.id) {
        menu.value = null
        return
    }
    const box = root.value.getBoundingClientRect()
    const r = event.currentTarget.getBoundingClientRect()
    editor.value = null
    menu.value = { person, x: r.left - box.left + 40, y: r.bottom - box.top - 6 }
}

const hasDates = (person) => days.value.some((d) => draft.value[person.id].dates[d.date])

function copyDay(person) {
    const source = dutyOf(draft.value[person.id], referenceDay.value)
    const targets = days.value
        .filter((d) => hoursOf(d) && d.date !== referenceDay.value.date && stateOf(person, d).kind === 'on')
        .map((day) => ({ person, day }))
    menu.value = null
    if (!targets.length) return toast.info(`${firstName(person)} has no other working days this week.`)
    change(targets, source, 'once')
}

function resetWeek(person) {
    const own = draft.value[person.id]
    const touched = days.value.filter((d) => own.dates[d.date]).map((d) => key(person, d))
    days.value.forEach((d) => delete own.dates[d.date])
    menu.value = null
    flash(touched)
}

function bulk(mode) {
    const targets = []
    people.value.forEach((person) => days.value.forEach((day) => selected.has(key(person, day)) && targets.push({ person, day })))
    if (mode === 'own') return openEditor(targets, null, 'own')
    change(targets, { mode, start: null, end: null, break_start: null, break_end: null }, repeatWeekly.value ? 'week' : 'once')
    stopSelecting()
}

function toggleSelecting() {
    selecting.value ? stopSelecting() : (selecting.value = true)
    editor.value = null
    menu.value = null
}

function stopSelecting() {
    selecting.value = false
    selected.clear()
}

function escape() {
    if (editor.value) editor.value = null
    else if (menu.value) menu.value = null
    else if (selecting.value) stopSelecting()
}

function jumpToGap(date = null, toColumn = false) {
    const target = date ?? allGaps.value[0]?.date
    if (!target) return
    phoneDate.value = target
    flashDate.value = null
    requestAnimationFrame(() => (flashDate.value = target))
    setTimeout(() => (flashDate.value = null), 1700)
    if (!phone.value && grid.value) {
        const th = grid.value.querySelectorAll('thead th')[days.value.findIndex((d) => d.date === target) + 1]
        if (th) grid.value.scrollTo({ left: Math.max(0, th.offsetLeft - 240), behavior: 'smooth' })
    }
    const element = toColumn || phone.value ? root.value : date ? null : gapsBox.value
    element?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

/* ── saving ──────────────────────────────────────────────────────────── */
async function save() {
    saving.value = true
    try {
        const employees = changedPeople.value.map((p) => ({
            id: p.id,
            pattern: draft.value[p.id].pattern.map(tidy),
            dates: Object.fromEntries(days.value.map((d) => [d.date, draft.value[p.id].dates[d.date] ? tidy(draft.value[p.id].dates[d.date]) : null])),
        }))
        const response = await rosterApi.save({ week: weekStartIso.value, employees })
        take(response.data)
        anim.value = false
        toast.success(response.message)
    } catch (error) {
        toast.error(errorMessage(error))
    } finally {
        saving.value = false
    }
}

function discard() {
    draft.value = clone(saved.value)
    toast.info('Changes discarded')
}

/* ── lifecycle ───────────────────────────────────────────────────────── */
let observer = null
let ticker = null
const closeMenu = (event) => {
    if (menu.value && !event.target.closest('.rst-menu') && !event.target.closest('.who')) menu.value = null
    if (editor.value && !phone.value && !event.target.closest('.rst-ed') && !event.target.closest('.rst-cell') && !event.target.closest('.dock')) editor.value = null
}
const warnUnsaved = (event) => {
    if (!changes.value) return
    event.preventDefault()
    event.returnValue = ''
}
onMounted(() => {
    observer = new ResizeObserver(([entry]) => (width.value = entry.contentRect.width))
    observer.observe(root.value)
    width.value = root.value.clientWidth
    ticker = setInterval(() => (nowMinute.value = minuteNow()), 60000)
    document.addEventListener('mousedown', closeMenu)
    window.addEventListener('beforeunload', warnUnsaved)
    load(weekStartIso.value)
})
onBeforeUnmount(() => {
    observer?.disconnect()
    clearInterval(ticker)
    document.removeEventListener('mousedown', closeMenu)
    window.removeEventListener('beforeunload', warnUnsaved)
})
watch(phone, () => {
    editor.value = null
    menu.value = null
})
</script>
