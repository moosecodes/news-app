<script setup>
import { computed } from 'vue'

const props = defineProps({
  label: { type: String, required: true },
  value: { type: [String, Number], default: null },
  hint: { type: String, default: '' },
  // Same measure over the previous period, for the change line.
  previous: { type: Number, default: null },
})

const change = computed(() => {
  if (props.previous === null || typeof props.value !== 'number') return null
  if (props.previous === 0) return props.value > 0 ? { text: 'new', up: true } : null
  const pct = Math.round((100 * (props.value - props.previous)) / props.previous)
  return { text: `${pct > 0 ? '+' : ''}${pct}% vs previous period`, up: pct >= 0 }
})
</script>

<template>
  <div class="rounded-xl border border-zinc-200 bg-white p-5">
    <p class="text-sm text-zinc-500">
      {{ label }}
    </p>
    <p class="mt-1 text-2xl font-semibold tabular-nums text-zinc-900">
      {{ value ?? '–' }}
    </p>
    <p
      v-if="change"
      class="mt-1 text-xs text-zinc-500"
    >
      <span aria-hidden="true">{{ change.up ? '▲' : '▼' }}</span>
      {{ change.text }}
    </p>
    <p
      v-else-if="hint"
      class="mt-1 text-xs text-zinc-500"
    >
      {{ hint }}
    </p>
  </div>
</template>
