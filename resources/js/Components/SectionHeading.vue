<template>
  <div class="flex items-center gap-4">
    <h2 class="shrink-0 text-xs font-semibold uppercase tracking-[0.16em] text-zinc-900">
      <slot />
    </h2>
    <div
      class="h-px flex-1 bg-zinc-200"
      aria-hidden="true"
    />
  </div>
</template>
