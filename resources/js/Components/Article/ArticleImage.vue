<script setup>
import { ref } from 'vue'

defineProps({
  src: String,
  alt: String,
  aspect: {
    type: String,
    default: 'aspect-[16/10]',
  },
})

const failed = ref(false)
</script>

<template>
  <div
    class="relative overflow-hidden rounded-xl bg-zinc-100 ring-1 ring-inset ring-zinc-900/5"
    :class="aspect"
  >
    <img
      v-if="src && !failed"
      :src="src"
      :alt="alt"
      loading="lazy"
      class="h-full w-full object-cover transition duration-500 ease-out group-hover:scale-[1.03]"
      @error="failed = true"
    >
    <div
      v-else
      class="flex h-full w-full items-center justify-center bg-gradient-to-br from-zinc-100 to-zinc-200"
      aria-hidden="true"
    >
      <span class="font-serif text-4xl font-semibold text-zinc-300">M<span class="text-brand-300">.</span></span>
    </div>
  </div>
</template>
