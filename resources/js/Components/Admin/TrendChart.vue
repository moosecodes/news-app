<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'

// Daily lines on one shared count axis, with a crosshair tooltip, direct end
// labels, a legend, and a table view. Colors: categorical slots 1 and 2.
const props = defineProps({
  title: { type: String, required: true },
  points: { type: Array, required: true }, // [{ day, ...values }]
  series: { type: Array, required: true }, // [{ key, label }]
})

const COLORS = ['var(--series-1)', 'var(--series-2)']
const H = 220
const PAD = { top: 12, right: 72, bottom: 26, left: 40 }

const wrap = ref(null)
const width = ref(640)
const active = ref(null)
const showTable = ref(false)
let observer = null

onMounted(() => {
  observer = new ResizeObserver(([entry]) => {
    width.value = Math.max(320, entry.contentRect.width)
  })
  observer.observe(wrap.value)
})
onBeforeUnmount(() => observer?.disconnect())

const niceMax = (v) => {
  if (v <= 4) return 4
  const step = 10 ** Math.floor(Math.log10(v))
  return Math.ceil(v / step) * step
}

const yMax = computed(() => niceMax(Math.max(0, ...props.points.flatMap((p) => props.series.map((s) => p[s.key])))))
const innerW = computed(() => width.value - PAD.left - PAD.right)
const innerH = H - PAD.top - PAD.bottom
const x = (i) => PAD.left + (props.points.length < 2 ? innerW.value / 2 : (i * innerW.value) / (props.points.length - 1))
const y = (v) => PAD.top + innerH - (v / yMax.value) * innerH

const ticks = computed(() => [0, 0.25, 0.5, 0.75, 1].map((f) => Math.round(f * yMax.value)))

