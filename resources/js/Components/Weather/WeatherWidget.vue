<script setup>
import { onMounted, ref } from 'vue'

const locations = ['90004', '60601', '10001']
const readings = ref([])

onMounted(() => {
  locations.forEach((zip) => getWeather(zip))
})

async function getWeather(zip) {
  try {
    const { data } = await axios.get(`/api/weather/${zip}`)
    readings.value = [...readings.value, { city: data.city, temp: Math.round(data.temp_f) }]
  } catch {
    // Weather is decorative; leave it out if the lookup fails.
  }
}
</script>

<template>
  <ul
    class="flex items-center gap-4"
    aria-label="Current weather"
  >
    <li
      v-for="reading in readings"
      :key="reading.city"
      class="flex items-center gap-1.5"
    >
      <span>{{ reading.city }}</span>
      <span class="font-medium text-zinc-900 tabular-nums">{{ reading.temp }}&deg;</span>
    </li>
  </ul>
</template>
