<script setup>
import { ref } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { useToastStore } from '../stores/toast'

const auth = useAuthStore()
const router = useRouter()
const route = useRoute()
const toast = useToastStore()

const form = ref({ email: '', password: '' })
const errors = ref({})
const rejectionReason = ref('')
const loading = ref(false)

async function submit() {
  loading.value = true
  errors.value = {}
  rejectionReason.value = ''
  try {
    const data = await auth.login(form.value)
    if (data.user.status === 'pending') {
      toast.info('Votre compte est en attente de validation par un administrateur.')
      router.push('/en-attente')
      return
    }
    toast.success(`Ravi de vous revoir, ${data.user.name} !`)
    const redirect = route.query.redirect || (
      data.user.role === 'apprenant' 
        ? '/tableau-de-bord' 
        : (data.user.role === 'admin' ? '/admin' : '/formateur')
    )
    router.push(redirect)

  } catch (e) {
    rejectionReason.value = e.response?.data?.rejection_reason || ''
    errors.value = e.response?.data?.errors || { general: [e.response?.data?.message || 'Erreur de connexion'] }
    toast.error(errors.value.general?.[0] || 'Erreur lors de la connexion.')
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="min-h-[85vh] flex items-center justify-center px-4 py-12 bg-slate-50 relative overflow-hidden">
    <!-- Fond décoratif avec des lueurs colorées -->
    <div class="absolute top-1/4 left-1/4 w-96 h-96 bg-primary-300/10 rounded-full blur-3xl pointer-events-none"></div>
    <div class="absolute bottom-1/4 right-1/4 w-96 h-96 bg-accent-500/5 rounded-full blur-3xl pointer-events-none"></div>

    <div class="card w-full max-w-md relative z-10 p-8 hover:shadow-lg transition duration-300 border border-slate-100/80">
      <!-- Logo de l'ISI -->
      <div class="flex flex-col items-center mb-8">
        <img src="/logo-isi.png" alt="ISI Logo" class="h-16 w-auto object-contain bg-white rounded-xl shadow-sm p-1.5 border border-slate-100 mb-4" />
        <h1 class="text-2xl font-display font-bold text-primary-900">Bienvenue</h1>
        <p class="text-xs text-slate-400 mt-1">Plateforme E-Learning Interactive</p>
      </div>

      <div v-if="errors.general" class="bg-red-50 text-red-700 text-xs rounded-xl p-3.5 mb-5 border border-red-100 space-y-1">
        <p class="font-semibold">⚠️ {{ errors.general[0] }}</p>
        <p v-if="rejectionReason" class="text-red-600">
          <strong>Motif :</strong> {{ rejectionReason }}
        </p>
      </div>

      <form @submit.prevent="submit" class="space-y-5">
        <div>
          <label class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Adresse Email</label>
          <input
            v-model="form.email"
            type="email"
            required
            class="input mt-1.5 bg-slate-50 border-slate-200 focus:bg-white"
            placeholder="vous@exemple.com"
          />
        </div>
        
        <div>
          <div class="flex justify-between items-center">
            <label class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Mot de passe</label>
          </div>
          <input
            v-model="form.password"
            type="password"
            required
            class="input mt-1.5 bg-slate-50 border-slate-200 focus:bg-white"
            placeholder="••••••••"
          />
        </div>

        <button :disabled="loading" class="btn btn-primary w-full py-2.5 rounded-xl shadow hover:shadow-md transition">
          <span v-if="loading" class="animate-spin text-sm">🌀</span>
          <span>{{ loading ? 'Connexion en cours...' : 'Se connecter' }}</span>
        </button>
      </form>

      <!-- Lien d'inscription -->
      <p class="text-sm text-slate-500 mt-6 text-center">
        Pas encore de compte ?
        <RouterLink to="/register" class="text-primary-700 hover:text-primary-900 font-semibold underline decoration-2 decoration-primary-300">
          Créer un compte
        </RouterLink>
      </p>

      <!-- Comptes de démonstration stylisés -->
      <div class="mt-8 border-t border-slate-100 pt-6">
        <div class="bg-primary-50/50 border border-primary-100 rounded-2xl p-4 text-xs text-primary-900 space-y-2">
          <p class="font-bold flex items-center gap-1 text-primary-800">
            🔑 Comptes de démonstration :
          </p>
          <div class="grid grid-cols-2 gap-2 mt-1">
            <div class="bg-white p-2 rounded-lg border border-primary-50">
              <p class="font-semibold text-slate-500">Formateur</p>
              <p class="text-[10px] text-slate-400 mt-0.5">formateur@elearning.local</p>
              <p class="text-[10px] text-slate-400">pass: password</p>
            </div>
            <div class="bg-white p-2 rounded-lg border border-primary-50">
              <p class="font-semibold text-slate-500">Apprenant</p>
              <p class="text-[10px] text-slate-400 mt-0.5">apprenant@elearning.local</p>
              <p class="text-[10px] text-slate-400">pass: password</p>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>
