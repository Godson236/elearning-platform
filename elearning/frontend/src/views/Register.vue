<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const router = useRouter()

const form = ref({ name: '', email: '', password: '', password_confirmation: '', role: 'apprenant' })
const errors = ref({})
const loading = ref(false)

async function submit() {
  loading.value = true
  errors.value = {}
  try {
    const data = await auth.register(form.value)
    router.push(data.user.role === 'apprenant' ? '/tableau-de-bord' : '/formateur')
  } catch (e) {
    errors.value = e.response?.data?.errors || {}
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="max-w-md mx-auto mt-16 px-4">
    <div class="card">
      <h1 class="text-2xl font-display font-bold text-primary-900 mb-1">Créer un compte</h1>
      <p class="text-sm text-slate-500 mb-6">Rejoignez la plateforme en quelques secondes.</p>

      <form @submit.prevent="submit" class="space-y-4">
        <div>
          <label class="text-sm font-medium">Nom complet</label>
          <input v-model="form.name" type="text" required class="input mt-1" />
          <p v-if="errors.name" class="text-xs text-red-600 mt-1">{{ errors.name[0] }}</p>
        </div>
        <div>
          <label class="text-sm font-medium">Email</label>
          <input v-model="form.email" type="email" required class="input mt-1" />
          <p v-if="errors.email" class="text-xs text-red-600 mt-1">{{ errors.email[0] }}</p>
        </div>
        <div>
          <label class="text-sm font-medium">Je suis</label>
          <select v-model="form.role" class="input mt-1">
            <option value="apprenant">Apprenant</option>
            <option value="formateur">Formateur</option>
          </select>
        </div>
        <div>
          <label class="text-sm font-medium">Mot de passe</label>
          <input v-model="form.password" type="password" required class="input mt-1" />
          <p v-if="errors.password" class="text-xs text-red-600 mt-1">{{ errors.password[0] }}</p>
        </div>
        <div>
          <label class="text-sm font-medium">Confirmer le mot de passe</label>
          <input v-model="form.password_confirmation" type="password" required class="input mt-1" />
        </div>
        <button :disabled="loading" class="btn btn-primary w-full">
          {{ loading ? 'Création...' : 'Créer mon compte' }}
        </button>
      </form>

      <p class="text-sm text-slate-500 mt-4 text-center">
        Déjà inscrit ?
        <RouterLink to="/login" class="text-primary-700 font-medium">Se connecter</RouterLink>
      </p>
    </div>
  </div>
</template>
