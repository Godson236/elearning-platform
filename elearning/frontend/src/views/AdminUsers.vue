<script setup>
import { ref, onMounted } from 'vue'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const users = ref([])
const loading = ref(true)
const errorMessage = ref('')
const successMessage = ref('')

async function fetchUsers() {
  try {
    loading.value = true
    const { data } = await api.get('/admin/users')
    users.value = data
    loading.value = false
  } catch (error) {
    errorMessage.value = "Impossible de charger la liste des utilisateurs."
    loading.value = false
  }
}

async function deleteUser(user) {
  if (user.id === auth.user.id) {
    alert("Vous ne pouvez pas supprimer votre propre compte administrateur.")
    return
  }
  
  const confirmMsg = `Voulez-vous vraiment supprimer l'utilisateur "${user.name}" (${user.role}) ? Cette action supprimera également toutes ses données associées.`
  if (!confirm(confirmMsg)) return

  try {
    await api.delete(`/admin/users/${user.id}`)
    users.value = users.value.filter(u => u.id !== user.id)
    successMessage.value = `L'utilisateur ${user.name} a été supprimé avec succès.`
    setTimeout(() => { successMessage.value = '' }, 3000)
  } catch (error) {
    errorMessage.value = error.response?.data?.message || "Une erreur est survenue lors de la suppression de l'utilisateur."
    setTimeout(() => { errorMessage.value = '' }, 4000)
  }
}

onMounted(() => {
  if (auth.isAdmin) {
    fetchUsers()
  }
})
</script>

<template>
  <div class="max-w-6xl mx-auto px-4 py-10">
    <div class="flex flex-col md:flex-row md:items-center md:justify-between mb-8 gap-4">
      <div>
        <h1 class="text-3xl font-display font-bold text-slate-900 dark:text-white">Gestion des Utilisateurs</h1>
        <p class="text-slate-500 mt-1">Espace d'administration pour gérer les enseignants, étudiants et administrateurs.</p>
      </div>
      <div class="bg-primary-50 text-primary-700 px-4 py-2 rounded-lg text-sm font-semibold border border-primary-100 self-start">
        Mode Administrateur Actif
      </div>
    </div>

    <!-- Alertes -->
    <div v-if="successMessage" class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-lg mb-6 text-sm flex items-center gap-2">
      <span>✅</span> {{ successMessage }}
    </div>
    <div v-if="errorMessage" class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-lg mb-6 text-sm flex items-center gap-2">
      <span>⚠️</span> {{ errorMessage }}
    </div>

    <!-- Chargement -->
    <div v-if="loading" class="text-center py-12">
      <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-primary-600 mx-auto"></div>
      <p class="text-slate-400 mt-4">Chargement des utilisateurs...</p>
    </div>

    <div v-else class="bg-white rounded-xl shadow-sm border border-slate-100 overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
          <thead>
            <tr class="bg-slate-50 border-b border-slate-100 text-xs font-semibold text-slate-500 uppercase tracking-wider">
              <th class="py-4 px-6">Nom & Prénom</th>
              <th class="py-4 px-6">Email</th>
              <th class="py-4 px-6">Rôle</th>
              <th class="py-4 px-6">Activité / Cours</th>
              <th class="py-4 px-6 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 text-sm text-slate-700">
            <tr v-for="user in users" :key="user.id" class="hover:bg-slate-50/50 transition">
              <td class="py-4 px-6 font-medium text-slate-900">{{ user.name }}</td>
              <td class="py-4 px-6 text-slate-500">{{ user.email }}</td>
              <td class="py-4 px-6">
                <span 
                  class="px-2.5 py-0.5 rounded-full text-xs font-semibold"
                  :class="{
                    'bg-purple-50 text-purple-700 border border-purple-100': user.role === 'admin',
                    'bg-blue-50 text-blue-700 border border-blue-100': user.role === 'formateur',
                    'bg-amber-50 text-amber-700 border border-amber-100': user.role === 'apprenant'
                  }"
                >
                  {{ user.role === 'admin' ? 'Administrateur' : user.role === 'formateur' ? 'Formateur' : 'Apprenant' }}
                </span>
              </td>
              <td class="py-4 px-6 text-slate-500">
                <span v-if="user.role === 'formateur'">
                  📚 {{ user.courses_created_count }} cours créés
                </span>
                <span v-else-if="user.role === 'apprenant'">
                  🎓 {{ user.enrollments_count }} inscriptions
                </span>
                <span v-else class="text-slate-400">-</span>
              </td>
              <td class="py-4 px-6 text-right">
                <button 
                  v-if="user.id !== auth.user.id"
                  @click="deleteUser(user)" 
                  class="px-3 py-1.5 bg-rose-50 text-rose-600 rounded-lg hover:bg-rose-100 transition text-xs font-semibold"
                >
                  Supprimer
                </button>
                <span v-else class="text-xs text-slate-400 italic font-medium px-3">Moi</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</template>
