<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import AdminShell from '@/Components/Admin/AdminShell.vue'
import { drawHeatmap, rampCss, scaleMax } from '@/Components/Admin/heatmap'
import { contentRoot } from '@/tracking/tracker'

const props = defineProps({
  paths: Array,
  devices: Array,
  ranges: Array,
  rowPx: Number,
  sampleMs: Number,
})

// The page is previewed at a typical width for each device class.
const FRAME_WIDTH = { desktop: 1280, tablet: 820, mobile: 390 }

const path = ref(props.paths[0] ?? '/')
const device = ref('desktop')
const kind = ref('move')
const days = ref(30)

const stage = ref(null)
const frame = ref(null)
const canvas = ref(null)
const frameHeight = ref(900)
const stageWidth = ref(1000)
const loading = ref(false)
const data = ref({ cells: [], tracked_views: 0 })
const column = ref({ left: 0, width: FRAME_WIDTH.desktop })
const hover = ref(null)
let observer = null
let remeasure = null

const frameWidth = computed(() => FRAME_WIDTH[device.value])
const scale = computed(() => Math.min(1, stageWidth.value / frameWidth.value))
const previewable = computed(() => !path.value.includes('{'))
const src = computed(() => `${path.value}?heatmap=1`)
const max = computed(() => scaleMax(data.value.cells))

const total = computed(() => data.value.cells.reduce((s, c) => s + c[2], 0))
const formatValue = (hits) =>
  kind.value === 'move' ? `${((hits * props.sampleMs) / 1000).toFixed(hits * props.sampleMs < 10000 ? 1 : 0)}s` : `${hits} click${hits === 1 ? '' : 's'}`

// Ten busiest spots, as the table view of the heatmap.
const hotspots = computed(() => {
  const areas = new Map()
  for (const [x, y, hits] of data.value.cells) {
    const key = `${Math.floor(x / 10)}:${Math.floor((y * props.rowPx) / 100)}`
    areas.set(key, (areas.get(key) ?? 0) + hits)
  }
  return [...areas]
    .sort((a, b) => b[1] - a[1])
    .slice(0, 10)
    .map(([key, hits]) => {
      const [col, band] = key.split(':').map(Number)
      return { across: `${col * 10}–${col * 10 + 10}%`, down: `${band * 100}–${band * 100 + 100}px`, hits }
    })
})

const load = async () => {
  if (!path.value) return
  loading.value = true
  try {
    const res = await axios.get(route('admin.heatmap.cells'), {
      params: { path: path.value, device: device.value, kind: kind.value, days: days.value },
    })
    data.value = res.data
  } catch {
    data.value = { cells: [], tracked_views: 0 }
  } finally {
    loading.value = false
  }
  await nextTick()
  render()
}

const measure = () => {
  const doc = frame.value?.contentDocument
  if (!doc?.documentElement) return
  frameHeight.value = Math.min(50000, Math.max(600, doc.documentElement.scrollHeight))
  const rect = contentRoot(doc).getBoundingClientRect()
  column.value = { left: rect.left, width: rect.width || frameWidth.value }
  nextTick(render)
}

const onFrameLoad = () => {
  measure()
  // Images and fonts change the height after load.
  clearTimeout(remeasure)
  remeasure = setTimeout(measure, 1500)
}

const render = () => {
  if (!canvas.value) return
  drawHeatmap(canvas.value, data.value.cells, {
    ...column.value,
    rowPx: props.rowPx,
    radius: kind.value === 'move' ? 26 : 16,
    max: max.value,
  })
}

// Hover: the value under the pointer (cells within about 20 px).
const onHover = (e) => {
  const rect = canvas.value.getBoundingClientRect()
  const px = (e.clientX - rect.left) / scale.value
  const py = (e.clientY - rect.top) / scale.value
  const cx = ((px - column.value.left) / column.value.width) * 100
  const cy = py / props.rowPx
  let hits = 0
  for (const [x, y, h] of data.value.cells) {
    if (Math.abs(x + 0.5 - cx) <= 1.6 && Math.abs(y + 0.5 - cy) <= 2) hits += h
  }
  hover.value = hits ? { left: e.clientX - stage.value.getBoundingClientRect().left, top: e.clientY - stage.value.getBoundingClientRect().top, hits } : null
}

watch([path, device, kind, days], load)
watch(device, () => nextTick(measure))

onMounted(() => {
  observer = new ResizeObserver(([entry]) => {
    stageWidth.value = entry.contentRect.width
  })
  observer.observe(stage.value)
  load()
})
onBeforeUnmount(() => {
  observer?.disconnect()
  clearTimeout(remeasure)
})
</script>

