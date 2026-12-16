<script setup>
import { onMounted, ref } from 'vue';

defineProps({
  modelValue: String,
});

defineEmits(['update:modelValue']);

const input = ref(null);

onMounted(() => {
  if (input.value.hasAttribute('autofocus')) {
    input.value.focus();
  }
});

defineExpose({ focus: () => input.value.focus() });
</script>

<template>
    <input
        ref="input"
        class="rounded-lg border-zinc-300 text-sm shadow-sm placeholder:text-zinc-400 focus:border-zinc-900 focus:ring-zinc-900"
        :value="modelValue"
        @input="$emit('update:modelValue', $event.target.value)"
    >
</template>
