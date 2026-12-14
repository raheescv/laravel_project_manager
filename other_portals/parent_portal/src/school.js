import { reactive } from 'vue'

import { fetchSchool } from '@/api/parent'
import { brand } from '@/brand'

/**
 * The school the portal belongs to: name, logo and currency, from the API.
 * Cached per device so the next open paints instantly.
 *
 * The colours are NOT the school's: the portal wears the canteen theme (cream,
 * apricot, brick) on every tenant, so /school's `accent` is deliberately ignored
 * here. Change the palette in assets/app.css, not in the school's settings.
 */
const KEY = 'pp.school'

function cached() {
  try {
    return JSON.parse(localStorage.getItem(KEY) || 'null')
  } catch {
    return null
  }
}

export const school = reactive({
  name: '',
  logo: null,
  /** The caterer's logo uploaded in Student Settings → Parent Portal; wins over the bundled one (brand.js). */
  portalLogo: null,
  /** The photo behind the registration form uploaded in Student Settings → Parent Portal; wins over the bundled one. */
  registrationPhoto: null,
  currency: { code: 'QAR', decimals: 2 },
  contact: { mobile: null, email: null },
  registrationOpen: false,
  /** The school's terms for parents (sanitised HTML), agreed to after every sign-in; null = none. */
  terms: null,
  loaded: false,
  error: null,
})

function apply(data) {
  Object.assign(school, {
    name: data.name || '',
    logo: data.logo || null,
    portalLogo: data.portal_logo || null,
    registrationPhoto: data.registration_photo || null,
    currency: { code: data.currency?.code || 'QAR', decimals: Number.isInteger(data.currency?.decimals) ? data.currency.decimals : 2 },
    contact: { mobile: data.contact?.mobile || null, email: data.contact?.email || null },
    registrationOpen: Boolean(data.registration_open),
    terms: data.terms || null,
  })
  const photo = school.registrationPhoto || brand.registrationPhoto
  if (photo) document.documentElement.style.setProperty('--brand-photo', `url("${photo}")`)
  else document.documentElement.style.removeProperty('--brand-photo')
  if (school.name) document.title = `${school.name} · Parent Portal`
  if (school.logo) document.querySelector('link[rel="icon"]')?.setAttribute('href', school.logo)
}

export async function loadSchool() {
  const saved = cached()
  if (saved) apply(saved)

  try {
    const data = await fetchSchool()
    apply(data)
    school.loaded = true
    school.error = null
    try {
      localStorage.setItem(KEY, JSON.stringify(data))
    } catch {
      // ignore
    }
  } catch (error) {
    school.error = error.message
    school.loaded = Boolean(saved)
  }
}
