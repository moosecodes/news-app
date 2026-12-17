<script setup>
import ArticleLink from '@/Components/Article/ArticleLink.vue'
import SectionHeading from '@/Components/SectionHeading.vue'

defineProps({
  briefing: Object,
})
</script>

<template>
  <section class="rounded-2xl bg-zinc-50 px-6 py-7 ring-1 ring-zinc-200 sm:px-8">
    <SectionHeading>Briefing</SectionHeading>
    <h2 class="mt-3 font-serif text-2xl font-semibold tracking-tight text-zinc-900">
      {{ briefing.title }}
    </h2>
    <ul class="mt-5 space-y-4">
      <li
        v-for="item in briefing.items"
        :key="item.story_id"
        class="flex gap-3"
      >
        <span
          class="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-brand-600"
          aria-hidden="true"
        />
        <ArticleLink
          :article-id="item.article.id"
          :link="item.article.link"
          store-key="briefing"
          class="text-[15px] leading-6 text-zinc-700"
        >
          <span class="decoration-brand-300 decoration-2 underline-offset-4 group-hover:underline">{{ item.text }}</span>
          <span class="ml-1 text-xs font-medium uppercase tracking-wider text-zinc-400">{{ item.article.source_id }}</span>
        </ArticleLink>
      </li>
    </ul>
    <p class="mt-6 text-xs text-zinc-500">
      Written by AI (Claude) from the headlines and descriptions outlets published. It can make mistakes; follow the links for the full stories.
    </p>
  </section>
</template>
