<script setup>
import ArticleBase from '@/Components/Article/ArticleBase.vue'
import SectionHeading from '@/Components/SectionHeading.vue'

defineProps({
  title: String,
  articles: Array,
  storeKey: String,
})
</script>

<template>
  <section>
    <SectionHeading>{{ title }}</SectionHeading>

    <div
      v-if="articles?.length"
      class="mt-8 grid gap-x-8 gap-y-12 sm:grid-cols-2 lg:grid-cols-3"
    >
      <ArticleBase
        v-for="article in articles"
        :key="article.id"
        :article="article"
        :store-key="storeKey"
      />
    </div>
    <p
      v-else
      class="mt-8 rounded-xl border border-dashed border-zinc-300 px-6 py-12 text-center text-sm text-zinc-500"
    >
      No stories right now. Check back soon.
    </p>
  </section>
</template>
