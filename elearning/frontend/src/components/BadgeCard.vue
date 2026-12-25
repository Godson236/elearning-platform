<script setup>
defineProps({
  badge: { type: Object, required: true },
  earned: { type: Boolean, default: true },
  progress: { type: Object, default: null },
})
</script>

<template>
  <div
    class="card flex flex-col items-center text-center gap-2 transition"
    :class="earned ? 'border-accent-400 shadow-sm' : 'border-slate-200 bg-slate-50/70'"
  >
    <div class="text-4xl" :class="earned ? '' : 'opacity-50 grayscale'">{{ badge.icon }}</div>
    <div class="font-semibold text-sm" :class="earned ? 'text-primary-900' : 'text-slate-600'">{{ badge.name }}</div>
    <div class="text-xs text-slate-500">{{ badge.description }}</div>

    <span v-if="earned" class="mt-1 px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700">
      ✓ Débloqué
    </span>
    <div v-else-if="progress" class="w-full mt-2 pt-2 border-t border-slate-100">
      <div class="flex justify-between text-[10px] font-semibold text-slate-500 mb-1">
        <span>{{ progress.current }} / {{ progress.target }} {{ progress.unit }}</span>
        <span>{{ progress.progress_percent }}%</span>
      </div>
      <div class="w-full bg-slate-200 rounded-full h-1.5 overflow-hidden">
        <div
          class="bg-accent-500 h-1.5 rounded-full transition-all duration-500"
          :style="{ width: `${progress.progress_percent}%` }"
        ></div>
      </div>
    </div>
  </div>
</template>
