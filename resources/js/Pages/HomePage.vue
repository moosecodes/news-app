<script setup>
import { Head } from '@inertiajs/vue3'
import NewsPage from '@/Components/NewsPage.vue'

defineProps({
  canLogin: Boolean,
  canRegister: Boolean,
  newest: Array,
  trending: Array,
  briefing: { type: Object, default: null },
  forYou: { type: Array, default: () => [] },
})
</script>

<template>
  <Head title="Top stories" />

  <NewsPage
    :newest="newest"
    :trending="trending"
    :briefing="briefing"
    :for-you="forYou"
    :can-login="canLogin"
    :can-register="canRegister"
  />
</template>
