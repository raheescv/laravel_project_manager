<script setup>
import { computed, nextTick, onMounted, reactive, ref } from 'vue'

import { fetchRegistrationForm, submitRegistration } from '@/api/parent'
import '@/assets/register.css'
import BrandLogo from '@/components/BrandLogo.vue'
import RegisterField from '@/components/RegisterField.vue'
import ThemeToggle from '@/components/ThemeToggle.vue'
import { brand } from '@/brand'
import { school } from '@/school'
import { session } from '@/session'

/**
 * The public form a new parent fills in: school, their own details, then each
 * child. Usually nothing here signs anyone in: the parent's portal link comes by
 * email. When the school lets parents choose their password on the form, a new
 * parent approved on the spot gets a sign-in back and lands in the portal.
 */
const PARENT_FIELDS = ['first_name', 'last_name', 'qid', 'phone', 'email']
const PASSWORD_FIELDS = ['password', 'password_confirmation']
const STUDENT_FIELDS = ['first_name', 'last_name', 'qid', 'class', 'div', 'reg']
const ORDINALS = ['First', 'Second', 'Third', 'Fourth', 'Fifth', 'Sixth']

const blankStudent = () => ({ first_name: '', last_name: '', qid: '', class: '', div: '', reg: '' })
/** The API keeps one student name, too: first and last joined. */
const studentName = (student) => `${student.first_name} ${student.last_name}`.trim()

const options = ref(null)
/** A background photo from Settings (or the build); without one the form sits on the plain page. */
const hasPhoto = computed(() => Boolean(school.registrationPhoto || brand.registrationPhoto))
const loadError = ref('')

const step = ref(1)
const reached = ref(1)
// The picked school is a branch: its id goes to the API, its name is what the parent reads.
const chosenSchool = ref('')
const schoolName = computed(() => {
  const tile = options.value?.schools.find((school) => school.value === chosenSchool.value)
  return tile?.name || tile?.place || ''
})
/** A tenant with a single school: it is picked already, and the first page just confirms it. */
const onlySchool = computed(() => (options.value?.schools.length === 1 ? options.value.schools[0] : null))
const parent = reactive({ first_name: '', last_name: '', qid: '', phone: '', email: '', password: '', password_confirmation: '' })
/** The API keeps one name: first and last joined. */
const parentName = computed(() => properName(`${parent.first_name} ${parent.last_name}`))
const students = ref([blankStudent()])
const open = ref(0)
const removed = ref(null)
const touched = reactive(new Set())
const serverErrors = ref({})
const sending = ref(false)
const alert = ref('')
const done = ref(false)
/** What the API said about the form: { approved, email, existing_parent, password_set, session }. */
const result = ref(null)
const botField = ref('')
const panel = ref(null)
const doneCard = ref(null)

/** Settings can let a new parent choose their portal password here; a signed-in parent already has one. */
const asksPassword = computed(() => Boolean(options.value?.password_on_form) && !session.signedIn)
const parentPaths = computed(() => [...PARENT_FIELDS, ...(asksPassword.value ? PASSWORD_FIELDS : [])].map((field) => `parent.${field}`))
const studentPaths = (index) => STUDENT_FIELDS.map((field) => `s.${index}.${field}`)

const goLabel = computed(() => {
  if (sending.value) return 'Sending…'
  if (step.value !== 3) return 'Continue'
  return students.value.length > 1 ? `Submit ${students.value.length} students` : 'Submit registration'
})
/**
 * "thameem rahman" or "THAMEEM RAHMAN" → "Thameem Rahman", as the server saves it.
 * A name typed with its own capitals ("McDonald") is kept as typed.
 */
function properName(value) {
  const name = String(value || '').trim().replace(/\s+/g, ' ')
  if (name !== name.toLowerCase() && name !== name.toUpperCase()) return name
  return name.toLowerCase().replace(/(^|[\s-])(\p{L})/gu, (match, gap, letter) => gap + letter.toUpperCase())
}

