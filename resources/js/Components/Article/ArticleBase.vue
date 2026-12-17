<script setup>
import ArticleLink from '@/Components/Article/ArticleLink.vue'
import ArticleImage from '@/Components/Article/ArticleImage.vue'
import LikesAndViews from '@/Components/Article/LikesAndViews.vue'
import ArticleMetaData from '@/Components/Article/ArticleMetaData.vue'

defineProps({
  article: Object,
  storeKey: String,
  featured: Boolean,
  searchId: { type: Number, default: null },
  position: { type: Number, default: null },
})
</script>

<template>
  <article class="flex flex-col">
    <ArticleLink
      :article-id="article.id"
      :link="article.link"
      :store-key="storeKey"
      :search-id="searchId"
      :position="position"
    >
      <ArticleImage
        :src="article.image_url"
        :alt="article.title"
        :aspect="featured ? 'aspect-[16/9]' : 'aspect-[16/10]'"
      />
      <ArticleMetaData
        :article="article"
        :featured="featured"
        :class="featured ? 'mt-6' : 'mt-4'"
      />
    </ArticleLink>

    <LikesAndViews
      :article="article"
      :store-key="storeKey"
    />
  </article>
</template>
