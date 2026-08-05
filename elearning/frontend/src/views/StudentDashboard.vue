<script setup>
import { ref, onMounted } from 'vue'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'
import ProgressBar from '../components/ProgressBar.vue'

const auth = useAuthStore()
const enrollments = ref([])
const loading = ref(true)

async function load() {
  loading.value = true
  const { data } = await api.get('/my-courses')
  enrollments.value = data
  await auth.fetchMe()
  loading.value = false
}

onMounted(load)
</script>

<template>
  <div class="max-w-5xl mx-auto px-4 py-10">
    <div class="mb-8 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-3xl font-display font-bold text-primary-900">Bonjour {{ auth.user?.name }} 👋</h1>
        <p class="text-slate-500 mt-1">Voici l'état de votre progression.</p>
      </div>
      <div class="card !p-4 flex items-center gap-3">
        <span class="text-3xl">✨</span>
        <div>
          <div class="text-2xl font-bold text-primary-900">{{ auth.user?.points || 0 }}</div>
          <div class="text-xs text-slate-500">points cumulés</div>
        </div>
      </div>
    </div>

    <div v-if="loading" class="text-slate-400">Chargement...</div>

    <div v-else-if="enrollments.length === 0" class="card text-center py-12">
      <p class="text-slate-500 mb-4">Vous n'êtes inscrit à aucun cours pour l'instant.</p>
      <RouterLink to="/catalogue" class="btn btn-primary">Découvrir le catalogue</RouterLink>
    </div>

    <div v-else class="grid sm:grid-cols-2 gap-6">
      <div v-for="e in enrollments" :key="e.id" class="card">
        <div class="flex items-center justify-between mb-2">
          <h2 class="font-semibold text-primary-900">{{ e.course.title }}</h2>
          <span v-if="e.completed_at" class="text-xs text-green-600 font-semibold">✅ Terminé</span>
        </div>
        <ProgressBar :percent="e.progress_percent" />
        <div class="flex items-center justify-between mt-3">
          <span class="text-xs text-slate-400">{{ e.progress_percent }}% complété</span>
          <RouterLink :to="{ name: 'course-detail', params: { id: e.course.id } }" class="text-sm text-primary-700 font-medium">
            Continuer →
          </RouterLink>
        </div>
      </div>
    </div>
  </div>
</template>
