<script setup>
import { Link } from '@inertiajs/vue3'

defineProps({
  canLogin: Boolean,
  canRegister: Boolean,
})
</script>

<template>
  <nav
    v-if="canLogin"
    class="flex items-center gap-2"
    aria-label="Account"
  >
    <Link
      v-if="$page.props.auth.user"
      :href="route('dashboard')"
      class="rounded-lg bg-zinc-900 px-3.5 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-zinc-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
    >
      Dashboard
    </Link>
    <template v-else>
      <Link
        :href="route('login')"
        class="rounded-lg px-3 py-2 text-sm font-medium text-zinc-600 transition hover:text-zinc-900 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
      >
        Log in
      </Link>
      <Link
        v-if="canRegister"
        :href="route('register')"
        class="rounded-lg bg-zinc-900 px-3.5 py-2 text-sm font-medium text-white shadow-sm transition hover:bg-zinc-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 focus-visible:ring-offset-2"
      >
        Sign up
      </Link>
    </template>
  </nav>
</template>
