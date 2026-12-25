<script setup>
// Anomalies from app/Services/Admin/AnomalyDetector.php. Severity is shown
// by icon and word, never by color alone.
defineProps({
  anomalies: { type: Array, required: true },
  emptyText: { type: String, default: 'No anomalies: traffic, the news pipeline and the server look normal.' },
})

const SEVERITY = {
  critical: { label: 'Critical', icon: '!', cls: 'border-[#dc3c3d]/40 bg-[#dc3c3d]/5', dot: 'bg-[#dc3c3d] text-white' },
  warning: { label: 'Warning', icon: '▲', cls: 'border-[#fbb315]/60 bg-[#fbb315]/10', dot: 'bg-[#fbb315] text-zinc-900' },
  info: { label: 'Note', icon: 'i', cls: 'border-zinc-200 bg-zinc-50', dot: 'bg-zinc-500 text-white' },
}
</script>

<template>
  <section aria-label="Anomalies">
    <p
      v-if="!anomalies.length"
      class="flex items-center gap-2 rounded-xl border border-zinc-200 bg-white px-4 py-3 text-sm text-zinc-600"
    >
      <span
        class="flex h-5 w-5 items-center justify-center rounded-full bg-[#0aac23] text-xs font-bold text-white"
        aria-hidden="true"
      >✓</span>
      {{ emptyText }}
    </p>
    <ul
      v-else
      class="space-y-2"
    >
      <li
        v-for="a in anomalies"
        :key="a.key"
        :class="['flex gap-3 rounded-xl border px-4 py-3', SEVERITY[a.severity].cls]"
      >
        <span
          :class="['mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold', SEVERITY[a.severity].dot]"
          aria-hidden="true"
        >{{ SEVERITY[a.severity].icon }}</span>
        <div class="text-sm">
          <p class="font-medium text-zinc-900">
            <span class="mr-1.5 text-xs font-semibold uppercase tracking-wide text-zinc-600">{{ SEVERITY[a.severity].label }}</span>
            {{ a.title }}
          </p>
          <p class="mt-0.5 text-zinc-600">
            {{ a.detail }}
          </p>
        </div>
      </li>
    </ul>
  </section>
</template>
