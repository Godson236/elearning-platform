<script setup>
import { ref, computed, onMounted } from 'vue'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'
import { useToastStore } from '../stores/toast'

const auth = useAuthStore()
const toast = useToastStore()
const users = ref([])
const loading = ref(true)
const statusFilter = ref('all')

const filteredUsers = computed(() => {
  if (statusFilter.value === 'all') return users.value
  return users.value.filter(u => (u.status || 'approved') === statusFilter.value)
})
const pendingCount = computed(() => users.value.filter(u => u.status === 'pending').length)
const approvedCount = computed(() => users.value.filter(u => !u.status || u.status === 'approved').length)
const rejectedCount = computed(() => users.value.filter(u => u.status === 'rejected').length)

// Création d'utilisateur
const showCreateModal = ref(false)
const createForm = ref({ name: '', email: '', password: '', role: 'formateur', matricule: '', filiere: '', niveau: '' })
const createErrors = ref({})
const creating = ref(false)

// Refus d'inscription
const showRejectModal = ref(false)
const userToReject = ref(null)
const rejectReason = ref('')
const rejecting = ref(false)
const processingUserId = ref(null)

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

async function approveUser(user) {
  processingUserId.value = user.id
  try {
    const { data } = await api.post(`/admin/users/${user.id}/approve`)
    const idx = users.value.findIndex(u => u.id === user.id)
    if (idx !== -1) users.value[idx] = data.user
    toast.success(data.message || `Le compte de ${user.name} a été validé.`)
  } catch (error) {
    toast.error(error.response?.data?.message || "Erreur lors de la validation du compte.")
  } finally {
    processingUserId.value = null
  }
}

function openRejectModal(user) {
  userToReject.value = user
  rejectReason.value = ''
  showRejectModal.value = true
}

