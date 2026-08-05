<script setup>
import { ref } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const router = useRouter()
const route = useRoute()

const form = ref({ email: '', password: '' })
const errors = ref({})
const loading = ref(false)

async function submit() {
  loading.value = true
  errors.value = {}
  try {
    const data = await auth.login(form.value)
    const redirect = route.query.redirect || (data.user.role === 'apprenant' ? '/tableau-de-bord' : '/formateur')
    router.push(redirect)
  } catch (e) {
    errors.value = e.response?.data?.errors || { general: [e.response?.data?.message || 'Erreur de connexion'] }
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="max-w-md mx-auto mt-16 px-4">
    <div class="card">
      <h1 class="text-2xl font-display font-bold text-primary-900 mb-1">Connexion</h1>
      <p class="text-sm text-slate-500 mb-6">Accédez à votre espace de formation.</p>

      <div v-if="errors.general" class="bg-red-50 text-red-700 text-sm rounded-lg p-3 mb-4">
        {{ errors.general[0] }}
      </div>

      <form @submit.prevent="submit" class="space-y-4">
        <div>
          <label class="text-sm font-medium">Email</label>
          <input v-model="form.email" type="email" required class="input mt-1" placeholder="vous@exemple.com" />
        </div>
        <div>
          <label class="text-sm font-medium">Mot de passe</label>
          <input v-model="form.password" type="password" required class="input mt-1" placeholder="••••••••" />
        </div>
        <button :disabled="loading" class="btn btn-primary w-full">
          {{ loading ? 'Connexion...' : 'Se connecter' }}
        </button>
      </form>

      <p class="text-sm text-slate-500 mt-4 text-center">
        Pas encore de compte ?
        <RouterLink to="/register" class="text-primary-700 font-medium">Créer un compte</RouterLink>
      </p>

      <div class="mt-6 border-t pt-4 text-xs text-slate-400">
        <p class="font-medium mb-1">Comptes de démonstration :</p>
        <p>Formateur : formateur@elearning.local / password</p>
        <p>Apprenant : apprenant@elearning.local / password</p>
      </div>
    </div>
  </div>
</template>
