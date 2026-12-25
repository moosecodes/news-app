<script setup>
import { ref } from 'vue'
import { useForm } from '@inertiajs/vue3'
import AdminShell from '@/Components/Admin/AdminShell.vue'
import AnomalyList from '@/Components/Admin/AnomalyList.vue'

defineProps({
  insight: { type: Object, default: null },
  enabled: Boolean,
  ranges: Array,
  dailyLimit: Number,
})

const days = ref(30)
const form = useForm({})
const generate = () => form.transform(() => ({ days: days.value })).post(route('admin.insights.generate'), { preserveScroll: true })

const SEVERITY = { critical: 'Critical', warning: 'Warning', info: 'Note' }
const ICON = { critical: '!', warning: '▲', info: 'i' }
</script>

<template>
  <AdminShell title="AI insights">
    <section class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-zinc-200 bg-white p-5">
      <div class="max-w-2xl text-sm text-zinc-600">
        <p>
          OpenAI reads the aggregated numbers (traffic, clicks, scroll depth, heatmap attention by page height,
          search counts, system health) and the anomalies the rules found, and writes a short report. It gets
          no IP addresses, visitor ids, search queries or log lines.
        </p>
        <p class="mt-1 text-xs text-zinc-500">
          Up to {{ dailyLimit }} reports a day.
        </p>
      </div>
      <div class="flex items-center gap-2">
        <select
          v-model.number="days"
          class="rounded-lg border-zinc-300 py-1.5 text-sm"
          aria-label="Period"
        >
          <option
            v-for="r in ranges"
            :key="r"
            :value="r"
          >
            Last {{ r }} days
          </option>
        </select>
        <button
          type="button"
          class="rounded-lg bg-zinc-900 px-4 py-2 text-sm font-medium text-white hover:bg-zinc-700 disabled:opacity-50"
          :disabled="!enabled || form.processing"
          @click="generate"
        >
          {{ form.processing ? 'Writing… (up to a minute)' : 'Write a new report' }}
        </button>
      </div>
    </section>

    <p
      v-if="!enabled"
      class="text-sm text-zinc-600"
    >
      AI insights are off: set OPENAI_API_KEY in news.env.
    </p>

    <template v-if="insight">
      <article class="rounded-xl border border-zinc-200 bg-white p-6">
        <p class="text-xs text-zinc-500">
          Last {{ insight.days }} days · written {{ new Date(insight.created_at).toLocaleString() }} by {{ insight.model }}
        </p>
        <h2 class="mt-2 text-lg font-semibold text-zinc-900">
          {{ insight.report.headline }}
        </h2>

        <ol class="mt-5 space-y-4">
          <li
            v-for="(f, i) in insight.report.findings"
            :key="i"
            class="flex gap-3"
          >
            <span
              :class="[
                'mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold',
                f.severity === 'critical' ? 'bg-[#dc3c3d] text-white' : f.severity === 'warning' ? 'bg-[#fbb315] text-zinc-900' : 'bg-zinc-500 text-white',
              ]"
              aria-hidden="true"
            >{{ ICON[f.severity] }}</span>
            <div class="text-sm">
              <p class="font-medium text-zinc-900">
                <span class="mr-1.5 text-xs font-semibold uppercase tracking-wide text-zinc-600">{{ SEVERITY[f.severity] }} · {{ f.area }}</span>
                {{ f.title }}
              </p>
              <p class="mt-0.5 leading-relaxed text-zinc-600">
                {{ f.detail }}
              </p>
            </div>
          </li>
        </ol>

        <h3 class="mt-8 text-sm font-semibold text-zinc-900">
          Recommendations
        </h3>
        <ul class="mt-3 space-y-3">
          <li
            v-for="(r, i) in insight.report.recommendations"
            :key="i"
            class="text-sm"
          >
            <p class="font-medium text-zinc-900">
              {{ r.action }}
            </p>
            <p class="text-zinc-600">
              {{ r.reason }}
            </p>
          </li>
        </ul>
      </article>

      <div>
        <h2 class="mb-3 text-sm font-semibold text-zinc-900">
          Anomalies the report was given
        </h2>
        <AnomalyList
          :anomalies="insight.anomalies"
          empty-text="None were found at the time."
        />
      </div>
    </template>
    <p
      v-else-if="enabled"
      class="rounded-xl border border-dashed border-zinc-300 px-6 py-12 text-center text-sm text-zinc-500"
    >
      No report yet. Write one to see what the numbers say.
    </p>
  </AdminShell>
</template>