const firstName = computed(() => properName(parent.first_name).split(' ')[0])
/** The first page carries the big title, so the header leaves out its own label there. */
const firstPage = computed(() => step.value === 1 && !done.value)

async function loadForm() {
  loadError.value = ''
  try {
    options.value = await fetchRegistrationForm()
    if (onlySchool.value) chosenSchool.value = onlySchool.value.value
  } catch (error) {
    loadError.value = error.message
  }
}

onMounted(loadForm)

function read(path) {
  const [group, key, field] = path.split('.')
  return group === 'parent' ? parent[key] : students.value[+key][field]
}

function write(path, value) {
  const [group, key, field] = path.split('.')
  if (group === 'parent') parent[key] = value
  else students.value[+key][field] = value
}

/** Settings can make the parent's and each child's QID optional: blank is then fine, but a QID typed in still needs 11 digits. */
const parentQidRequired = computed(() => options.value?.parent_qid_required !== false)
const studentQidRequired = computed(() => options.value?.qid_required !== false)
const parentQidLabel = computed(() => (parentQidRequired.value ? 'QID number' : 'QID number (optional)'))
const studentQidLabel = computed(() => (studentQidRequired.value ? 'QID number' : 'QID number (optional)'))

function checkQid(value, required = true) {
  if (!value) return required ? 'Enter the QID number.' : ''
  return value.length === 11 ? '' : `A QID has 11 digits. This one has ${value.length}.`
}

function problem(path) {
  if (serverErrors.value[path]) return serverErrors.value[path]
  const [group, key, field] = path.split('.')
  if (group === 'parent' && key === 'password') return String(parent.password).length >= 8 ? '' : 'Use at least 8 characters.'
  if (group === 'parent' && key === 'password_confirmation') return parent.password_confirmation === parent.password ? '' : 'The two passwords do not match.'
  const value = String(read(path) ?? '').trim()

  if (group === 'parent') {
    if (key === 'first_name') return value.length >= 2 ? '' : 'Enter your first name.'
    if (key === 'last_name') return value ? '' : 'Enter your last name.'
    if (key === 'qid') return checkQid(value, parentQidRequired.value)
    if (key === 'phone') return /^\d{8}$/.test(value) ? '' : 'Enter your 8-digit mobile number.'
    return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value) ? '' : 'Enter a full email, like name@example.com.'
  }

  const index = +key
  const twin = (name) => students.value.some((student, i) => i !== index && String(student[name]).trim() === value)
  if (field === 'first_name') return value.length >= 2 ? '' : "Enter your child's first name."
  if (field === 'last_name') return value ? '' : "Enter your child's last name."
  if (field === 'qid') return checkQid(value, studentQidRequired.value) || (value && twin('qid') ? 'You already added a child with this QID.' : '')
  if (field === 'class') return value ? '' : 'Choose a grade.'
  if (field === 'div') return value ? '' : 'Choose a class.'
  if (!value) return 'Enter the registration number.'
  return twin('reg') ? 'You already added a child with this number.' : ''
}

const errorFor = (path) => (touched.has(path) ? problem(path) : '')
const isOk = (path) => read(path) !== '' && !problem(path)
const countFor = (path) => (read(path) ? `${read(path).length}/11` : '')

function digitsOf(value) {
  return value
    .replace(/[٠-٩]/g, (digit) => digit.charCodeAt(0) - 0x660)
    .replace(/[۰-۹]/g, (digit) => digit.charCodeAt(0) - 0x6f0)
    .replace(/\D/g, '')
}

function localMobile(digits) {
  return (digits.length > 8 && digits.startsWith('974') ? digits.slice(3) : digits).slice(0, 8)
}

function initials(name) {
  const parts = String(name).trim().split(/\s+/).filter(Boolean)
  return parts.length ? (parts[0][0] + (parts.length > 1 ? parts[parts.length - 1][0] : '')).toUpperCase() : ''
}

function gradeText(student) {
  return /^\d+$/.test(student.class) ? `Grade ${student.class}` : student.class
}

