<script setup>
import { computed } from 'vue'

// Ranked horizontal bars, one series: the label and value are always printed,
// so the bar length only adds the comparison.
const props = defineProps({
  title: { type: String, required: true },
  rows: { type: Array, required: true }, // [{ label, value, href? }]
  unit: { type: String, default: '' },
  empty: { type: String, default: 'No data yet.' },
})

const max = computed(() => Math.max(1, ...props.rows.map((r) => r.value)))
</script>

<template>
  <section class="viz-root rounded-xl border border-zinc-200 bg-white p-5">
    <h2 class="text-sm font-semibold text-zinc-900">
      {{ title }}
    </h2>
    <p
      v-if="!rows.length"
      class="mt-4 text-sm text-zinc-500"
    >
      {{ empty }}
    </p>
    <ol
      v-else
      class="mt-4 space-y-2.5"
    >
      <li
        v-for="row in rows"
        :key="row.label"
        class="group"
        :title="`${row.label}: ${row.value.toLocaleString()}${unit}`"
      >
        <div class="flex items-baseline justify-between gap-3 text-sm">
          <a
            v-if="row.href"
            :href="row.href"
            target="_blank"
            rel="noopener noreferrer"
            class="truncate text-zinc-700 hover:text-zinc-900 hover:underline"
          >{{ row.label }}</a>
          <span
            v-else
            class="truncate text-zinc-700"
          >{{ row.label }}</span>
          <span class="shrink-0 tabular-nums text-zinc-900">{{ row.value.toLocaleString() }}{{ unit }}</span>
        </div>
        <div class="mt-1 h-1.5 rounded-full bg-zinc-100">
          <div
            class="bar h-1.5 rounded-full"
            :style="{ width: `${Math.max(1, (100 * row.value) / max)}%` }"
          />
        </div>
      </li>
    </ol>
  </section>
</template>

<style scoped>
.viz-root {
  --series-1: #257de0;
  --series-1-hover: #1b64be;
}
.bar {
  background: var(--series-1);
}
.group:hover .bar {
  background: var(--series-1-hover);
}
</style>
