<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { consentUndecided, onConsentChange, setConsent } from '@/tracking/tracker'

// Rendered only in the browser: the choice lives in localStorage.
const open = ref(false)
let stop = () => {}

onMounted(() => {
  open.value = consentUndecided()
  stop = onConsentChange(() => {
    open.value = consentUndecided()
  })
})
onBeforeUnmount(() => stop())

const choose = (choice) => {
  setConsent(choice)
  open.value = false
}
</script>

<template>
  <Transition
    enter-active-class="transition duration-200 ease-out"
    enter-from-class="translate-y-4 opacity-0"
    leave-active-class="transition duration-150 ease-in"
    leave-to-class="translate-y-4 opacity-0"
  >
    <section
      v-if="open"
      role="dialog"
      aria-labelledby="consent-title"
      class="fixed inset-x-4 bottom-4 z-50 mx-auto max-w-xl rounded-2xl border border-zinc-200 bg-white p-5 shadow-xl shadow-zinc-900/10 sm:inset-x-6"
    >
      <h2
        id="consent-title"
        class="text-sm font-semibold text-zinc-900"
      >
        Help improve the layout?
      </h2>
      <p class="mt-1.5 text-sm leading-relaxed text-zinc-600">
        With your OK, we record where the mouse rests, where you click and how far you scroll, as anonymous
        counts for a heatmap, never as a recording of your visit. Page views and link clicks are counted
        either way, without identifying you.
        <a
          href="/privacy-policy"
          class="font-medium text-zinc-900 underline underline-offset-2 hover:text-brand-700"
        >Privacy policy</a>
      </p>
      <div class="mt-4 flex flex-wrap gap-2">
        <button
          type="button"
          data-track="consent-accept"
          class="rounded-full bg-zinc-900 px-4 py-2 text-sm font-medium text-white hover:bg-zinc-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
          @click="choose('granted')"
        >
          Allow
        </button>
        <button
          type="button"
          data-track="consent-decline"
          class="rounded-full border border-zinc-300 px-4 py-2 text-sm font-medium text-zinc-700 hover:bg-zinc-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
          @click="choose('denied')"
        >
          No thanks
        </button>
      </div>
    </section>
  </Transition>
</template>
