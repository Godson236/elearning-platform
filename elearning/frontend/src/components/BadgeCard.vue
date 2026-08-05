<script setup>
defineProps({
  badge: { type: Object, required: true },
  earned: { type: Boolean, default: true },
})
</script>

<template>
  <div
    class="card flex flex-col items-center text-center gap-2 transition"
    :class="earned ? 'border-accent-400' : 'opacity-40 grayscale'"
  >
    <div class="text-4xl">{{ badge.icon }}</div>
    <div class="font-semibold">{{ badge.name }}</div>
    <div class="text-xs text-slate-500">{{ badge.description }}</div>
  </div>
</template>
