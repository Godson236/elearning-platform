<script setup>
import NavBar from './components/NavBar.vue'
import { useToastStore } from './stores/toast'

const toastStore = useToastStore()
</script>

<template>
  <div class="min-h-screen flex flex-col bg-slate-50/50">
    <NavBar />
    <main class="flex-1">
      <RouterView />
    </main>
    <footer class="text-center text-xs text-slate-400 py-6 border-t border-slate-100 bg-white">
      Plateforme e-learning — Mémoire de fin d'études — {{ new Date().getFullYear() }}
    </footer>

    <!-- Conteneur des Toasts -->
    <div class="fixed bottom-5 right-5 z-50 flex flex-col gap-3 max-w-sm w-full pointer-events-none">
      <TransitionGroup name="toast">
        <div 
          v-for="toast in toastStore.toasts" 
          :key="toast.id" 
          class="p-4 rounded-xl shadow-lg border text-sm font-semibold flex items-center justify-between gap-3 pointer-events-auto bg-white"
          :class="{
            'bg-emerald-50/90 text-emerald-800 border-emerald-200/60': toast.type === 'success',
            'bg-rose-50/90 text-rose-800 border-rose-200/60': toast.type === 'error',
            'bg-blue-50/90 text-blue-800 border-blue-200/60': toast.type === 'info'
          }"
        >
          <div class="flex items-center gap-2">
            <span v-if="toast.type === 'success'">✅</span>
            <span v-else-if="toast.type === 'error'">⚠️</span>
            <span v-else>ℹ️</span>
            <span>{{ toast.message }}</span>
          </div>
          <button @click="toastStore.remove(toast.id)" class="text-slate-400 hover:text-slate-600 font-bold ml-2 text-lg leading-none">&times;</button>
        </div>
      </TransitionGroup>
    </div>
  </div>
</template>

<style scoped>
.toast-enter-active,
.toast-leave-active {
  transition: all 0.35s cubic-bezier(0.16, 1, 0.3, 1);
}
.toast-enter-from {
  opacity: 0;
  transform: translateX(50px) scale(0.9);
}
.toast-leave-to {
  opacity: 0;
  transform: translateY(-20px) scale(0.9);
}
</style>
