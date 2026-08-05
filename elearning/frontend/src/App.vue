<script setup>
import NavBar from './components/NavBar.vue'
</script>

<template>
  <div class="min-h-screen flex flex-col">
    <NavBar />
    <main class="flex-1">
      <RouterView />
    </main>
    <footer class="text-center text-xs text-slate-400 py-6">
      Plateforme e-learning — Mémoire de fin d'études — {{ new Date().getFullYear() }}
    </footer>
  </div>
</template>
