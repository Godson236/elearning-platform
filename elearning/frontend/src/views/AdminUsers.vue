<script setup>
import { ref, onMounted } from 'vue'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'
import { useToastStore } from '../stores/toast'

const auth = useAuthStore()
const toast = useToastStore()
const users = ref([])
const loading = ref(true)

// Création d'utilisateur
const showCreateModal = ref(false)
const createForm = ref({ name: '', email: '', password: '', role: 'formateur', matricule: '', filiere: '', niveau: '' })
const createErrors = ref({})
const creating = ref(false)

async function createUser() {
  creating.value = true
  createErrors.value = {}
  try {
    const { data } = await api.post('/admin/users', createForm.value)
    users.value.unshift(data)
    showCreateModal.value = false
    // Réinitialiser
    createForm.value = { name: '', email: '', password: '', role: 'formateur', matricule: '', filiere: '', niveau: '' }
    toast.success("Utilisateur créé avec succès.")
  } catch (error) {
    createErrors.value = error.response?.data?.errors || {}
    toast.error("Erreur lors de la création de l'utilisateur.")
  } finally {
    creating.value = false
  }
}


async function fetchUsers() {
  try {
    loading.value = true
    const { data } = await api.get('/admin/users')
    users.value = data
    loading.value = false
  } catch (error) {
    toast.error("Impossible de charger la liste des utilisateurs.")
    loading.value = false
  }
}

async function deleteUser(user) {
  if (user.id === auth.user.id) {
    toast.error("Vous ne pouvez pas supprimer votre propre compte administrateur.")
    return
  }
  
  const confirmMsg = `Voulez-vous vraiment supprimer l'utilisateur "${user.name}" (${user.role}) ? Cette action supprimera également toutes ses données associées.`
  if (!confirm(confirmMsg)) return

  try {
    await api.delete(`/admin/users/${user.id}`)
    users.value = users.value.filter(u => u.id !== user.id)
    toast.success(`L'utilisateur ${user.name} a été supprimé avec succès.`)
  } catch (error) {
    toast.error(error.response?.data?.message || "Une erreur est survenue lors de la suppression de l'utilisateur.")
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
      <div class="flex items-center gap-3">
        <button 
          @click="showCreateModal = true" 
          class="px-4 py-2.5 bg-primary-700 text-white rounded-xl shadow hover:bg-primary-800 transition text-sm font-semibold flex items-center gap-2"
        >
          ➕ Ajouter un utilisateur
        </button>
        <div class="bg-primary-50 text-primary-700 px-4 py-2 rounded-lg text-sm font-semibold border border-primary-100">
          Mode Administrateur Actif
        </div>
      </div>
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

  <!-- Modal de Création d'Utilisateur -->
  <div v-if="showCreateModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4 z-50 animate-fade-in">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg p-8 relative max-h-[90vh] overflow-y-auto">
      <button @click="showCreateModal = false" class="absolute top-4 right-4 text-slate-400 hover:text-slate-600 text-lg">✕</button>
      
      <h3 class="text-xl font-bold text-slate-900 mb-2">Ajouter un utilisateur</h3>
      <p class="text-xs text-slate-500 mb-6">Créez un nouveau compte (Administrateur, Formateur ou Étudiant) pour l'institut.</p>
      
      <form @submit.prevent="createUser" class="space-y-4">
        <div>
          <label class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Nom complet</label>
          <input v-model="createForm.name" type="text" required class="input mt-1 bg-slate-50 border-slate-200 focus:bg-white" placeholder="Ex: Jean Martin" />
          <p v-if="createErrors.name" class="text-xs text-red-600 mt-1">⚠️ {{ createErrors.name[0] }}</p>
        </div>

        <div>
          <label class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Adresse Email</label>
          <input v-model="createForm.email" type="email" required class="input mt-1 bg-slate-50 border-slate-200 focus:bg-white" placeholder="prenom.nom@groupeisi.com" />
          <p v-if="createErrors.email" class="text-xs text-red-600 mt-1">⚠️ {{ createErrors.email[0] }}</p>
        </div>

        <div>
          <label class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Rôle</label>
          <select v-model="createForm.role" class="input mt-1 bg-slate-50 border-slate-200 focus:bg-white">
            <option value="formateur">Formateur (Enseignant)</option>
            <option value="apprenant">Apprenant (Étudiant)</option>
            <option value="admin">Administrateur</option>
          </select>
        </div>

        <!-- Paramètres spécifiques si Étudiant -->
        <div v-if="createForm.role === 'apprenant'" class="bg-slate-50 p-4 rounded-xl space-y-4 border border-slate-100">
          <div>
            <label class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Matricule Étudiant</label>
            <input v-model="createForm.matricule" type="text" required class="input mt-1 bg-white border-slate-200" placeholder="Ex: ISI-2026-0099" />
            <p v-if="createErrors.matricule" class="text-xs text-red-600 mt-1">⚠️ {{ createErrors.matricule[0] }}</p>
          </div>

          <div>
            <label class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Filière</label>
            <select v-model="createForm.filiere" required class="input mt-1 bg-white border-slate-200">
              <option value="" disabled>Sélectionnez la filière</option>
              <option value="Génie Informatique">Génie Informatique</option>
              <option value="Bases de Données">Bases de Données</option>
              <option value="Développement">Développement</option>
              <option value="Réseaux">Réseaux</option>
              <option value="Sécurité">Sécurité</option>
            </select>
            <p v-if="createErrors.filiere" class="text-xs text-red-600 mt-1">⚠️ {{ createErrors.filiere[0] }}</p>
          </div>

          <div>
            <label class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Niveau d'études</label>
            <select v-model="createForm.niveau" required class="input mt-1 bg-white border-slate-200">
              <option value="" disabled>Sélectionnez le niveau</option>
              <option value="L1">Licence 1 (L1)</option>
              <option value="L2">Licence 2 (L2)</option>
              <option value="L3">Licence 3 (L3)</option>
              <option value="M1">Master 1 (M1)</option>
              <option value="M2">Master 2 (M2)</option>
            </select>
            <p v-if="createErrors.niveau" class="text-xs text-red-600 mt-1">⚠️ {{ createErrors.niveau[0] }}</p>
          </div>
        </div>

        <div>
          <label class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Mot de passe temporaire</label>
          <input v-model="createForm.password" type="password" required class="input mt-1 bg-slate-50 border-slate-200 focus:bg-white" placeholder="Min 6 caractères" />
          <p v-if="createErrors.password" class="text-xs text-red-600 mt-1">⚠️ {{ createErrors.password[0] }}</p>
        </div>

        <div class="flex justify-end gap-3 pt-4">
          <button type="button" @click="showCreateModal = false" class="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-sm font-semibold hover:bg-slate-50 transition">
            Annuler
          </button>
          <button type="submit" :disabled="creating" class="btn btn-primary px-6 py-2 rounded-xl text-sm font-semibold">
            {{ creating ? 'Création...' : 'Créer l\'utilisateur' }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>

