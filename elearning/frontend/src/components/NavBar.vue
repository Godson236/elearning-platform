<script setup>
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const router = useRouter()

async function handleLogout() {
  await auth.logout()
  router.push('/login')
}
</script>

<template>
  <header class="bg-primary-900 text-white sticky top-0 z-20 shadow">
    <nav class="max-w-6xl mx-auto px-4 py-3 flex items-center justify-between">
      <RouterLink to="/" class="font-display text-xl font-bold flex items-center gap-2">
        <img src="/logo-isi.png" alt="ISI Logo" class="h-8 w-auto rounded object-contain bg-white p-0.5" />
        <span class="text-lg md:text-xl">ISI-SUPTECH E-Learning</span>
      </RouterLink>

      <div class="hidden md:flex items-center gap-6 text-sm">
        <RouterLink to="/catalogue" class="hover:text-accent-400 transition">
          {{ auth.isApprenant ? 'Mes matières' : 'Catalogue' }}
        </RouterLink>
        <template v-if="auth.isAuthenticated">
          <template v-if="auth.isPending">
            <RouterLink to="/en-attente" class="hover:text-accent-400 transition font-semibold text-amber-300">Statut du compte</RouterLink>
          </template>
          <template v-else>
            <RouterLink v-if="auth.isApprenant" to="/tableau-de-bord" class="hover:text-accent-400 transition">Mes cours</RouterLink>
            <RouterLink v-if="auth.isApprenant" to="/badges" class="hover:text-accent-400 transition">Badges</RouterLink>
            <RouterLink v-if="auth.isApprenant" to="/certificats" class="hover:text-accent-400 transition">Certificats</RouterLink>
            <RouterLink to="/calendrier" class="hover:text-accent-400 transition">Calendrier</RouterLink>
            <RouterLink v-if="auth.isFormateur" to="/formateur" class="hover:text-accent-400 transition">Espace formateur</RouterLink>
            <RouterLink v-if="auth.isAdmin" to="/admin" class="hover:text-accent-400 transition font-semibold text-accent-400">Espace admin</RouterLink>
          </template>
        </template>

      </div>

      <div class="flex items-center gap-3">
        <template v-if="auth.isAuthenticated">
          <span v-if="auth.isPending" class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-400/20 text-amber-200 border border-amber-300/30">⏳ En attente</span>
          <span v-else-if="auth.isApprenant" class="badge-pill">✨ {{ auth.user?.points || 0 }} pts</span>
          <span class="text-sm hidden sm:inline">{{ auth.user?.name }}</span>
          <button @click="handleLogout" class="btn btn-outline !border-white !text-white hover:!bg-white/10 !py-1.5 !px-3 text-sm">
            Déconnexion
          </button>
        </template>
        <template v-else>
          <RouterLink to="/login" class="btn btn-outline !border-white !text-white hover:!bg-white/10 !py-1.5 !px-3 text-sm">Connexion</RouterLink>
          <RouterLink to="/register" class="btn bg-accent-500 hover:bg-accent-600 !py-1.5 !px-3 text-sm">S'inscrire</RouterLink>
        </template>
      </div>
    </nav>
  </header>
</template>
