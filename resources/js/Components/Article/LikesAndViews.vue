<script setup>
import { computed, ref } from 'vue'
import { router, usePage } from '@inertiajs/vue3'
import { useNewsStore } from '@/stores/news'
import LikeButton from '@/Components/Article/LikeButton.vue'
import SaveButton from '@/Components/Article/SaveButton.vue'
import { likeArticle, saveArticle, plural } from '@/Components/utils'

const props = defineProps({
  article: Object,
  storeKey: String,
})

const page = usePage()
const newsStore = useNewsStore()
newsStore.initSaved(page.props.savedIds)

const favs = ref(props.article.favs ?? 0)
const saves = ref(props.article.saves ?? 0)
const liked = ref(false)
const saving = ref(false)
const saved = computed(() => newsStore.isSaved(props.article.id))

async function handleLike() {
  liked.value = true
  try {
    const response = await likeArticle({ article_id: props.article.id, source: props.storeKey })
    if (typeof response?.favs === 'number') favs.value = response.favs
  } catch {
    liked.value = false
  }
}

const goToLogin = () => router.visit(route('login'))

async function handleSave() {
  if (!page.props.auth?.user) return goToLogin()

  const save = !saved.value
  saving.value = true
  newsStore.setSaved(props.article.id, save)
  try {
    const response = await saveArticle(props.article.id, save)
    if (typeof response?.saves === 'number') saves.value = response.saves
  } catch (error) {
    newsStore.setSaved(props.article.id, !save)
    // 401: not logged in; 419: session (and its CSRF token) expired.
    if ([401, 419].includes(error.response?.status)) goToLogin()
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="mt-4 flex items-center gap-1 -ml-2.5">
    <LikeButton
      data-track="like"
      :count="favs"
      :active="liked"
      @liked="handleLike"
    />
    <SaveButton
      data-track="save"
      :count="saves"
      :active="saved"
      :busy="saving"
      @saved="handleSave"
    />
    <span
      v-if="article.views > 0"
      class="ml-auto inline-flex items-center gap-1.5 text-xs text-zinc-400"
    >
      <svg
        class="h-4 w-4"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.75"
        aria-hidden="true"
      >
        <path
          stroke-linecap="round"
          stroke-linejoin="round"
          d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"
        />
        <path
          stroke-linecap="round"
          stroke-linejoin="round"
          d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"
        />
      </svg>
      {{ plural(article.views, 'view') }}
    </span>
  </div>
</template>