const lines = computed(() => props.series.map((s, si) => ({
  ...s,
  color: COLORS[si],
  d: props.points.map((p, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)},${y(p[s.key]).toFixed(1)}`).join(''),
  last: props.points.length ? props.points[props.points.length - 1][s.key] : 0,
})))

// End labels: nudge apart when the two last values sit close together.
const endLabels = computed(() => {
  const labels = lines.value.map((l) => ({ ...l, y: y(l.last) }))
  if (labels.length === 2 && Math.abs(labels[0].y - labels[1].y) < 14) {
    const [hi, lo] = labels[0].y <= labels[1].y ? [labels[0], labels[1]] : [labels[1], labels[0]]
    const mid = (hi.y + lo.y) / 2
    hi.y = mid - 7
    lo.y = mid + 7
  }
  return labels
})

const xLabels = computed(() => {
  const n = props.points.length
  const every = Math.max(1, Math.ceil(n / Math.max(2, Math.floor(innerW.value / 90))))
  return props.points
    .map((p, i) => ({ i, text: shortDay(p.day) }))
    .filter(({ i }) => i % every === 0 || i === n - 1)
})

const shortDay = (day) => new Date(`${day}T12:00:00`).toLocaleDateString('en-US', { month: 'short', day: 'numeric' })

const onMove = (e) => {
  const rect = e.currentTarget.getBoundingClientRect()
  const px = ((e.clientX - rect.left) / rect.width) * width.value
  const n = props.points.length
  if (!n) return
  const i = Math.round(((px - PAD.left) / innerW.value) * (n - 1))
  active.value = Math.min(n - 1, Math.max(0, i))
}

const onKey = (e) => {
  const n = props.points.length
  if (!n) return
  if (e.key === 'ArrowRight') active.value = Math.min(n - 1, (active.value ?? -1) + 1)
  else if (e.key === 'ArrowLeft') active.value = Math.max(0, (active.value ?? n) - 1)
  else if (e.key === 'Escape') active.value = null
  else return
  e.preventDefault()
}

const tooltipLeft = computed(() => {
  if (active.value === null) return 0
  const px = x(active.value)
  return Math.min(Math.max(px, 70), width.value - 70)
})
</script>

<template>
  <section class="viz-root rounded-xl border border-zinc-200 bg-white p-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h2 class="text-sm font-semibold text-zinc-900">
        {{ title }}
      </h2>
      <div class="flex items-center gap-4 text-xs text-zinc-600">
        <span
          v-for="l in lines"
          :key="l.key"
          class="inline-flex items-center gap-1.5"
        >
          <span
            class="h-0.5 w-4 rounded-full"
            :style="{ background: l.color }"
            aria-hidden="true"
          />
          {{ l.label }}
        </span>
        <button
          type="button"
          class="rounded-md border border-zinc-200 px-2 py-1 font-medium text-zinc-700 hover:bg-zinc-50"
          :aria-pressed="showTable"
          @click="showTable = !showTable"
        >
          {{ showTable ? 'Chart' : 'Table' }}
        </button>
      </div>
    </div>

    <div
      v-show="!showTable"
      ref="wrap"
      class="relative mt-4"
    >
      <svg
        :viewBox="`0 0 ${width} ${H}`"
        :width="width"
        :height="H"
        class="block max-w-full focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
        role="img"
        :aria-label="`${title}. Use the left and right arrow keys to read each day.`"
        tabindex="0"
        @mousemove="onMove"
        @mouseleave="active = null"
        @keydown="onKey"
        @blur="active = null"
      >
        <g>
          <template
            v-for="t in ticks"
            :key="t"
          >
            <line
              :x1="PAD.left"
              :x2="width - PAD.right"
              :y1="y(t)"
              :y2="y(t)"
              stroke="var(--grid)"
              stroke-width="1"
            />
            <text
              :x="PAD.left - 8"
              :y="y(t) + 4"
              text-anchor="end"
              class="tick"
            >{{ t.toLocaleString() }}</text>
          </template>
          <text
            v-for="l in xLabels"
            :key="l.i"
            :x="x(l.i)"
            :y="H - 6"
            text-anchor="middle"
            class="tick"
          >{{ l.text }}</text>
        </g>

        <line
          v-if="active !== null"
          :x1="x(active)"
          :x2="x(active)"
          :y1="PAD.top"
          :y2="PAD.top + innerH"
          stroke="var(--crosshair)"
          stroke-width="1"
        />

        <g
          v-for="l in lines"
          :key="l.key"
        >
          <path
            :d="l.d"
            fill="none"
            :stroke="l.color"
            stroke-width="2"
            stroke-linejoin="round"
            stroke-linecap="round"
          />
          <circle
            v-if="active !== null"
            :cx="x(active)"
            :cy="y(points[active][l.key])"
            r="4"
            :fill="l.color"
            stroke="var(--surface)"
            stroke-width="2"
          />
        </g>

        <text
          v-for="l in endLabels"
          :key="`end-${l.key}`"
          :x="width - PAD.right + 8"
          :y="l.y + 4"
          class="end-label"
        >{{ l.last.toLocaleString() }} {{ l.last === 1 ? l.label.toLowerCase().replace(/s$/, '') : l.label.toLowerCase() }}</text>
      </svg>

      <div
        v-if="active !== null"
        class="pointer-events-none absolute top-0 -translate-x-1/2 rounded-lg border border-zinc-200 bg-white px-3 py-2 text-xs shadow-lg"
        :style="{ left: `${tooltipLeft}px` }"
        role="status"
      >
        <p class="font-medium text-zinc-900">
          {{ shortDay(points[active].day) }}
        </p>
        <p
          v-for="l in lines"
          :key="l.key"
          class="mt-0.5 flex items-center gap-1.5 text-zinc-600"
        >
          <span
            class="h-2 w-2 rounded-full"
            :style="{ background: l.color }"
            aria-hidden="true"
          />
          {{ l.label }}: <span class="tabular-nums text-zinc-900">{{ points[active][l.key].toLocaleString() }}</span>
        </p>
      </div>
    </div>

    <div
      v-if="showTable"
      class="mt-4 max-h-72 overflow-auto"
    >
      <table class="w-full text-left text-sm">
        <thead class="sticky top-0 bg-white text-xs text-zinc-500">
          <tr>
            <th class="py-1.5 font-medium">
              Day
            </th>
            <th
              v-for="s in series"
              :key="s.key"
              class="py-1.5 text-right font-medium"
            >
              {{ s.label }}
            </th>
          </tr>
        </thead>
        <tbody class="tabular-nums text-zinc-800">
          <tr
            v-for="p in points"
            :key="p.day"
            class="border-t border-zinc-100"
          >
            <td class="py-1.5">
              {{ p.day }}
            </td>
            <td
              v-for="s in series"
              :key="s.key"
              class="py-1.5 text-right"
            >
              {{ p[s.key].toLocaleString() }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </section>
</template>

<style scoped>
.viz-root {
  --surface: #ffffff;
  --series-1: #257de0;
  --series-2: #f47230;
  --grid: #f0f0f0;
  --crosshair: #a3a3a3;
  --text-secondary: #666666;
  --text-primary: #191919;
}
.tick {
  fill: var(--text-secondary);
  font-size: 11px;
  font-variant-numeric: tabular-nums;
}
.end-label {
  fill: var(--text-primary);
  font-size: 11px;
  font-variant-numeric: tabular-nums;
}
</style>
