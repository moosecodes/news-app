<script setup>
import { Head } from '@inertiajs/vue3'
import NewsPage from '@/Components/NewsPage.vue'

defineProps({
  canLogin: Boolean,
  canRegister: Boolean,
  newest: Array,
  trending: Array,
})
</script>

<template>
  <Head title="Top stories" />

  <NewsPage
    :newest="newest"
    :trending="trending"
    :can-login="canLogin"
    :can-register="canRegister"
  />
</template>