async function confirmReject() {
  if (!userToReject.value) return
  rejecting.value = true
  try {
    const { data } = await api.post(`/admin/users/${userToReject.value.id}/reject`, {
      reason: rejectReason.value.trim() || null,
    })
    const idx = users.value.findIndex(u => u.id === userToReject.value.id)
    if (idx !== -1) users.value[idx] = data.user
    toast.success(data.message || `Le compte de ${userToReject.value.name} a été refusé.`)
    showRejectModal.value = false
    userToReject.value = null
    rejectReason.value = ''
  } catch (error) {
    toast.error(error.response?.data?.message || "Erreur lors du refus du compte.")
  } finally {
    rejecting.value = false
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


    <!-- Filtres par statut -->
    <div v-if="!loading" class="flex flex-wrap gap-2 mb-5">
      <button
        @click="statusFilter = 'all'"
        class="px-3.5 py-1.5 rounded-xl text-xs font-semibold transition border"
        :class="statusFilter === 'all' ? 'bg-primary-900 text-white border-primary-900' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'"
      >
        Tous ({{ users.length }})
      </button>
      <button
        @click="statusFilter = 'pending'"
        class="px-3.5 py-1.5 rounded-xl text-xs font-semibold transition border"
        :class="statusFilter === 'pending' ? 'bg-amber-500 text-white border-amber-500' : 'bg-amber-50 text-amber-800 border-amber-200 hover:bg-amber-100'"
      >
        ⏳ En attente ({{ pendingCount }})
      </button>
      <button
        @click="statusFilter = 'approved'"
        class="px-3.5 py-1.5 rounded-xl text-xs font-semibold transition border"
        :class="statusFilter === 'approved' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100'"
      >
        ✅ Validés ({{ approvedCount }})
      </button>
      <button
        @click="statusFilter = 'rejected'"
        class="px-3.5 py-1.5 rounded-xl text-xs font-semibold transition border"
        :class="statusFilter === 'rejected' ? 'bg-rose-600 text-white border-rose-600' : 'bg-rose-50 text-rose-700 border-rose-200 hover:bg-rose-100'"
      >
        ⛔ Refusés ({{ rejectedCount }})
      </button>
    </div>

    <!-- Chargement -->
    <div v-if="loading" class="text-center py-12">
      <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-primary-600 mx-auto"></div>
      <p class="text-slate-400 mt-4">Chargement des utilisateurs...</p>
    </div>

    <div v-else-if="filteredUsers.length === 0" class="bg-white rounded-xl shadow-sm border border-slate-100 p-10 text-center text-slate-400 text-sm">
      Aucun utilisateur dans cette catégorie.
    </div>

    <div v-else class="bg-white rounded-xl shadow-sm border border-slate-100 overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse">
          <thead>
            <tr class="bg-slate-50 border-b border-slate-100 text-xs font-semibold text-slate-500 uppercase tracking-wider">
              <th class="py-4 px-6">Nom & Prénom</th>
              <th class="py-4 px-6">Email</th>
              <th class="py-4 px-6">Rôle</th>
              <th class="py-4 px-6">Statut</th>
              <th class="py-4 px-6">Activité / Cours</th>
              <th class="py-4 px-6 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 text-sm text-slate-700">
            <tr v-for="user in filteredUsers" :key="user.id" class="hover:bg-slate-50/50 transition" :class="{ 'bg-amber-50/30': user.status === 'pending' }">
              <td class="py-4 px-6">
                <div class="font-medium text-slate-900">{{ user.name }}</div>
                <div v-if="user.matricule" class="text-[10px] text-slate-400 mt-0.5">Matricule: {{ user.matricule }}</div>
              </td>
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
              <td class="py-4 px-6">
                <span
                  class="px-2.5 py-0.5 rounded-full text-xs font-semibold"
                  :class="{
                    'bg-amber-100 text-amber-800 border border-amber-200': user.status === 'pending',
                    'bg-emerald-100 text-emerald-700 border border-emerald-200': !user.status || user.status === 'approved',
                    'bg-rose-100 text-rose-700 border border-rose-200': user.status === 'rejected'
                  }"
                >
                  {{ user.status === 'pending' ? '⏳ En attente' : user.status === 'rejected' ? '⛔ Refusé' : '✅ Validé' }}
                </span>
                <div v-if="user.status === 'rejected' && user.rejection_reason" class="text-[10px] text-rose-500 mt-0.5 max-w-[160px] truncate" :title="user.rejection_reason">
                  {{ user.rejection_reason }}
                </div>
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
                <div v-if="user.id !== auth.user.id" class="flex items-center justify-end gap-1.5 flex-wrap">
                  <button
                    v-if="user.status === 'pending' || user.status === 'rejected'"
                    @click="approveUser(user)"
                    :disabled="processingUserId === user.id"
                    class="px-3 py-1.5 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-lg hover:bg-emerald-100 transition text-xs font-semibold"
                  >
                    Valider
                  </button>
                  <button
                    v-if="user.status === 'pending' || !user.status || user.status === 'approved'"
                    @click="openRejectModal(user)"
                    :disabled="processingUserId === user.id"
                    class="px-3 py-1.5 bg-amber-50 text-amber-700 border border-amber-200 rounded-lg hover:bg-amber-100 transition text-xs font-semibold"
                  >
                    Refuser
                  </button>
                  <button 
                    @click="deleteUser(user)" 
                    class="px-3 py-1.5 bg-rose-50 text-rose-600 rounded-lg hover:bg-rose-100 transition text-xs font-semibold"
                  >
                    Supprimer
                  </button>
                </div>
                <span v-else class="text-xs text-slate-400 italic font-medium px-3">Moi</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Modal de Refus d'Inscription -->
  <div v-if="showRejectModal" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4 z-50 animate-fade-in">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 relative border border-slate-100">
      <button @click="showRejectModal = false" class="absolute top-4 right-4 text-slate-400 hover:text-slate-600 text-lg">✕</button>

      <h3 class="text-lg font-bold text-slate-900 mb-1">Refuser l'inscription</h3>
      <p class="text-xs text-slate-500 mb-4">
        Vous êtes sur le point de refuser l'accès de <strong>{{ userToReject?.name }}</strong> ({{ userToReject?.email }}). Ses sessions actives seront immédiatement déconnectées.
      </p>

      <form @submit.prevent="confirmReject" class="space-y-4">
        <div>
          <label class="text-xs font-semibold text-slate-600 uppercase tracking-wide">Motif du refus (optionnel)</label>
          <textarea
            v-model="rejectReason"
            rows="3"
            class="input mt-1 bg-slate-50 border-slate-200 focus:bg-white"
            placeholder="Ex: Matricule introuvable dans les registres de l'ISI..."
          ></textarea>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" @click="showRejectModal = false" class="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl text-sm font-semibold hover:bg-slate-50 transition">
            Annuler
          </button>
          <button type="submit" :disabled="rejecting" class="px-5 py-2 bg-rose-600 text-white rounded-xl text-sm font-semibold hover:bg-rose-700 transition">
            {{ rejecting ? 'Refus...' : 'Confirmer le refus' }}
          </button>
        </div>
      </form>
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

