<script setup>
defineProps({
  type: {
    type: String,
    default: 'submit',
  },
});
</script>

<template>
    <button :type="type" class="inline-flex items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-40 bg-zinc-900 text-white shadow-sm hover:bg-zinc-700 active:bg-zinc-800 focus-visible:ring-brand-500">
        <slot />
    </button>
</template>
