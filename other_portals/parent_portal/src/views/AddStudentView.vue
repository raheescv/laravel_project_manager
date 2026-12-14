<script setup>
import { computed, onMounted, reactive, ref } from 'vue'

import { fetchRegistrationForm, submitRegistration } from '@/api/parent'
import AppBar from '@/components/AppBar.vue'
import LoadError from '@/components/LoadError.vue'
import { loadChildren } from '@/children'

/**
 * A signed-in parent adds a child from inside the portal. Same form and API as the
 * public registration, minus the parent's details: the API uses the signed-in
 * parent's own record, so the child is added at once when the school approves
 * automatically, and waits for the office otherwise.
 */
const FIELDS = ['first_name', 'last_name', 'qid', 'reg', 'class', 'div']

const options = ref(null)
const status = ref('loading')
const loadError = ref('')

const school = ref('')
const form = reactive({ first_name: '', last_name: '', qid: '', reg: '', class: '', div: '' })
const touched = reactive(new Set())
const serverErrors = ref({})
const busy = ref(false)
const alert = ref('')
/** { approved } from the API once the child is saved. */
const result = ref(null)

const schools = computed(() => options.value?.schools || [])
/** Settings can make a child's QID optional: blank is then fine, but a QID typed in still needs 11 digits. */
const qidRequired = computed(() => options.value?.qid_required !== false)
/** "thameem rahman" → "Thameem Rahman"; a name typed with its own capitals is kept. */
function properName(value) {
  const name = String(value || '').trim().replace(/\s+/g, ' ')
  if (name !== name.toLowerCase() && name !== name.toUpperCase()) return name
  return name.toLowerCase().replace(/(^|[\s-])(\p{L})/gu, (match, gap, letter) => gap + letter.toUpperCase())
}
const childName = computed(() => properName(`${form.first_name} ${form.last_name}`))
const childFirst = computed(() => properName(form.first_name).split(' ')[0] || 'Your child')

function problem(field) {
  if (serverErrors.value[field]) return serverErrors.value[field]
  const value = String(form[field] || '').trim()
  if (field === 'first_name') return value.length >= 2 ? '' : "Enter your child's first name."
  if (field === 'last_name') return value ? '' : "Enter your child's last name."
  if (field === 'qid') return value.length === 11 || (!value && !qidRequired.value) ? '' : value ? `A QID has 11 digits. This one has ${value.length}.` : 'Enter the QID number.'
  if (field === 'reg') return value ? '' : 'Enter the registration number.'
  if (field === 'class') return value ? '' : 'Choose a grade.'
  return value ? '' : 'Choose a class.'
}
const errorFor = (field) => (touched.has(field) ? problem(field) : '')
const schoolError = computed(() => (touched.has('school') && !school.value ? 'Choose a school.' : serverErrors.value.school || ''))

async function load() {
  status.value = 'loading'
  try {
    options.value = await fetchRegistrationForm()
    if (schools.value.length === 1) school.value = schools.value[0].value
    status.value = 'ready'
  } catch (e) {
    loadError.value = e.message
    status.value = 'error'
  }
}

function edit(field, event) {
  let value = event.target.value
  if (field === 'qid') {
    value = value
      .replace(/[٠-٩]/g, (digit) => digit.charCodeAt(0) - 0x660)
      .replace(/\D/g, '')
      .slice(0, 11)
    event.target.value = value
  }
  form[field] = value
  forget(field)
}

function choose(field, value) {
  form[field] = value
  forget(field)
  touched.add(field)
}

function forget(field) {
  if (!serverErrors.value[field]) return
  const { [field]: cleared, ...rest } = serverErrors.value
  serverErrors.value = rest
}

function focusFirstError() {
  requestAnimationFrame(() => document.querySelector('.pp-add .is-invalid, .pp-add .is-error')?.scrollIntoView({ block: 'center', behavior: 'smooth' }))
}

async function submit() {
  FIELDS.forEach((field) => touched.add(field))
  touched.add('school')
  alert.value = ''
  if (!school.value || FIELDS.some((field) => problem(field))) {
    focusFirstError()
    return
  }

  busy.value = true
  try {
    result.value = await submitRegistration({
      school: school.value,
      students: [{ name: childName.value, qid: form.qid, class: form.class, div: form.div, reg: form.reg.trim() }],
    })
    loadChildren()
    window.scrollTo({ top: 0 })
  } catch (e) {
    if (e.status === 422 && e.errors) {
      // The API names fields `students.0.reg`; the child's name is split here into first and last.
      const mapped = {}
      Object.entries(e.errors).forEach(([key, messages]) => {
        const field = key.replace(/^students\.0\./, '').replace(/^name$/, 'first_name')
        mapped[field] = messages[0]
      })
      serverErrors.value = mapped
      alert.value = mapped.parent || ''
      focusFirstError()
    } else {
      alert.value = e.status === 0 ? 'We could not reach the school. Check your connection and try again.' : e.message
    }
  } finally {
    busy.value = false
  }
}

function addAnother() {
  Object.assign(form, { first_name: '', last_name: '', qid: '', reg: '', class: '', div: '' })
  touched.clear()
  serverErrors.value = {}
  result.value = null
  window.scrollTo({ top: 0 })
}

onMounted(load)
</script>

