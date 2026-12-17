<script setup>
defineProps({
  count: Number,
  active: Boolean,
  busy: Boolean,
})
defineEmits(['saved'])
</script>

<template>
  <button
    type="button"
    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 disabled:opacity-60"
    :class="active ? 'bg-zinc-900 text-white hover:bg-zinc-700' : 'text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900'"
    :aria-pressed="active"
    :aria-label="active ? 'Remove from saved' : 'Save to read later'"
    :disabled="busy"
    @click.stop="$emit('saved')"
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
        d="M17.593 3.322c1.1.128 1.907 1.077 1.907 2.185V21L12 17.25 4.5 21V5.507c0-1.108.806-2.057 1.907-2.185a48.507 48.507 0 0 1 11.186 0Z"
      />
    </svg>
    <span>{{ active ? 'Saved' : 'Save' }}</span>
    <span
      v-if="count > 0"
      class="tabular-nums opacity-70"
    >{{ count }}</span>
  </button>
</template>
