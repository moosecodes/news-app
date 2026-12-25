<script setup>
import { computed } from 'vue'
import AdminShell from '@/Components/Admin/AdminShell.vue'
import AnomalyList from '@/Components/Admin/AnomalyList.vue'
import StatTile from '@/Components/Admin/StatTile.vue'
import { formatDate } from '@/Components/utils'

const props = defineProps({
  system: Object,
  anomalies: Array,
})

const s = computed(() => props.system)
const memoryUsed = computed(() => {
  const { memory_total_mb: total, memory_available_mb: free } = s.value.server
  return total && free !== null ? `${Math.round((100 * (total - free)) / total)}%` : null
})
const ago = (value) => (value ? formatDate(value) : 'never')

const ml = computed(() => s.value.services.ml)
const mlText = computed(() => {
  if (!ml.value.enabled) return 'Not configured'
  if (ml.value.ok) return 'Healthy'
  return 'Not answering'
})
</script>

<template>
  <AdminShell title="System">
    <AnomalyList :anomalies="anomalies" />

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
      <StatTile
        label="Release"
        :value="s.app.version"
        :hint="`${s.app.environment} · Laravel ${s.app.laravel} · PHP ${s.app.php}`"
      />
      <StatTile
        label="Disk used"
        :value="s.server.disk_used_share === null ? null : `${Math.round(s.server.disk_used_share * 100)}%`"
        :hint="s.server.disk_free_gb === null ? '' : `${s.server.disk_free_gb} GB free of ${s.server.disk_total_gb} GB`"
      />
      <StatTile
        label="Memory used"
        :value="memoryUsed"
        :hint="s.server.memory_total_mb ? `${s.server.memory_total_mb.toLocaleString()} MB total` : 'Not readable here'"
      />
      <StatTile
        label="Load (1, 5, 15 min)"
        :value="s.server.load.length ? s.server.load.join(' · ') : null"
        :hint="s.server.cpus ? `${s.server.cpus} CPUs · up ${s.server.uptime_hours} h` : ''"
      />
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
      <section class="rounded-xl border border-zinc-200 bg-white p-5">
        <h2 class="text-sm font-semibold text-zinc-900">
          News pipeline
        </h2>
        <table class="mt-3 w-full text-left text-sm">
          <thead class="text-xs text-zinc-500">
            <tr>
              <th class="py-1.5 font-medium">
                Source
              </th>
              <th class="py-1.5 font-medium">
                Newest article
              </th>
              <th class="py-1.5 text-right font-medium">
                Last 24 h
              </th>
            </tr>
          </thead>
          <tbody class="tabular-nums text-zinc-800">
            <tr
              v-for="src in s.pipeline.sources"
              :key="src.source"
              class="border-t border-zinc-100"
            >
              <td class="py-1.5">
                {{ src.source }}
              </td>
              <td class="py-1.5">
                {{ ago(src.latest) }}
              </td>
              <td class="py-1.5 text-right">
                {{ src.last_24h }}
              </td>
            </tr>
          </tbody>
        </table>
        <dl class="mt-4 grid grid-cols-3 gap-3 text-sm">
          <div>
            <dt class="text-zinc-500">
              Waiting for ML
            </dt>
            <dd class="font-semibold tabular-nums text-zinc-900">
              {{ s.pipeline.awaiting_embedding }}
            </dd>
          </div>
          <div>
            <dt class="text-zinc-500">
              AI summaries today
            </dt>
            <dd class="font-semibold tabular-nums text-zinc-900">
              {{ s.pipeline.summaries_today }} / {{ s.pipeline.summaries_cap }}
            </dd>
          </div>
          <div>
            <dt class="text-zinc-500">
              Last briefing
            </dt>
            <dd class="font-semibold text-zinc-900">
              {{ ago(s.pipeline.latest_briefing) }}
            </dd>
          </div>
        </dl>
      </section>

      <section class="rounded-xl border border-zinc-200 bg-white p-5">
        <h2 class="text-sm font-semibold text-zinc-900">
          Services
        </h2>
        <dl class="mt-3 divide-y divide-zinc-100 text-sm">
          <div class="flex justify-between gap-4 py-2">
            <dt class="text-zinc-500">
              ML service
            </dt>
            <dd class="text-right text-zinc-900">
              <span aria-hidden="true">{{ ml.ok ? '✓' : ml.enabled ? '!' : '–' }}</span>
              {{ mlText }}
              <span
                v-if="ml.topic_model"
                class="block text-xs text-zinc-500"
              >topics {{ ml.topic_model }}</span>
              <span
                v-if="ml.error"
                class="block text-xs text-zinc-500"
              >{{ ml.error }}</span>
            </dd>
          </div>
          <div class="flex justify-between gap-4 py-2">
            <dt class="text-zinc-500">
              OpenAI
            </dt>
            <dd class="text-zinc-900">
              {{ s.services.openai.enabled ? `On · ${s.services.openai.model}` : 'Off (no OPENAI_API_KEY)' }}
            </dd>
          </div>
          <div class="flex justify-between gap-4 py-2">
            <dt class="text-zinc-500">
              Queue
            </dt>
            <dd class="text-right text-zinc-900">
              {{ s.queue.connection }} · {{ s.queue.failed_24h }} failed in 24 h ({{ s.queue.failed_total }} total)
              <span
                v-if="s.queue.last_failure"
                class="block text-xs text-zinc-500"
              >{{ ago(s.queue.last_failure.at) }}: {{ s.queue.last_failure.error }}</span>
            </dd>
          </div>
          <div class="flex justify-between gap-4 py-2">
            <dt class="text-zinc-500">
              Database
            </dt>
            <dd class="text-zinc-900">
              {{ s.database.driver }}{{ s.database.size_mb ? ` · ${s.database.size_mb} MB` : '' }}
            </dd>
          </div>
          <div class="flex justify-between gap-4 py-2">
            <dt class="text-zinc-500">
              Debug mode
            </dt>
            <dd class="text-zinc-900">
              {{ s.app.debug ? 'On' : 'Off' }}
            </dd>
          </div>
        </dl>
      </section>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
      <section class="rounded-xl border border-zinc-200 bg-white p-5">
        <h2 class="text-sm font-semibold text-zinc-900">
          Rows per table
        </h2>
        <dl class="mt-3 grid grid-cols-2 gap-x-6 gap-y-2 text-sm">
          <div
            v-for="(count, table) in s.database.rows"
            :key="table"
            class="flex justify-between gap-3"
          >
            <dt class="truncate text-zinc-500">
              {{ table }}
            </dt>
            <dd class="tabular-nums text-zinc-900">
              {{ count.toLocaleString() }}
            </dd>
          </div>
        </dl>
      </section>

      <section class="rounded-xl border border-zinc-200 bg-white p-5">
        <h2 class="text-sm font-semibold text-zinc-900">
          Logs: {{ s.logs.errors_24h }} errors in the last 24 hours
        </h2>
        <p
          v-if="!s.logs.recent.length"
          class="mt-3 text-sm text-zinc-500"
        >
          No errors logged.
        </p>
        <ul
          v-else
          class="mt-3 space-y-2 text-sm"
        >
          <li
            v-for="(e, i) in s.logs.recent"
            :key="i"
          >
            <p class="text-xs text-zinc-500">
              {{ e.at }} · {{ e.level }}
            </p>
            <p class="break-words font-mono text-xs text-zinc-800">
              {{ e.message }}
            </p>
          </li>
        </ul>
      </section>
    </div>
  </AdminShell>
</template>