function classText(student) {
  return [gradeText(student), student.div].filter(Boolean).join(' · ')
}

function hasProblems(index) {
  return studentPaths(index).some((path) => problem(path))
}

function rowDetail(student, index) {
  if (hasProblems(index)) return 'Some details are missing. Tap to finish.'
  return [classText(student), student.reg ? `Reg ${student.reg}` : ''].filter(Boolean).join(' · ')
}

function clearServerError(path) {
  if (!serverErrors.value[path]) return
  const { [path]: cleared, ...rest } = serverErrors.value
  serverErrors.value = rest
}

function edit(path, event) {
  const input = event.target
  if (path.endsWith('.qid')) input.value = digitsOf(input.value).slice(0, 11)
  if (path.endsWith('.phone')) input.value = localMobile(digitsOf(input.value))
  write(path, input.value)
  clearServerError(path)
  if (path === 'parent.password_confirmation') clearServerError('parent.password')
  if (path.endsWith('.qid') && input.value.length === 11) touched.add(path)
  if (path.endsWith('.phone') && input.value.length === 8) touched.add(path)
}

function leave(path) {
  if (String(read(path)).trim() !== '') touched.add(path)
  if (path === 'parent.password' && parent.password_confirmation) touched.add('parent.password_confirmation')
}

function choose(path, value) {
  write(path, value)
  clearServerError(path)
  touched.add(path)
}

function goTo(target) {
  step.value = target
  reached.value = Math.max(reached.value, target)
  window.scrollTo({ top: 0 })
  nextTick(() => panel.value?.focus({ preventScroll: true }))
}

function pickSchool(value) {
  chosenSchool.value = value
  setTimeout(() => goTo(2), 240)
}

/** Shows the errors on these fields and takes the parent to the first. True when any is wrong. */
function failOn(paths) {
  paths.forEach((path) => touched.add(path))
  const first = paths.find((path) => problem(path))
  if (!first) return false

  nextTick(() => {
    const field = document.querySelector(`[data-field="${first}"]`)
    field?.scrollIntoView({ block: 'center', behavior: 'smooth' })
    const input = field?.querySelector('input, select')
    if (input && input.type !== 'radio') input.focus({ preventScroll: true })
  })
  return true
}

function openStudent(index) {
  open.value = index
  removed.value = null
}

function switchTo(index) {
  if (!failOn(studentPaths(open.value))) openStudent(index)
}

function addStudent() {
  if (failOn(studentPaths(open.value))) return
  students.value.push(blankStudent())
  open.value = students.value.length - 1
  removed.value = null
  nextTick(() => document.querySelector('.srx-open')?.scrollIntoView({ block: 'start', behavior: 'smooth' }))
}

function removeStudent(index) {
  removed.value = { student: students.value[index], at: index }
  students.value.splice(index, 1)
  if (!students.value.length) students.value.push(blankStudent())
  open.value = Math.min(open.value > index ? open.value - 1 : open.value, students.value.length - 1)
}

function undoRemove() {
  students.value.splice(removed.value.at, 0, removed.value.student)
  open.value = removed.value.at
  removed.value = null
}

function next() {
  if (step.value === 1) {
    if (chosenSchool.value) goTo(2)
    return
  }
  if (step.value === 2) {
    if (!failOn(parentPaths.value)) goTo(3)
    return
  }
  if (failOn(studentPaths(open.value))) return
  const wrong = students.value.findIndex((_, index) => hasProblems(index))
  if (wrong >= 0) {
    openStudent(wrong)
    failOn(studentPaths(wrong))
    return
  }
  send()
}

