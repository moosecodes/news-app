<script setup>
import { computed } from 'vue'
import AdminShell from '@/Components/Admin/AdminShell.vue'
import StatTile from '@/Components/Admin/StatTile.vue'
import TrendChart from '@/Components/Admin/TrendChart.vue'
import BarList from '@/Components/Admin/BarList.vue'
import AnomalyList from '@/Components/Admin/AnomalyList.vue'

const props = defineProps({
  days: Number,
  ranges: Array,
  metrics: Object,
  anomalies: Array,
})

const t = computed(() => props.metrics.totals)
const pct = (v) => (v === null || v === undefined ? null : `${Math.round(v * 100)}%`)

const devices = computed(() => {
  const total = props.metrics.devices.reduce((s, d) => s + d.views, 0)
  return props.metrics.devices.map((d) => ({ label: d.device, value: total ? Math.round((100 * d.views) / total) : 0 }))
})
</script>

<template>
  <AdminShell
    title="Overview"
    :days="days"
    :ranges="ranges"
  >
    <AnomalyList :anomalies="anomalies" />

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
      <StatTile
        label="Visitors"
        :value="t.visitors"
        :previous="t.visitors_previous"
        hint="Distinct per day, summed"
      />
      <StatTile
        label="Page views"
        :value="t.views"
        :previous="t.views_previous"
      />
      <StatTile
        label="Active time per view"
        :value="t.active_seconds_per_view === null ? null : `${t.active_seconds_per_view}s`"
        hint="Mouse moving on the page, visitors who opted in"
      />
      <StatTile
        label="Opted in to heatmaps"
        :value="pct(t.consent_rate)"
        :hint="`${t.consent_granted} allowed, ${t.consent_denied} declined`"
      />
    </div>

    <TrendChart
      :title="`Daily traffic, last ${days} days`"
      :points="metrics.daily"
      :series="[{ key: 'views', label: 'Views' }, { key: 'visitors', label: 'Visitors' }]"
    />

    <div class="grid gap-6 lg:grid-cols-2">
      <BarList
        title="Most clicked links"
        :rows="metrics.links.map((l) => ({ label: l.label, value: l.clicks, href: l.external ? l.href : null }))"
        empty="No link clicks yet."
      />
      <BarList
        title="Top pages"
        :rows="metrics.pages.map((p) => ({ label: p.path, value: p.views }))"
      />
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
      <BarList
        title="How far down visitors scroll"
        :rows="metrics.scroll.reach.filter((r) => r.depth > 0 && r.depth % 20 === 0).map((r) => ({ label: `Reached ${r.depth}%`, value: Math.round(r.share * 100) }))"
        unit="%"
        :empty="'No scroll data yet (only from visitors who opt in).'"
      />
      <BarList
        title="Devices"
        :rows="devices"
        unit="%"
      />
      <BarList
        title="Referrers"
        :rows="metrics.referrers.map((r) => ({ label: r.referrer, value: r.views }))"
        empty="No visits from other sites yet."
      />
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
      <section class="rounded-xl border border-zinc-200 bg-white p-5 lg:col-span-1">
        <h2 class="text-sm font-semibold text-zinc-900">
          Search
        </h2>
        <dl class="mt-4 grid grid-cols-3 gap-3 text-sm">
          <div>
            <dt class="text-zinc-500">
              Searches
            </dt>
            <dd class="mt-0.5 text-lg font-semibold tabular-nums text-zinc-900">
              {{ metrics.search.searches.toLocaleString() }}
            </dd>
          </div>
          <div>
            <dt class="text-zinc-500">
              Clicked a result
            </dt>
            <dd class="mt-0.5 text-lg font-semibold tabular-nums text-zinc-900">
              {{ pct(metrics.search.click_rate) ?? '–' }}
            </dd>
          </div>
          <div>
            <dt class="text-zinc-500">
              No results
            </dt>
            <dd class="mt-0.5 text-lg font-semibold tabular-nums text-zinc-900">
              {{ metrics.search.no_results.toLocaleString() }}
            </dd>
          </div>
        </dl>
      </section>
      <BarList
        title="Top searches"
        :rows="metrics.search.top_queries.map((q) => ({ label: q.query, value: q.count }))"
        empty="No searches yet."
      />
      <section class="rounded-xl border border-zinc-200 bg-white p-5">
        <h2 class="text-sm font-semibold text-zinc-900">
          Accounts
        </h2>
        <dl class="mt-4 grid grid-cols-3 gap-3 text-sm">
          <div>
            <dt class="text-zinc-500">
              Users
            </dt>
            <dd class="mt-0.5 text-lg font-semibold tabular-nums text-zinc-900">
              {{ metrics.accounts.users.toLocaleString() }}
            </dd>
          </div>
          <div>
            <dt class="text-zinc-500">
              New
            </dt>
            <dd class="mt-0.5 text-lg font-semibold tabular-nums text-zinc-900">
              {{ metrics.accounts.new_users.toLocaleString() }}
            </dd>
          </div>
          <div>
            <dt class="text-zinc-500">
              Saves
            </dt>
            <dd class="mt-0.5 text-lg font-semibold tabular-nums text-zinc-900">
              {{ metrics.accounts.saves.toLocaleString() }}
            </dd>
          </div>
        </dl>
      </section>
    </div>
  </AdminShell>
</template>
