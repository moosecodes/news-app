<script setup>
import { computed } from 'vue'
import { Link } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'
import ArticleBase from '@/Components/Article/ArticleBase.vue'
import { useNewsStore } from '@/stores/news'
import { plural } from '@/Components/utils'

const props = defineProps({
  savedArticles: Array,
})

const newsStore = useNewsStore()

// Unsaving from this page removes the card right away.
const articles = computed(() =>
  newsStore.savedIds === null
    ? props.savedArticles
    : props.savedArticles.filter((article) => newsStore.isSaved(article.id)),
)
</script>

<template>
  <AppLayout title="Saved articles">
    <template #header>
      <div class="flex items-baseline justify-between gap-4">
        <h2 class="font-serif text-2xl font-semibold tracking-tight text-zinc-900">
          Saved articles
        </h2>
        <p
          v-if="articles.length"
          class="text-sm text-zinc-500"
        >
          {{ plural(articles.length, 'article') }}
        </p>
      </div>
    </template>

    <div class="py-10">
      <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div
          v-if="articles.length"
          class="grid gap-x-8 gap-y-12 sm:grid-cols-2 lg:grid-cols-3"
        >
          <ArticleBase
            v-for="article in articles"
            :key="article.id"
            :article="article"
            store-key="saved"
          />
        </div>
        <div
          v-else
          class="rounded-2xl border border-dashed border-zinc-300 bg-white px-6 py-16 text-center"
        >
          <p class="font-serif text-xl font-semibold text-zinc-900">
            Nothing saved yet
          </p>
          <p class="mt-2 text-sm text-zinc-500">
            Use the Save button on any story to keep it here for later.
          </p>
          <Link
            href="/"
            class="mt-6 inline-flex rounded-lg bg-zinc-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-zinc-700"
          >
            Browse headlines
          </Link>
        </div>
      </div>
    </div>
  </AppLayout>
</template>