<template>
  <AdminShell title="Heatmap">
    <div class="flex flex-wrap items-end gap-4 rounded-xl border border-zinc-200 bg-white p-4 text-sm">
      <label class="flex flex-col gap-1">
        <span class="text-xs font-medium text-zinc-500">Page</span>
        <select
          v-model="path"
          class="rounded-lg border-zinc-300 py-1.5 text-sm"
        >
          <option
            v-if="!paths.length"
            value="/"
          >/</option>
          <option
            v-for="p in paths"
            :key="p"
            :value="p"
          >{{ p }}</option>
        </select>
      </label>
      <label class="flex flex-col gap-1">
        <span class="text-xs font-medium text-zinc-500">Device</span>
        <select
          v-model="device"
          class="rounded-lg border-zinc-300 py-1.5 text-sm capitalize"
        >
          <option
            v-for="d in devices"
            :key="d"
            :value="d"
          >{{ d }}</option>
        </select>
      </label>
      <fieldset class="flex flex-col gap-1">
        <legend class="text-xs font-medium text-zinc-500">Show</legend>
        <div class="mt-1 flex rounded-lg border border-zinc-200 p-0.5">
          <button
            v-for="k in [{ v: 'move', label: 'Mouse time' }, { v: 'click', label: 'Clicks' }]"
            :key="k.v"
            type="button"
            :aria-pressed="kind === k.v"
            :class="['rounded-md px-3 py-1 font-medium', kind === k.v ? 'bg-zinc-900 text-white' : 'text-zinc-600 hover:bg-zinc-100']"
            @click="kind = k.v"
          >
            {{ k.label }}
          </button>
        </div>
      </fieldset>
      <label class="flex flex-col gap-1">
        <span class="text-xs font-medium text-zinc-500">Period</span>
        <select
          v-model.number="days"
          class="rounded-lg border-zinc-300 py-1.5 text-sm"
        >
          <option
            v-for="r in ranges"
            :key="r"
            :value="r"
          >Last {{ r }} days</option>
        </select>
      </label>

      <div class="ml-auto flex flex-col items-end gap-1 text-xs text-zinc-500">
        <div class="flex items-center gap-2">
          <span>Less</span>
          <span
            class="h-2 w-32 rounded-full"
            :style="{ background: rampCss }"
            aria-hidden="true"
          />
          <span>More{{ data.cells.length ? ` (${formatValue(max)}+ per spot)` : '' }}</span>
        </div>
        <p>
          {{ data.tracked_views.toLocaleString() }} opted-in views · {{ formatValue(total) }} in total
        </p>
      </div>
    </div>

    <p class="text-xs text-zinc-500">
      Drawn over the page as it looks now; the stories on it change, so hot spots show where attention goes
      in the layout rather than on a particular story. Only visitors who allowed tracking are included.
    </p>

    <div
      ref="stage"
      class="relative overflow-hidden rounded-xl border border-zinc-200 bg-zinc-100"
      :style="{ height: `${frameHeight * scale}px` }"
    >
      <p
        v-if="!previewable"
        class="p-8 text-sm text-zinc-600"
      >
        This page's address has an id or token in it, so there is no single page to draw on.
        Its hot spots are listed below.
      </p>
      <div
        v-else
        class="absolute left-0 top-0 origin-top-left"
        :style="{ width: `${frameWidth}px`, height: `${frameHeight}px`, transform: `scale(${scale})`, left: `${Math.max(0, (stageWidth - frameWidth * scale) / 2)}px` }"
      >
        <iframe
          ref="frame"
          :key="`${src}-${device}`"
          :src="src"
          :title="`Preview of ${path}`"
          :width="frameWidth"
          :height="frameHeight"
          class="pointer-events-none block border-0 bg-white"
          tabindex="-1"
          @load="onFrameLoad"
        />
        <canvas
          ref="canvas"
          class="absolute inset-0 h-full w-full"
          role="img"
          :aria-label="`Heatmap of ${kind === 'move' ? 'mouse time' : 'clicks'} on ${path}. The busiest spots are listed in the table below.`"
          @mousemove="onHover"
          @mouseleave="hover = null"
        />
      </div>
      <div
        v-if="hover"
        class="pointer-events-none absolute z-10 -translate-x-1/2 -translate-y-full rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-900 shadow-lg"
        :style="{ left: `${hover.left}px`, top: `${hover.top - 10}px` }"
        role="status"
      >
        {{ formatValue(hover.hits) }} here
      </div>
      <div
        v-if="loading"
        class="absolute right-3 top-3 rounded-md bg-white/90 px-2 py-1 text-xs text-zinc-600 shadow"
      >
        Loading…
      </div>
    </div>

    <section class="rounded-xl border border-zinc-200 bg-white p-5">
      <h2 class="text-sm font-semibold text-zinc-900">
        Busiest spots
      </h2>
      <p
        v-if="!hotspots.length"
        class="mt-3 text-sm text-zinc-500"
      >
        No {{ kind === 'move' ? 'mouse data' : 'clicks' }} for this page and device yet.
      </p>
      <table
        v-else
        class="mt-3 w-full text-left text-sm"
      >
        <thead class="text-xs text-zinc-500">
          <tr>
            <th class="py-1.5 font-medium">
              Across the content
            </th>
            <th class="py-1.5 font-medium">
              From the top
            </th>
            <th class="py-1.5 text-right font-medium">
              {{ kind === 'move' ? 'Mouse time' : 'Clicks' }}
            </th>
          </tr>
        </thead>
        <tbody class="tabular-nums text-zinc-800">
          <tr
            v-for="h in hotspots"
            :key="`${h.across}-${h.down}`"
            class="border-t border-zinc-100"
          >
            <td class="py-1.5">
              {{ h.across }}
            </td>
            <td class="py-1.5">
              {{ h.down }}
            </td>
            <td class="py-1.5 text-right">
              {{ formatValue(h.hits) }}
            </td>
          </tr>
        </tbody>
      </table>
    </section>
  </AdminShell>
</template>