<template>
  <AppBar :back="{ name: 'home' }" back-label="Children" title="Add a child" />

  <LoadError v-if="status === 'error'" title="We couldn't open the form" :message="loadError" @retry="load" />

  <main v-else-if="status === 'loading'" class="pp-narrow" aria-busy="true">
    <div class="pp-largetitle"><span class="pp-skel pp-skel--title"></span></div>
    <div class="pp-group"><span class="pp-skel" style="display: block; height: 220px; border-radius: 14px"></span></div>
  </main>

  <main v-else-if="result" class="pp-narrow">
    <div class="pp-lede">
      <div class="pp-hero-icon" :class="result.approved ? 'pp-hero-icon--pos' : ''"><i class="fa" :class="result.approved ? 'fa-check' : 'fa-clock-o'"></i></div>
      <h1>{{ result.approved ? `${childFirst} is added` : 'Sent to the school' }}</h1>
      <p v-if="result.approved">{{ childName }}'s card is on your portal now. You can top up and pre-order straight away.</p>
      <p v-else>The school office will check {{ childName }}'s details. The card shows up here once they approve it.</p>
    </div>
    <div class="pp-add__done">
      <RouterLink class="pp-btn pp-btn--primary" :to="{ name: 'home' }">Back to my children</RouterLink>
      <button class="pp-link" type="button" @click="addAnother">Add another child</button>
    </div>
  </main>

  <main v-else-if="!schools.length" class="pp-narrow">
    <div class="pp-lede pp-lede--empty">
      <div class="pp-hero-icon"><i class="fa fa-user-plus"></i></div>
      <h1>Adding a child isn't open</h1>
      <p>The school isn't taking new students online right now. Please contact the school office.</p>
    </div>
  </main>

  <main v-else class="pp-narrow pp-add">
    <form novalidate @submit.prevent="submit">
      <div class="pp-largetitle">
        <h1>Add a child</h1>
        <p>Fill in your child's details as they are on the QID. Your own details are already on file.</p>
      </div>

      <div v-if="alert" class="pp-alert" role="alert">
        <i class="fa fa-exclamation-circle"></i><span class="pp-alert__main">{{ alert }}</span>
      </div>

      <section v-if="schools.length > 1" class="pp-group pp-group--form">
        <h2 class="pp-group__head">School</h2>
        <div class="pp-group__body">
          <div class="pp-add__chips pp-add__chips--wide" role="radiogroup" aria-label="School">
            <button v-for="tile in schools" :key="tile.value" class="pp-chip" type="button" role="radio" :aria-checked="school === tile.value" :aria-pressed="school === tile.value" @click="school = tile.value">
              {{ tile.name || tile.place }}
            </button>
          </div>
          <p v-if="schoolError" class="pp-group__foot is-error" role="alert"><i class="fa fa-exclamation-circle"></i>{{ schoolError }}</p>
        </div>
      </section>

      <section class="pp-group pp-group--form">
        <h2 class="pp-group__head">Child</h2>
        <div class="pp-group__body pp-add__grid">
          <div v-for="field in [
              { key: 'first_name', label: 'First name', autocomplete: 'off', max: 50 },
              { key: 'last_name', label: 'Last name', autocomplete: 'off', max: 49 },
              { key: 'qid', label: qidRequired ? 'QID number' : 'QID number (optional)', inputmode: 'numeric', max: 20, dir: 'ltr', placeholder: '11 digits' },
              { key: 'reg', label: 'Registration number', max: 30, dir: 'ltr', placeholder: 'From the school' },
            ]"
            :key="field.key"
            class="pp-add__field"
          >
            <label class="pp-field" :class="{ 'is-invalid': errorFor(field.key) }">
            <span class="pp-field__body">
              <span class="pp-field__label">{{ field.label }}</span>
              <input
                class="pp-input"
                :value="form[field.key]"
                :inputmode="field.inputmode"
                :dir="field.dir"
                :maxlength="field.max"
                :placeholder="field.placeholder || 'As on the QID'"
                autocomplete="off"
                :aria-invalid="errorFor(field.key) ? 'true' : 'false'"
                @input="edit(field.key, $event)"
                @blur="form[field.key] && touched.add(field.key)"
              />
            </span>
            </label>
            <p v-if="errorFor(field.key)" class="pp-group__foot is-error" role="alert"><i class="fa fa-exclamation-circle"></i>{{ errorFor(field.key) }}</p>
          </div>
        </div>
      </section>

      <section class="pp-group pp-group--form">
        <h2 class="pp-group__head">Grade</h2>
        <div class="pp-group__body">
          <div class="pp-add__chips" role="radiogroup" aria-label="Grade">
            <button v-for="value in options.classes" :key="value" class="pp-chip" type="button" role="radio" :aria-checked="form.class === value" :aria-pressed="form.class === value" @click="choose('class', value)">{{ value }}</button>
          </div>
          <p v-if="errorFor('class')" class="pp-group__foot is-error" role="alert"><i class="fa fa-exclamation-circle"></i>{{ errorFor('class') }}</p>
        </div>
      </section>

      <section class="pp-group pp-group--form">
        <h2 class="pp-group__head">Class</h2>
        <div class="pp-group__body">
          <div class="pp-add__chips" role="radiogroup" aria-label="Class">
            <button v-for="value in options.divisions" :key="value" class="pp-chip" type="button" role="radio" :aria-checked="form.div === value" :aria-pressed="form.div === value" @click="choose('div', value)">{{ value }}</button>
          </div>
          <p v-if="errorFor('div')" class="pp-group__foot is-error" role="alert"><i class="fa fa-exclamation-circle"></i>{{ errorFor('div') }}</p>
        </div>
      </section>

      <div class="pp-auth__actions">
        <button class="pp-btn pp-btn--primary" :class="{ 'is-busy': busy }" type="submit" :disabled="busy">
          <span v-if="busy" class="pp-spinner pp-spinner--sm" aria-hidden="true"></span><i v-else class="fa fa-user-plus"></i>{{ busy ? 'Adding…' : 'Add child' }}
        </button>
      </div>
    </form>
  </main>
</template>
