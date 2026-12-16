<script setup>
import ArticleLink from '@/Components/Article/ArticleLink.vue'
import SectionHeading from '@/Components/SectionHeading.vue'
import { cleanTitle, plural } from '@/Components/utils'

defineProps({
  articles: Array,
})
</script>

<template>
  <section>
    <SectionHeading>Trending</SectionHeading>

    <ol
      v-if="articles?.length"
      class="mt-4 divide-y divide-zinc-200"
    >
      <li
        v-for="(article, i) in articles"
        :key="article.id"
      >
        <ArticleLink
          :article-id="article.id"
          :link="article.link"
          store-key="trending"
          class="flex gap-4 py-5"
        >
          <span class="font-serif text-3xl font-semibold leading-none text-brand-600 tabular-nums">{{ i + 1 }}</span>
          <span class="min-w-0">
            <span class="block font-serif text-lg font-semibold leading-snug text-zinc-900 decoration-brand-300 decoration-2 underline-offset-4 group-hover:underline line-clamp-3">
              {{ cleanTitle(article.title) }}
            </span>
            <span class="mt-2 flex items-center gap-2 text-xs text-zinc-500">
              <span class="font-medium uppercase tracking-wider text-zinc-600">{{ article.source_id }}</span>
              <template v-if="article.favs > 0">
                <span aria-hidden="true">&bull;</span>
                <span>{{ plural(article.favs, 'like') }}</span>
              </template>
            </span>
          </span>
        </ArticleLink>
      </li>
    </ol>
    <p
      v-else
      class="mt-4 text-sm text-zinc-500"
    >
      Nothing trending yet.
    </p>
  </section>
</template>
