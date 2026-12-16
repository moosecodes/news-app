<script setup>
import { computed } from 'vue'
import { cleanTitle, formatDate } from '@/Components/utils'

const props = defineProps({
  article: Object,
  featured: Boolean,
})

const title = computed(() => cleanTitle(props.article.title))
const date = computed(() => formatDate(props.article.publishedAt))
</script>

<template>
  <div>
    <p class="flex items-center gap-2 text-xs font-medium">
      <span class="uppercase tracking-wider text-brand-700">{{ article.source_id }}</span>
      <span
        v-if="date"
        class="text-zinc-300"
        aria-hidden="true"
      >&bull;</span>
      <time
        v-if="date"
        :datetime="article.publishedAt"
        class="text-zinc-500"
      >{{ date }}</time>
    </p>
    <h3
      class="mt-2 font-serif font-semibold tracking-tight text-zinc-900 decoration-brand-300 decoration-2 underline-offset-4 group-hover:underline"
      :class="featured ? 'text-3xl leading-tight sm:text-4xl' : 'text-xl leading-snug line-clamp-3'"
    >
      {{ title }}
    </h3>
    <p
      v-if="article.description"
      class="mt-3 text-zinc-600"
      :class="featured ? 'text-base leading-relaxed line-clamp-3' : 'text-sm leading-6 line-clamp-2'"
    >
      {{ article.description }}
    </p>
  </div>
</template>
