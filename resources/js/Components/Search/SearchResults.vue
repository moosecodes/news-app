<script setup>
import SectionHeading from '@/Components/SectionHeading.vue'
import ArticleImage from '@/Components/Article/ArticleImage.vue'
import { cleanTitle, plural } from '@/Components/utils'

defineProps({
  query: String,
  results: Array,
  loading: Boolean,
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
        {{ plural(results.length, 'article') }}
      </p>
      <div class="mt-8 grid gap-x-8 gap-y-12 sm:grid-cols-2 lg:grid-cols-4">
        <a
          v-for="(article, i) in results"
          :key="i"
          :href="article.link || article.url"
          target="_blank"
          rel="noopener noreferrer"
          class="group block"
        >
          <ArticleImage
            :src="article.urlToImage || article.media || article.image_url"
            :alt="article.title"
          />
          <p class="mt-4 font-serif text-lg font-semibold leading-snug text-zinc-900 decoration-brand-300 decoration-2 underline-offset-4 group-hover:underline line-clamp-3">
            {{ cleanTitle(article.title) }}
          </p>
        </a>
      </div>
    </template>
    <p
      v-else
      class="mt-8 rounded-xl border border-dashed border-zinc-300 px-6 py-12 text-center text-sm text-zinc-500"
    >
      No articles matched your search.
    </p>
  </section>
</template>
