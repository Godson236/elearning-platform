<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'
import { useToastStore } from '../stores/toast'

const auth = useAuthStore()
const router = useRouter()
const toast = useToastStore()

const form = ref({ name: '', email: '', password: '', password_confirmation: '', role: 'apprenant', matricule: '', filiere: '', niveau: '', semestre: 'S1' })
const errors = ref({})
const loading = ref(false)

async function submit() {
  loading.value = true
  errors.value = {}
  try {
    const data = await auth.register(form.value)
    if (data.user.status === 'pending') {
      toast.info(data.message || 'Votre compte a été créé et est en attente de validation par un administrateur.')
      router.push('/en-attente')
      return
    }
    toast.success(`Bienvenue sur la plateforme, ${data.user.name} !`)
    router.push(data.user.role === 'apprenant' ? '/tableau-de-bord' : '/formateur')
  } catch (e) {
    errors.value = e.response?.data?.errors || {}
    toast.error('Veuillez corriger les erreurs dans le formulaire.')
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
      <div class="flex flex-col items-center mb-6">
        <img src="/logo-isi.png" alt="ISI Logo" class="h-16 w-auto object-contain bg-white rounded-xl shadow-sm p-1.5 border border-slate-100 mb-4" />
        <h1 class="text-2xl font-display font-bold text-primary-900">Créer un compte</h1>
        <p class="text-xs text-slate-400 mt-1">Rejoignez la plateforme d'apprentissage</p>
      </div>

      <!-- Notice de validation admin -->
      <div class="bg-amber-50 border border-amber-200/70 text-amber-800 text-xs rounded-xl p-3 mb-5 flex items-start gap-2">
        <span>⏳</span>
        <span>Après inscription, votre compte devra être <strong>validé par un administrateur</strong> avant d'accéder à votre tableau de bord.</span>
      </div>

      <form @submit.prevent="submit" class="space-y-4">
        <div>
          <label class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Nom complet</label>
          <input
            v-model="form.name"
            type="text"
            required
            class="input mt-1.5 bg-slate-50 border-slate-200 focus:bg-white"
            placeholder="Ex: Axel Yandoba"
          />
          <p v-if="errors.name" class="text-xs text-red-600 mt-1">⚠️ {{ errors.name[0] }}</p>
        </div>

        <div>
          <label class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Adresse Email</label>
          <input
            v-model="form.email"
            type="email"
            required
            class="input mt-1.5 bg-slate-50 border-slate-200 focus:bg-white"
            placeholder="votre.nom@groupeisi.com"
          />
          <p class="text-[10px] text-slate-400 mt-1">💡 Utilisez votre adresse e-mail institutionnelle de l'ISI.</p>
          <p v-if="errors.email" class="text-xs text-red-600 mt-1">⚠️ {{ errors.email[0] }}</p>
        </div>

        <!-- Inscription réservée uniquement aux Apprenants. Les Formateurs sont ajoutés par l'Admin. -->
        <div class="space-y-4">
          <div>
            <label class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Matricule Étudiant</label>
            <input
              v-model="form.matricule"
              type="text"
              required
              class="input mt-1.5 bg-slate-50 border-slate-200 focus:bg-white"
              placeholder="Ex: ISI-2026-0001"
            />
            <p v-if="errors.matricule" class="text-xs text-red-600 mt-1">⚠️ {{ errors.matricule[0] }}</p>
          </div>

          <div>
            <label class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Filière</label>
            <select v-model="form.filiere" required class="input mt-1.5 bg-slate-50 border-slate-200 focus:bg-white">
              <option value="" disabled>Sélectionnez votre filière</option>
              <option value="Génie Informatique">Génie Informatique</option>
              <option value="Bases de Données">Bases de Données</option>
              <option value="Développement">Développement</option>
              <option value="Réseaux">Réseaux</option>
              <option value="Sécurité">Sécurité</option>
            </select>
            <p v-if="errors.filiere" class="text-xs text-red-600 mt-1">⚠️ {{ errors.filiere[0] }}</p>
          </div>

          <div>
            <label class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Niveau d'études</label>
            <select v-model="form.niveau" required class="input mt-1.5 bg-slate-50 border-slate-200 focus:bg-white">
              <option value="" disabled>Sélectionnez votre niveau</option>
              <option value="L1">Licence 1 (L1)</option>
              <option value="L2">Licence 2 (L2)</option>
              <option value="L3">Licence 3 (L3)</option>
              <option value="M1">Master 1 (M1)</option>
              <option value="M2">Master 2 (M2)</option>
            </select>
            <p v-if="errors.niveau" class="text-xs text-red-600 mt-1">⚠️ {{ errors.niveau[0] }}</p>
          </div>

          <div>
            <label class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Semestre</label>
            <select v-model="form.semestre" required class="input mt-1.5 bg-slate-50 border-slate-200 focus:bg-white">
              <option value="S1">Semestre 1 (S1)</option>
              <option value="S2">Semestre 2 (S2)</option>
            </select>
          </div>
        </div>


        <div>
          <label class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Mot de passe</label>
          <input
            v-model="form.password"
            type="password"
            required
            class="input mt-1.5 bg-slate-50 border-slate-200 focus:bg-white"
            placeholder="••••••••"
          />
          <p v-if="errors.password" class="text-xs text-red-600 mt-1">⚠️ {{ errors.password[0] }}</p>
        </div>

        <div>
          <label class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Confirmer le mot de passe</label>
          <input
            v-model="form.password_confirmation"
            type="password"
            required
            class="input mt-1.5 bg-slate-50 border-slate-200 focus:bg-white"
            placeholder="••••••••"
          />
        </div>

        <button :disabled="loading" class="btn btn-primary w-full py-2.5 rounded-xl shadow hover:shadow-md transition">
          <span v-if="loading" class="animate-spin text-sm">🌀</span>
          <span>{{ loading ? 'Création de compte...' : 'Créer mon compte' }}</span>
        </button>
      </form>

      <!-- Lien de connexion -->
      <p class="text-sm text-slate-500 mt-6 text-center">
        Déjà inscrit ?
        <RouterLink to="/login" class="text-primary-700 hover:text-primary-900 font-semibold underline decoration-2 decoration-primary-300">
          Se connecter
        </RouterLink>
      </p>
    </div>
  </div>
</template>
