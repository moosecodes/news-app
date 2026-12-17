<script setup>
import { computed } from 'vue'
import { cleanTitle, formatDate } from '@/Components/utils'

const props = defineProps({
  article: Object,
  featured: Boolean,
})

const title = computed(() => cleanTitle(props.article.title))
const sources = computed(() => props.article.story_sources ?? 1)
// Category keys shown differently from their capitalized key.
const categoryLabels = { ai: 'AI' };
const categoryLabel = computed(() => categoryLabels[props.article.category] ?? props.article.category);

// Predicted categories say so in a tooltip.
const categoryNote = computed(() => props.article.category_source === 'model'
  ? `Topic predicted by our classifier (${Math.round((props.article.category_confidence ?? 0) * 100)}% confident)`
  : null)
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
      <span
        v-if="article.category"
        class="rounded-full bg-zinc-100 px-2 py-0.5 capitalize text-zinc-600"
        :title="categoryNote"
      >{{ categoryLabel }}</span>
      <span
        v-if="sources > 1"
        class="text-zinc-500"
        title="Outlets covering this story"
      >&middot; {{ sources }} sources</span>
    </p>
    <h3
      class="mt-2 font-serif font-semibold tracking-tight text-zinc-900 decoration-brand-300 decoration-2 underline-offset-4 group-hover:underline"
      :class="featured ? 'text-3xl leading-tight sm:text-4xl' : 'text-xl leading-snug line-clamp-3'"
    >
      {{ title }}
    </h3>
    <template v-if="article.story_summary">
      <p
        class="mt-3 text-zinc-600"
        :class="featured ? 'text-base leading-relaxed' : 'text-sm leading-6 line-clamp-4'"
      >
        {{ article.story_summary }}
      </p>
      <p class="mt-2 text-xs text-zinc-400">
        AI summary of {{ sources }} outlets' coverage
      </p>
    </template>
    <p
      v-else-if="article.description"
      class="mt-3 text-zinc-600"
      :class="featured ? 'text-base leading-relaxed line-clamp-3' : 'text-sm leading-6 line-clamp-2'"
    >
      {{ article.description }}
    </p>
  </div>
</template>
