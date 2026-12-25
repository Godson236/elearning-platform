<script setup>
import { ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { useToastStore } from '../stores/toast'

const auth = useAuthStore()
const router = useRouter()
const toast = useToastStore()
const checking = ref(false)

const isRejected = computed(() => auth.user?.status === 'rejected')

async function checkStatus() {
  checking.value = true
  try {
    const user = await auth.fetchMe()
    if (user.status === 'approved') {
      toast.success('Votre compte a été validé ! Bienvenue sur votre espace.')
      const dest = user.role === 'admin'
        ? '/admin'
        : (user.role === 'formateur' ? '/formateur' : '/tableau-de-bord')
      router.push(dest)
    } else if (user.status === 'rejected') {
      toast.error('Votre demande d\'inscription a été refusée par l\'administrateur.')
    } else {
      toast.info('Votre compte est toujours en attente de validation.')
    }
  } catch (e) {
    if (e.response?.status !== 401) {
      toast.error('Impossible de vérifier le statut pour le moment.')
    }
  } finally {
    checking.value = false
  }
}

async function handleLogout() {
  await auth.logout()
  router.push('/login')
}
</script>

<template>
  <div class="min-h-[85vh] flex items-center justify-center px-4 py-12 bg-slate-50 relative overflow-hidden">
    <div class="absolute top-1/4 left-1/4 w-96 h-96 bg-amber-300/10 rounded-full blur-3xl pointer-events-none"></div>
    <div class="absolute bottom-1/4 right-1/4 w-96 h-96 bg-primary-300/10 rounded-full blur-3xl pointer-events-none"></div>

    <div class="card w-full max-w-lg relative z-10 p-8 border border-slate-100/80 text-center">
      <div class="flex flex-col items-center mb-6">
        <img src="/logo-isi.png" alt="ISI Logo" class="h-14 w-auto object-contain bg-white rounded-xl shadow-sm p-1.5 border border-slate-100 mb-5" />

        <div
          v-if="!isRejected"
          class="h-16 w-16 rounded-2xl bg-amber-50 border border-amber-200 flex items-center justify-center text-3xl mb-4"
        >
          ⏳
        </div>
        <div
          v-else
          class="h-16 w-16 rounded-2xl bg-red-50 border border-red-200 flex items-center justify-center text-3xl mb-4"
        >
          ⛔
        </div>

        <span
          class="px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wide mb-3"
          :class="isRejected ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-800'"
        >
          {{ isRejected ? 'Inscription refusée' : 'Compte en attente de validation' }}
        </span>

        <h1 class="text-2xl font-display font-bold text-primary-900">
          {{ isRejected ? 'Demande refusée' : 'Merci pour votre inscription !' }}
        </h1>

        <p v-if="!isRejected" class="text-sm text-slate-600 mt-3 leading-relaxed">
          Votre compte a bien été créé. Avant d'accéder à votre tableau de bord, un
          <strong>administrateur de l'ISI-SUPTECH</strong> doit vérifier et valider votre inscription.
        </p>
        <div v-else class="text-sm text-red-700 bg-red-50 border border-red-100 rounded-xl p-4 mt-3 w-full text-left">
          <p class="font-semibold">Votre demande d'inscription a été refusée par l'administrateur.</p>
          <p v-if="auth.user?.rejection_reason" class="mt-1 text-red-600">
            <strong>Motif :</strong> {{ auth.user.rejection_reason }}
          </p>
        </div>
      </div>

      <!-- Récapitulatif du profil soumis -->
      <div v-if="auth.user" class="bg-slate-50 border border-slate-200/70 rounded-xl p-4 text-left text-xs text-slate-600 space-y-2 mb-6">
        <p class="font-semibold text-slate-800 uppercase tracking-wide text-[11px] mb-2">Informations enregistrées</p>
        <div class="flex justify-between gap-2">
          <span class="text-slate-400">Nom complet</span>
          <span class="font-semibold text-slate-800">{{ auth.user.name }}</span>
        </div>
        <div class="flex justify-between gap-2">
          <span class="text-slate-400">Email</span>
          <span class="font-semibold text-slate-800">{{ auth.user.email }}</span>
        </div>
        <div v-if="auth.user.matricule" class="flex justify-between gap-2">
          <span class="text-slate-400">Matricule</span>
          <span class="font-semibold text-slate-800">{{ auth.user.matricule }}</span>
        </div>
        <div v-if="auth.user.filiere" class="flex justify-between gap-2">
          <span class="text-slate-400">Filière / Niveau</span>
          <span class="font-semibold text-slate-800">{{ auth.user.filiere }} ({{ auth.user.niveau }})</span>
        </div>
      </div>

      <div class="flex flex-col sm:flex-row gap-3 justify-center">
        <button
          v-if="!isRejected"
          @click="checkStatus"
          :disabled="checking"
          class="btn btn-primary py-2.5 px-5 rounded-xl shadow hover:shadow-md transition"
        >
          <span v-if="checking" class="animate-spin">🌀</span>
          <span>{{ checking ? 'Vérification...' : 'Vérifier mon statut' }}</span>
        </button>

        <RouterLink
          to="/catalogue"
          class="btn btn-outline py-2.5 px-5 rounded-xl"
        >
          Parcourir le catalogue
        </RouterLink>
      </div>

      <button
        @click="handleLogout"
        class="mt-6 text-xs text-slate-500 hover:text-red-600 underline transition"
      >
        Se déconnecter
      </button>
    </div>
  </div>
</template>