async function send() {
  if (sending.value) return
  sending.value = true
  alert.value = ''
  try {
    const password = asksPassword.value ? { password: parent.password, password_confirmation: parent.password_confirmation } : {}
    result.value = await submitRegistration({
      school: chosenSchool.value,
      parent: { name: parentName.value, qid: parent.qid, phone: parent.phone, email: parent.email, ...password },
      students: students.value.map(({ first_name, last_name, ...student }) => ({ ...student, name: properName(`${first_name} ${last_name}`) })),
      contact_ref: botField.value,
    })
    if (result.value?.session) session.start(result.value.session, true)
    done.value = true
    window.scrollTo({ top: 0 })
    nextTick(() => doneCard.value?.focus({ preventScroll: true }))
  } catch (error) {
    if (error.status === 422 && error.errors) applyServerErrors(error.errors)
    else if (error.status === 429) alert.value = 'Too many tries from this connection. Please wait a minute and press Submit again.'
    else if (error.status === 0) alert.value = 'We could not reach the school. Check your connection and press Submit again. Your details are still here.'
    else alert.value = 'We could not save this just now. Your details are still here, so please try again.'
  } finally {
    sending.value = false
  }
}

/** The server's `students.0.reg` is this form's `s.0.reg`; each error goes on its own field. */
function applyServerErrors(errors) {
  const mapped = {}
  Object.entries(errors).forEach(([key, messages]) => {
    mapped[key.replace(/^students\./, 's.').replace(/^parent\.name$/, 'parent.first_name').replace(/^(s\.\d+)\.name$/, '$1.first_name')] = messages[0]
  })

  if (mapped.school) {
    goTo(1)
    alert.value = 'Please choose your school again.'
    return
  }

  serverErrors.value = mapped
  const paths = Object.keys(mapped)
  const parentErrors = paths.filter((path) => path.startsWith('parent.'))
  if (parentErrors.length) {
    goTo(2)
    failOn(parentErrors)
    return
  }

  const student = paths.map((path) => path.split('.')).find((parts) => parts[0] === 's' && parts.length === 3)
  if (!student) {
    alert.value = mapped.students || 'Please check the details and try again.'
    return
  }
  openStudent(+student[1])
  failOn(studentPaths(+student[1]))
}

/** Enter moves to the next box instead of sending the form half-filled. */
function enterMovesOn(event) {
  if (event.target.tagName !== 'INPUT' || event.target.type === 'radio') return
  event.preventDefault()
  const inputs = [...panel.value.querySelectorAll('input[data-path]')]
  const following = inputs[inputs.indexOf(event.target) + 1]
  if (following) following.focus()
  else event.target.blur()
}
</script>

