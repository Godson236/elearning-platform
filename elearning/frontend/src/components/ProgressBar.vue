<script setup>
defineProps({
  percent: { type: Number, default: 0 },
  color: { type: String, default: 'bg-primary-600' },
})
</script>

<template>
  <div class="w-full bg-slate-200 rounded-full h-2.5 overflow-hidden">
    <div
      class="h-2.5 rounded-full transition-all duration-500"
      :class="color"
      :style="{ width: Math.min(100, Math.max(0, percent)) + '%' }"
    ></div>
  </div>
</template>
