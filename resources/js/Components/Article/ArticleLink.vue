<script setup>
import { logSearchClick, track } from '@/Components/utils'

const props = defineProps({
  articleId: Number,
  link: String,
  storeKey: String,
  // Set when the link is a search result.
  searchId: { type: Number, default: null },
  position: { type: Number, default: null },
})

const handleView = () => {
  track({ article_id: props.articleId, source: props.storeKey })
  if (props.searchId !== null) logSearchClick(props.searchId, props.articleId, props.position)
}
</script>

<template>
  <a
    :href="link"
    :data-article-id="articleId"
    target="_blank"
    rel="noopener noreferrer"
    class="group block rounded-xl focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-4"
    @click="handleView"
  >
    <slot />
  </a>
</template>