<template>
  <div class="srx" :class="{ 'srx--photo': hasPhoto }">
    <div class="srx-page">
      <header class="srx-head">
        <div class="srx-brand">
          <BrandLogo class="srx-logo" plate />
          <span v-if="!firstPage">Student registration</span>
        </div>
        <nav v-if="options?.schools.length && !done" class="srx-steps" aria-label="Progress">
          <button
            v-for="(label, index) in ['School', 'Parent', 'Students']"
            :key="label"
            type="button"
            class="srx-step"
            :class="{ 'is-on': index + 1 === step, 'is-done': index + 1 < step }"
            :disabled="index + 1 > reached || index + 1 === step"
            :aria-current="index + 1 === step ? 'step' : undefined"
            @click="goTo(index + 1)"
          >
            <i><span v-if="index + 1 < step" class="fa fa-check"></span><template v-else>{{ index + 1 }}</template></i>{{ label }}
          </button>
        </nav>
        <ThemeToggle />
      </header>

      <main class="srx-card" :class="{ 'srx-card--wide': step === 3 && !done && options?.schools.length }">
        <div v-if="loadError" class="srx-closed">
          <i class="fa fa-exclamation-circle"></i>
          <h1>We couldn't open the form</h1>
          <p class="srx-sub">{{ loadError }}</p>
          <button type="button" class="srx-btn srx-btn--back" @click="loadForm">Try again</button>
        </div>

        <div v-else-if="!options" class="srx-closed" role="status" aria-label="Loading">
          <span class="srx-loader" aria-hidden="true"></span>
        </div>

        <div v-else-if="!options.schools.length" class="srx-closed">
          <i class="fa fa-clock-o"></i>
          <h1>Registration isn't open yet</h1>
          <p class="srx-sub">Please check back soon, or contact the school office.</p>
        </div>

        <div v-else-if="done" ref="doneCard" class="srx-done" tabindex="-1">
          <div class="srx-done__ic"><i class="fa fa-check"></i></div>
          <h1>Registration received</h1>
          <p class="srx-sub">Thank you, {{ firstName }}. Your details are with the {{ schoolName }} office.</p>
          <div class="srx-slip">
            <div class="srx-slip__row"><span>School</span><b>{{ schoolName }}</b></div>
            <div v-for="(student, index) in students" :key="index" class="srx-slip__row">
              <span>{{ classText(student) }}</span><b>{{ properName(studentName(student)) }}</b>
            </div>
          </div>
          <p v-if="result?.session" class="srx-next srx-next--sent">
            <i class="fa fa-check-circle"></i>
            <span>Your parent portal is ready and you are signed in. Next time, sign in with your mobile number <b dir="ltr">{{ parent.phone }}</b> or your email <b dir="ltr">{{ parent.email }}</b>, and the password you chose.</span>
          </p>
          <p v-else-if="result?.approved && result.email" class="srx-next srx-next--sent">
            <i class="fa fa-envelope"></i>
            <span>Confirmation mail has been sent to <b>{{ result.email }}</b>. Please follow the link in it to set your password.</span>
          </p>
          <p v-else-if="result?.approved" class="srx-next srx-next--sent">
            <i class="fa fa-check-circle"></i>
            <span>{{ students.length > 1 ? 'They are' : `${studentName(students[0]).split(/\s+/)[0]} is` }} on your parent portal now.{{ session.signedIn ? ' You can top up and pre-order straight away.' : ' Sign in with your usual password to see them.' }}</span>
          </p>
          <p v-else-if="result?.existing_parent" class="srx-next">
            <i class="fa fa-info-circle"></i>
            <span>This mobile number already has a parent portal account. The office will check the registration and add the {{ students.length > 1 ? 'children' : 'child' }} to that account. Sign in with its existing password; no new link is sent.</span>
          </p>
          <p v-else-if="result?.password_set" class="srx-next">
            <i class="fa fa-info-circle"></i>
            <span>Once the office has checked them, you can sign in with your mobile number <b dir="ltr">{{ parent.phone }}</b> or your email <b dir="ltr">{{ parent.email }}</b>, and the password you chose.</span>
          </p>
          <p v-else class="srx-next">
            <i class="fa fa-info-circle"></i>
            <span>Once the office has checked them, we'll email <b>{{ parent.email }}</b> a link to set your parent portal password.</span>
          </p>
          <RouterLink class="srx-btn srx-btn--go srx-done__link" :to="{ name: session.signedIn ? 'home' : 'login' }">
            <span>{{ result?.session ? 'Go to my parent portal' : session.signedIn ? 'Back to my children' : 'Go to sign in' }}</span><i class="fa fa-arrow-right"></i>
          </RouterLink>
        </div>

        <template v-else>
          <form novalidate autocomplete="on" @submit.prevent @keydown.enter="enterMovesOn">
            <div class="srx-trap" aria-hidden="true">
              <label for="contact_ref">Leave this empty</label>
              <input id="contact_ref" v-model="botField" type="text" tabindex="-1" autocomplete="off" />
            </div>

            <section :key="step" ref="panel" class="srx-panel" tabindex="-1">
              <template v-if="step === 1">
                <h1 class="srx-title" :class="{ 'is-centred': onlySchool }">Student Registration</h1>
                <template v-if="onlySchool">
                  <div class="srx-solo">
                    <h2>Which school?</h2>
                    <p class="srx-sub">This form is for the school below. Press Continue to add your details.</p>
                  </div>
                </template>
                <template v-else>
                  <h2>Which school?</h2>
                  <p class="srx-sub">Tap your child's school to begin. If your children go to different schools, send one form for each school.</p>
                </template>
                <div class="srx-schools" :class="{ 'srx-schools--one': onlySchool }">
                  <label v-for="tile in options.schools" :key="tile.value" class="srx-school">
                    <input type="radio" name="school" :value="tile.value" :checked="chosenSchool === tile.value" @change="pickSchool(tile.value)" />
                    <span class="srx-school__mono">{{ tile.initial }}</span>
                    <span class="srx-school__tx">
                      <small v-if="tile.group">{{ tile.group }}</small>
                      <b>{{ tile.place }}</b>
                    </span>
                    <span class="srx-school__go"><i class="fa" :class="onlySchool ? 'fa-check' : 'fa-angle-right'"></i></span>
                  </label>
                </div>
              </template>

              <template v-else-if="step === 2">
                <h1>Parent details</h1>
                <p class="srx-sub">Please fill in every box. Your mobile number will be your sign-in for the parent portal.</p>
                <div class="srx-fields srx-fields--two">
                  <RegisterField id="p_first_name" path="parent.first_name" label="First name" :value="parent.first_name" :error="errorFor('parent.first_name')" :ok="isOk('parent.first_name')" autocomplete="given-name" enterkeyhint="next" maxlength="50" placeholder="As on your QID" @edit="edit('parent.first_name', $event)" @leave="leave('parent.first_name')" />
                  <RegisterField id="p_last_name" path="parent.last_name" label="Last name" :value="parent.last_name" :error="errorFor('parent.last_name')" :ok="isOk('parent.last_name')" autocomplete="family-name" enterkeyhint="next" maxlength="49" placeholder="As on your QID" @edit="edit('parent.last_name', $event)" @leave="leave('parent.last_name')" />
                  <RegisterField id="p_qid" path="parent.qid" :label="parentQidLabel" dir="ltr" :value="parent.qid" :error="errorFor('parent.qid')" :ok="isOk('parent.qid')" :count="countFor('parent.qid')" inputmode="numeric" autocomplete="off" enterkeyhint="next" maxlength="20" placeholder="11 digits" @edit="edit('parent.qid', $event)" @leave="leave('parent.qid')" />
                  <RegisterField id="p_phone" path="parent.phone" label="Mobile number" prefix="+974" :value="parent.phone" :error="errorFor('parent.phone')" :ok="isOk('parent.phone')" type="tel" inputmode="numeric" autocomplete="tel-national" enterkeyhint="next" maxlength="16" placeholder="5512 3456" @edit="edit('parent.phone', $event)" @leave="leave('parent.phone')" />
                  <RegisterField id="p_email" path="parent.email" label="Email" dir="ltr" wide :help="asksPassword ? 'For messages from the school, and a link if you forget your password.' : 'We\'ll send your portal sign-in link here.'" :value="parent.email" :error="errorFor('parent.email')" :ok="isOk('parent.email')" type="email" inputmode="email" autocomplete="email" autocapitalize="none" :enterkeyhint="asksPassword ? 'next' : 'done'" maxlength="150" placeholder="name@example.com" @edit="edit('parent.email', $event)" @leave="leave('parent.email')" />
                  <template v-if="asksPassword">
                    <RegisterField id="p_password" path="parent.password" label="Choose a password" dir="ltr" help="At least 8 characters. You'll use it with your mobile number to sign in." :value="parent.password" :error="errorFor('parent.password')" :ok="isOk('parent.password')" revealable autocomplete="new-password" autocapitalize="none" enterkeyhint="next" maxlength="100" @edit="edit('parent.password', $event)" @leave="leave('parent.password')" />
                    <RegisterField id="p_password_confirmation" path="parent.password_confirmation" label="Type it again" dir="ltr" :value="parent.password_confirmation" :error="errorFor('parent.password_confirmation')" :ok="isOk('parent.password_confirmation')" revealable autocomplete="new-password" autocapitalize="none" enterkeyhint="done" maxlength="100" @edit="edit('parent.password_confirmation', $event)" @leave="leave('parent.password_confirmation')" />
                  </template>
                </div>
              </template>

              <template v-else>
                <h1>Your children</h1>
                <p class="srx-sub">Add each child who goes to this school.</p>
                <div class="srx-sum">
                  <button type="button" @click="goTo(1)"><i class="fa fa-map-marker"></i><span>{{ schoolName }}</span><em>Change</em></button>
                  <button type="button" @click="goTo(2)"><i class="fa fa-user"></i><span>{{ parentName }}</span><em>Change</em></button>
                </div>

                <div class="srx-kids">
                  <template v-for="(student, index) in students" :key="index">
                    <div v-if="index === open" class="srx-open">
                      <div v-if="students.length > 1" class="srx-open__top">
                        <b>{{ ORDINALS[index] || `Student ${index + 1}:` }} child</b>
                        <button type="button" class="srx-link" @click="removeStudent(index)">Remove</button>
                      </div>
                      <div class="srx-open__body">
                        <aside class="srx-pass" aria-hidden="true">
                          <div class="srx-pass__top">{{ schoolName }}</div>
                          <div class="srx-pass__av">
                            <template v-if="initials(studentName(student))">{{ initials(studentName(student)) }}</template>
                            <i v-else class="fa fa-graduation-cap"></i>
                          </div>
                          <div class="srx-pass__info">
                            <div class="srx-pass__name" :class="{ 'is-empty': !studentName(student) }">{{ properName(studentName(student)) || "Your child's name" }}</div>
                          </div>
                          <div class="srx-pass__tiles">
                            <div><small>Grade</small><b>{{ student.class || '—' }}</b></div>
                            <div><small>Class</small><b>{{ student.div || '—' }}</b></div>
                          </div>
                          <div class="srx-pass__bar"></div>
                          <div v-if="student.reg" class="srx-pass__reg">{{ student.reg }}</div>
                        </aside>

                        <div class="srx-fields srx-fields--two">
                          <RegisterField :id="`s_first_name_${index}`" :path="`s.${index}.first_name`" label="First name" :value="student.first_name" :error="errorFor(`s.${index}.first_name`)" :ok="isOk(`s.${index}.first_name`)" autocomplete="off" enterkeyhint="next" maxlength="50" placeholder="As on the QID" @edit="edit(`s.${index}.first_name`, $event)" @leave="leave(`s.${index}.first_name`)" />
                          <RegisterField :id="`s_last_name_${index}`" :path="`s.${index}.last_name`" label="Last name" :value="student.last_name" :error="errorFor(`s.${index}.last_name`)" :ok="isOk(`s.${index}.last_name`)" autocomplete="off" enterkeyhint="next" maxlength="49" placeholder="As on the QID" @edit="edit(`s.${index}.last_name`, $event)" @leave="leave(`s.${index}.last_name`)" />
                          <RegisterField :id="`s_qid_${index}`" :path="`s.${index}.qid`" :label="studentQidLabel" dir="ltr" :value="student.qid" :error="errorFor(`s.${index}.qid`)" :ok="isOk(`s.${index}.qid`)" :count="countFor(`s.${index}.qid`)" inputmode="numeric" autocomplete="off" enterkeyhint="next" maxlength="20" placeholder="11 digits" @edit="edit(`s.${index}.qid`, $event)" @leave="leave(`s.${index}.qid`)" />
                          <RegisterField :id="`s_reg_${index}`" :path="`s.${index}.reg`" label="Registration number" dir="ltr" help="The number the school gave your child." :value="student.reg" :error="errorFor(`s.${index}.reg`)" :ok="isOk(`s.${index}.reg`)" autocomplete="off" autocapitalize="characters" enterkeyhint="done" maxlength="30" placeholder="From the school" @edit="edit(`s.${index}.reg`, $event)" @leave="leave(`s.${index}.reg`)" />

                          <div class="srx-f" :class="{ 'is-bad': errorFor(`s.${index}.class`), 'is-ok': isOk(`s.${index}.class`) }" :data-field="`s.${index}.class`">
                            <label :for="`s_class_${index}`">Grade</label>
                            <div class="srx-ctl srx-ctl--select">
                              <select :id="`s_class_${index}`" :value="student.class" :aria-invalid="errorFor(`s.${index}.class`) ? 'true' : 'false'" @change="choose(`s.${index}.class`, $event.target.value)">
                                <option value="" disabled>Select grade</option>
                                <option v-for="value in options.classes" :key="value" :value="value">{{ value }}</option>
                              </select>
                              <i class="fa fa-angle-down srx-caret" aria-hidden="true"></i>
                            </div>
                            <p class="srx-err" role="alert"><template v-if="errorFor(`s.${index}.class`)"><i class="fa fa-exclamation-circle"></i><span>{{ errorFor(`s.${index}.class`) }}</span></template></p>
                          </div>

                          <div class="srx-f" :class="{ 'is-bad': errorFor(`s.${index}.div`), 'is-ok': isOk(`s.${index}.div`) }" :data-field="`s.${index}.div`">
                            <label :for="`s_div_${index}`">Class</label>
                            <div class="srx-ctl srx-ctl--select">
                              <select :id="`s_div_${index}`" :value="student.div" :aria-invalid="errorFor(`s.${index}.div`) ? 'true' : 'false'" @change="choose(`s.${index}.div`, $event.target.value)">
                                <option value="" disabled>Select class</option>
                                <option v-for="value in options.divisions" :key="value" :value="value">{{ value }}</option>
                              </select>
                              <i class="fa fa-angle-down srx-caret" aria-hidden="true"></i>
                            </div>
                            <p class="srx-err" role="alert"><template v-if="errorFor(`s.${index}.div`)"><i class="fa fa-exclamation-circle"></i><span>{{ errorFor(`s.${index}.div`) }}</span></template></p>
                          </div>
                        </div>
                      </div>
                    </div>

                    <div v-else class="srx-kid" :class="{ 'is-bad': hasProblems(index) }">
                      <button type="button" class="srx-kid__open" @click="switchTo(index)">
                        <span class="srx-kid__av">
                          <template v-if="initials(studentName(student))">{{ initials(studentName(student)) }}</template>
                          <i v-else class="fa fa-graduation-cap"></i>
                        </span>
                        <span class="srx-kid__tx">
                          <b>{{ properName(studentName(student)) || `Student ${index + 1}` }}</b>
                          <small>{{ rowDetail(student, index) }}</small>
                        </span>
                      </button>
                      <button type="button" class="srx-ico" :aria-label="`Edit ${studentName(student)}`" @click="switchTo(index)"><i class="fa fa-pencil"></i></button>
                      <button type="button" class="srx-ico srx-ico--bad" :aria-label="`Remove ${studentName(student)}`" @click="removeStudent(index)"><i class="fa fa-trash-o"></i></button>
                    </div>
                  </template>

                  <div v-if="removed" class="srx-undo">
                    <span>Removed {{ properName(studentName(removed.student)) || 'student' }}</span>
                    <button type="button" @click="undoRemove"><i class="fa fa-undo"></i> Undo</button>
                  </div>
                </div>

                <button type="button" class="srx-add" @click="addStudent"><i class="fa fa-plus"></i>Add next student</button>
              </template>
            </section>

            <div v-if="alert" class="srx-alert" role="alert"><i class="fa fa-exclamation-circle"></i><span>{{ alert }}</span></div>

            <div v-if="step > 1 || onlySchool" class="srx-act" :class="{ 'srx-act--solo': step === 1 }">
              <button v-if="step > 1" type="button" class="srx-btn srx-btn--back" aria-label="Back" @click="goTo(step - 1)"><i class="fa fa-angle-left"></i><span>Back</span></button>
              <button type="button" class="srx-btn srx-btn--go" :disabled="sending" @click="next"><span>{{ goLabel }}</span><i class="fa fa-arrow-right"></i></button>
            </div>
          </form>
        </template>
      </main>

      <p v-if="!session.signedIn && !done && options?.schools.length" class="srx-foot">
        Already registered? <RouterLink :to="{ name: 'login' }">Sign in to the parent portal</RouterLink>
      </p>
    </div>
  </div>
</template>
