<script setup>
import { track } from '@/Components/utils'

const props = defineProps({
  articleId: Number,
  link: String,
  storeKey: String,
})

const handleView = () => track({ article_id: props.articleId, source: props.storeKey })
</script>

<template>
  <a
    :href="link"
    target="_blank"
    rel="noopener noreferrer"
    class="group block rounded-xl focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-4"
    @click="handleView"
  >
    <slot />
  </a>
</template>
