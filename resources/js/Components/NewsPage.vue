<script setup>
import { computed, onMounted, ref } from 'vue'
import { Link } from '@inertiajs/vue3'
import { useNewsStore } from '@/stores/news'
import ApplicationLogo from '@/Inertia/ApplicationLogo.vue'
import LoginLinks from '@/Components/LoginLinks.vue'
import ArticleBase from '@/Components/Article/ArticleBase.vue'
import ArticleSection from '@/Components/Article/ArticleSection.vue'
import TrendingList from '@/Components/TrendingList.vue'
import BriefingPanel from '@/Components/BriefingPanel.vue'
import WeatherWidget from '@/Components/Weather/WeatherWidget.vue'
import SearchPrimitive from '@/Components/Search/SearchPrimitive.vue'
import SearchResults from '@/Components/Search/SearchResults.vue'
import ConsentBanner from '@/Components/ConsentBanner.vue'
import { resetConsent, trackingBlocked } from '@/tracking/tracker'

const props = defineProps({
  newest: Array,
  trending: Array,
  briefing: { type: Object, default: null },
  // Recommendations from the user's saved articles (empty for guests).
  forYou: { type: Array, default: () => [] },
  canLogin: Boolean,
  canRegister: Boolean,
})

const newsStore = useNewsStore()
newsStore.newest = props.newest ?? []
newsStore.trending = props.trending ?? []

// The lead slot is large, so give it the newest story that has a photo.
const lead = computed(() => newsStore.newest.find((a) => a.image_url) ?? newsStore.newest[0])
const latest = computed(() => newsStore.newest.filter((a) => a !== lead.value))

const today = new Date().toLocaleDateString('en-US', {
  weekday: 'long',
  month: 'long',
  day: 'numeric',
  year: 'numeric',
})

const query = ref('')
const searching = ref(false)
const searchId = ref(null)
const searchMode = ref('keyword')

const searchNews = async (searchQuery) => {
  query.value = searchQuery
  searching.value = true
  newsStore.searchResults = []
  searchId.value = null
  try {
    const { data } = await axios.post('/api/search', { searchQuery })
    newsStore.searchResults = Array.isArray(data?.results) ? data.results : []
    searchId.value = data?.search_id ?? null
    searchMode.value = data?.mode ?? 'keyword'
  } catch {
    newsStore.searchResults = []
  } finally {
    searching.value = false
  }
}

// "Privacy settings" reopens the consent banner; hidden when the browser
// already says not to track (nothing is recorded then).
const canChangeConsent = ref(false)
onMounted(() => {
  canChangeConsent.value = !trackingBlocked()
})

const clear = () => {
  newsStore.searchResults = []
  query.value = ''
}
</script>

<template>
  <div class="flex min-h-screen flex-col bg-white">
    <header class="sticky top-0 z-30 border-b border-zinc-200/80 bg-white/85 backdrop-blur-md supports-[backdrop-filter]:bg-white/75">
      <div class="hidden border-b border-zinc-100 sm:block">
        <div class="mx-auto flex h-9 max-w-7xl items-center justify-between px-4 text-xs text-zinc-500 sm:px-6 lg:px-8">
          <p>{{ today }}</p>
          <WeatherWidget />
        </div>
      </div>

      <div class="mx-auto flex h-16 max-w-7xl items-center gap-6 px-4 sm:px-6 lg:px-8">
        <Link
          href="/"
          class="shrink-0 rounded focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-4"
          aria-label="Cipher News home"
          @click="clear"
        >
          <ApplicationLogo />
        </Link>

        <SearchPrimitive
          class="ml-auto hidden w-full max-w-xs md:block"
          @search="searchNews"
          @clear="clear"
        />

        <LoginLinks
          class="ml-auto md:ml-0"
          :can-login="canLogin"
          :can-register="canRegister"
        />
      </div>

      <div class="px-4 pb-3 sm:px-6 md:hidden">
        <SearchPrimitive
          @search="searchNews"
          @clear="clear"
        />
      </div>
    </header>

    <main class="mx-auto w-full max-w-7xl flex-1 px-4 py-10 sm:px-6 lg:px-8 lg:py-14">
      <SearchResults
        v-if="query"
        :query="query"
        :results="newsStore.searchResults"
        :loading="searching"
        :search-id="searchId"
        :mode="searchMode"
        @clear="clear"
      />

      <template v-else>
        <div class="grid gap-12 lg:grid-cols-12 lg:gap-10">
          <div class="lg:col-span-8">
            <ArticleBase
              v-if="lead"
              :article="lead"
              store-key="newest"
              featured
            />
            <p
              v-else
              class="rounded-xl border border-dashed border-zinc-300 px-6 py-24 text-center text-sm text-zinc-500"
            >
              The newsroom is quiet. Check back soon.
            </p>
          </div>

          <aside class="lg:col-span-4 lg:border-l lg:border-zinc-200 lg:pl-10">
            <TrendingList :articles="newsStore.trending" />
          </aside>
        </div>

        <BriefingPanel
          v-if="briefing?.items?.length"
          class="mt-16 lg:mt-20"
          :briefing="briefing"
        />

        <ArticleSection
          v-if="forYou.length"
          class="mt-16 lg:mt-20"
          title="For you"
          :articles="forYou"
          store-key="for-you"
        />

        <ArticleSection
          v-if="latest.length"
          class="mt-16 lg:mt-20"
          title="Latest"
          :articles="latest"
          store-key="newest"
        />
      </template>
    </main>

    <footer class="border-t border-zinc-200">
      <div class="mx-auto flex max-w-7xl flex-col gap-4 px-4 py-8 text-sm text-zinc-500 sm:flex-row sm:items-center sm:justify-between sm:px-6 lg:px-8">
        <ApplicationLogo class="scale-90 origin-left" />
        <p>Headlines from NewsAPI, NewsData.io, BBC News, NPR and specialist AI and crypto outlets. Stories open on the publisher's site.</p>
        <button
          v-if="canChangeConsent"
          type="button"
          class="shrink-0 text-left underline-offset-2 hover:text-zinc-900 hover:underline"
          @click="resetConsent"
        >
          Privacy settings
        </button>
      </div>
    </footer>

    <ConsentBanner />
  </div>
</template>
