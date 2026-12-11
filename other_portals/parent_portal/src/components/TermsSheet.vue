<script setup>
import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

import BottomSheet from '@/components/BottomSheet.vue'
import { school } from '@/school'
import { session } from '@/session'
import { termsNotice } from '@/tours'
import { signOut } from '@/utils/account'
import { structureTerms, termsFingerprint } from '@/utils/terms'
import { autoStartTour } from '@/utils/tour'

/**
 * The school's terms for parents (Settings → Student Cards → Canteen), shown after
 * every sign-in and again if the school changes them. The only ways on are
 * "I agree" or signing out: tapping outside or Escape leaves the sheet open.
 */
const route = useRoute()
const router = useRouter()

const fingerprint = computed(() => (school.terms ? termsFingerprint(school.terms) : null))
const sections = computed(() => (school.terms ? structureTerms(school.terms) : []))
const open = computed(
  () => Boolean(fingerprint.value) && session.signedIn && !route.meta.guest && !route.meta.public && session.termsAgreed !== fingerprint.value,
)
const leaving = ref(false)

function agree() {
  session.agreeTerms(fingerprint.value)
  // A first-visit page tour waits while a sheet is open; play it now.
  autoStartTour(route)
}

async function leave() {
  leaving.value = true
  try {
    await signOut(router)
  } finally {
    leaving.value = false
  }
}
</script>

<template>
  <BottomSheet v-if="fingerprint" :open="open" :label="termsNotice.title">
    <div class="pp-sheet__grabber"></div>
    <div class="pp-lede pp-lede--sheet pp-terms-lede">
      <div class="pp-hero-icon pp-hero-icon--warn"><i class="fa fa-file-text-o"></i></div>
      <h2>{{ termsNotice.title }}</h2>
      <p>{{ termsNotice.lede }}</p>
    </div>
    <div class="pp-terms" tabindex="0" :aria-label="termsNotice.title">
      <section v-for="(section, index) in sections" :key="index" class="pp-terms__sec" :class="{ 'pp-terms__sec--intro': !section.num && !section.title }">
        <h3 v-if="section.title" class="pp-terms__head">
          <span v-if="section.num" class="pp-terms__num">{{ section.num }}</span><span>{{ section.title }}</span>
        </h3>
        <template v-for="(block, b) in section.blocks" :key="b">
          <h4 v-if="block.type === 'sub'" class="pp-terms__sub"><span>{{ block.num }}</span>{{ block.text }}</h4>
          <ul v-else-if="block.type === 'list'" class="pp-terms__list">
            <li v-for="(item, k) in block.items" :key="k">{{ item }}</li>
          </ul>
          <p v-else class="pp-terms__p">{{ block.text }}</p>
        </template>
      </section>
    </div>
    <div class="pp-sheet__actions pp-sheet__actions--stack">
      <button class="pp-btn pp-btn--primary" type="button" @click="agree">{{ termsNotice.agree }}</button>
      <button class="pp-link" type="button" :disabled="leaving" @click="leave">{{ termsNotice.signOut }}</button>
    </div>
  </BottomSheet>
</template>
