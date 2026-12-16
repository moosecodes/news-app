<script setup>
import { ref } from 'vue'

const emit = defineEmits(['search', 'clear'])

const query = ref('')

const submit = () => {
  const q = query.value.trim()
  if (q) emit('search', q)
}

const clear = () => {
  query.value = ''
  emit('clear')
}
</script>

<template>
  <form
    role="search"
    class="relative"
    @submit.prevent="submit"
  >
    <label
      for="site-search"
      class="sr-only"
    >Search news</label>
    <svg
      class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-zinc-400"
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      stroke-width="2"
      aria-hidden="true"
    >
      <path
        stroke-linecap="round"
        stroke-linejoin="round"
        d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z"
      />
    </svg>
    <input
      id="site-search"
      v-model="query"
      type="search"
      placeholder="Search news"
      autocomplete="off"
      class="w-full rounded-full border-0 bg-zinc-100 py-2 pl-9 pr-9 text-sm text-zinc-900 placeholder:text-zinc-500 transition focus:bg-white focus:ring-2 focus:ring-zinc-900 [&::-webkit-search-cancel-button]:hidden"
    >
    <button
      v-if="query"
      type="button"
      class="absolute right-2 top-1/2 -translate-y-1/2 rounded-full p-1 text-zinc-400 transition hover:bg-zinc-200 hover:text-zinc-700"
      aria-label="Clear search"
      @click="clear"
    >
      <svg
        class="h-3.5 w-3.5"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="2.5"
        aria-hidden="true"
      >
        <path
          stroke-linecap="round"
          stroke-linejoin="round"
          d="M6 18 18 6M6 6l12 12"
        />
      </svg>
    </button>
  </form>
</template>
