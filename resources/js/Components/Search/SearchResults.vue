<script setup>
import SectionHeading from '@/Components/SectionHeading.vue'
import ArticleBase from '@/Components/Article/ArticleBase.vue'
import { plural } from '@/Components/utils'

defineProps({
  query: String,
  results: Array,
  loading: Boolean,
  searchId: { type: Number, default: null },
  mode: { type: String, default: 'keyword' },
})
defineEmits(['clear'])
</script>

<template>
  <section>
    <SectionHeading>Search</SectionHeading>

    <div class="mt-6 flex flex-wrap items-baseline justify-between gap-2">
      <h1 class="font-serif text-3xl font-semibold tracking-tight text-zinc-900">
        Results for &ldquo;{{ query }}&rdquo;
      </h1>
      <button
        type="button"
        class="text-sm font-medium text-zinc-500 transition hover:text-zinc-900"
        @click="$emit('clear')"
      >
        Back to headlines
      </button>
    </div>

    <p
      v-if="loading"
      class="mt-8 text-sm text-zinc-500"
    >
      Searching&hellip;
    </p>
    <template v-else-if="results.length">
      <p class="mt-2 text-sm text-zinc-500">
        {{ plural(results.length, 'article') }}, {{ mode === 'semantic' ? 'most relevant first' : 'newest first' }}
      </p>
      <div class="mt-8 grid gap-x-8 gap-y-12 sm:grid-cols-2 lg:grid-cols-3">
        <ArticleBase
          v-for="(article, index) in results"
          :key="article.id"
          :article="article"
          store-key="search"
          :search-id="searchId"
          :position="index"
        />
      </div>
    </template>
    <p
      v-else
      class="mt-8 rounded-xl border border-dashed border-zinc-300 px-6 py-12 text-center text-sm text-zinc-500"
    >
      No stories matched &ldquo;{{ query }}&rdquo;. Try a different word, or check back after the next update.
    </p>
  </section>
</template>
