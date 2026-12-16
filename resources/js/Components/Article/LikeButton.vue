<script setup>
defineProps({
  count: Number,
  active: Boolean,
})
defineEmits(['liked'])
</script>

<template>
  <button
    type="button"
    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
    :class="active ? 'bg-brand-50 text-brand-700' : 'text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900'"
    :aria-pressed="active"
    :aria-label="active ? 'Liked' : 'Like this article'"
    :disabled="active"
    @click.stop="$emit('liked')"
  >
    <svg
      class="h-4 w-4"
      viewBox="0 0 24 24"
      :fill="active ? 'currentColor' : 'none'"
      stroke="currentColor"
      stroke-width="1.75"
      aria-hidden="true"
    >
      <path
        stroke-linecap="round"
        stroke-linejoin="round"
        d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z"
      />
    </svg>
    <span v-if="count > 0">{{ count }}</span>
    <span v-else>Like</span>
  </button>
</template>
