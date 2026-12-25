<script setup>
import { Link } from '@inertiajs/vue3'
import AppLayout from '@/Layouts/AppLayout.vue'

defineProps({
  title: { type: String, required: true },
  // Shows the 7 / 30 / 90 day switch when set.
  days: { type: Number, default: null },
  ranges: { type: Array, default: () => [] },
})

const tabs = [
  { name: 'Overview', route: 'admin.overview' },
  { name: 'Heatmap', route: 'admin.heatmap' },
  { name: 'System', route: 'admin.system' },
  { name: 'AI insights', route: 'admin.insights' },
]
</script>

<template>
  <AppLayout :title="`Admin · ${title}`">
    <template #header>
      <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
          <p class="text-xs font-medium uppercase tracking-wider text-zinc-500">
            Admin
          </p>
          <h1 class="mt-1 text-xl font-semibold text-zinc-900">
            {{ title }}
          </h1>
        </div>
        <nav
          v-if="days && ranges.length"
          class="flex rounded-lg border border-zinc-200 p-0.5 text-sm"
          aria-label="Date range"
        >
          <Link
            v-for="r in ranges"
            :key="r"
            :href="route(route().current(), { days: r })"
            preserve-scroll
            :class="[
              'rounded-md px-3 py-1.5 font-medium',
              r === days ? 'bg-zinc-900 text-white' : 'text-zinc-600 hover:bg-zinc-100',
            ]"
            :aria-current="r === days ? 'true' : undefined"
          >
            {{ r }} days
          </Link>
        </nav>
      </div>
      <nav
        class="-mb-6 mt-5 flex gap-6 overflow-x-auto text-sm"
        aria-label="Admin sections"
      >
        <Link
          v-for="tab in tabs"
          :key="tab.route"
          :href="route(tab.route)"
          :class="[
            'whitespace-nowrap border-b-2 pb-3 font-medium',
            route().current(tab.route) ? 'border-zinc-900 text-zinc-900' : 'border-transparent text-zinc-500 hover:text-zinc-800',
          ]"
        >
          {{ tab.name }}
        </Link>
      </nav>
    </template>

    <div class="mx-auto max-w-7xl space-y-8 px-4 py-8 sm:px-6 lg:px-8">
      <slot />
    </div>
  </AppLayout>
</template>
