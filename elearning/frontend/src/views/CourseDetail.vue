<script setup>
import { ref, onMounted, computed } from 'vue'
import { useRoute } from 'vue-router'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'
import ProgressBar from '../components/ProgressBar.vue'

const props = defineProps({ id: { type: [String, Number], required: true } })
const route = useRoute()
const auth = useAuthStore()

const course = ref(null)
const enrollment = ref(null)
const enrolling = ref(false)
const loading = ref(true)

const totalLessons = computed(() => {
  if (!course.value) return 0
  return course.value.modules.reduce((sum, m) => sum + m.lessons.length, 0)
})

async function load() {
  loading.value = true
  const { data } = await api.get(`/courses/${route.params.id || props.id}`)
  course.value = data

  if (auth.isAuthenticated) {
    try {
      const res = await api.get(`/courses/${course.value.id}/progress`)
      enrollment.value = res.data
    } catch (e) {
      enrollment.value = null
    }
  }
  loading.value = false
}

async function enroll() {
  enrolling.value = true
  await api.post(`/courses/${course.value.id}/enroll`)
  await load()
  enrolling.value = false
}

onMounted(load)
</script>

<template>
  <div v-if="loading" class="max-w-5xl mx-auto px-4 py-10 text-slate-400">Chargement...</div>

  <div v-else-if="course" class="max-w-5xl mx-auto px-4 py-10">
    <!-- Bandeau Live Visioconférence -->
    <div v-if="course.is_live && enrollment" class="bg-gradient-to-r from-rose-600 via-red-600 to-rose-700 text-white p-5 rounded-2xl mb-8 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 shadow-lg shadow-red-500/10 border border-red-500/30">
      <div>
        <p class="font-extrabold text-base flex items-center gap-2">
          <span class="inline-block h-2.5 w-2.5 bg-white rounded-full animate-pulse"></span> 
          🎥 Cours en direct visioconférence !
        </p>
        <p class="text-xs text-rose-100 mt-1">
          Votre enseignant a démarré une session de cours interactive en temps réel. Cliquez ci-contre pour la rejoindre.
        </p>
      </div>
      <RouterLink :to="{ name: 'live-classroom', params: { id: course.id } }" class="btn bg-white hover:bg-slate-100 text-red-600 font-bold border-0 text-xs py-2.5 px-4 shadow rounded-xl shrink-0 transition self-start sm:self-auto">
        🚀 Rejoindre le cours en direct
      </RouterLink>
    </div>

    <div class="mb-8">
      <span class="badge-pill">{{ course.category || 'Général' }}</span>
      <h1 class="text-3xl font-display font-bold text-primary-900 mt-3">{{ course.title }}</h1>
      <p class="text-slate-500 mt-2">{{ course.description }}</p>
      <p class="text-sm text-slate-400 mt-2">👤 Formateur : {{ course.formateur?.name }} · {{ totalLessons }} leçons</p>
    </div>

    <div v-if="!auth.isAuthenticated" class="card mb-8">
      <p class="mb-3">Connectez-vous pour suivre ce cours et gagner des points.</p>
      <RouterLink :to="{ name: 'login', query: { redirect: route.fullPath } }" class="btn btn-primary">Se connecter</RouterLink>
    </div>

    <div v-else-if="!enrollment" class="card mb-8">
      <p class="mb-3">Vous n'êtes pas encore inscrit à ce cours.</p>
      <button @click="enroll" :disabled="enrolling" class="btn btn-primary">
        {{ enrolling ? 'Inscription...' : "S'inscrire au cours" }}
      </button>
    </div>

    <div v-else class="card mb-8">
      <div class="flex items-center justify-between mb-2">
        <span class="font-medium">Votre progression</span>
        <span class="text-sm text-slate-500">{{ enrollment.progress_percent }}%</span>
      </div>
      <ProgressBar :percent="enrollment.progress_percent" />
      <p v-if="enrollment.completed_at" class="text-sm text-green-600 mt-3">
        🎉 Cours terminé ! Consultez votre certificat dans « Mes certificats ».
      </p>
    </div>

    <div class="space-y-6">
      <div v-for="module in course.modules" :key="module.id" class="card">
        <h2 class="font-semibold text-primary-900 mb-3">{{ module.title }}</h2>

        <ul class="divide-y divide-slate-100">
          <li v-for="lesson in module.lessons" :key="lesson.id" class="py-3 flex items-center justify-between">
            <span>📄 {{ lesson.title }}</span>
            <RouterLink
              v-if="auth.isAuthenticated && enrollment"
              :to="{ name: 'lesson', params: { id: lesson.id } }"
              class="text-sm text-primary-700 font-medium"
            >
              Ouvrir →
            </RouterLink>
          </li>

          <li v-for="quiz in module.quizzes" :key="'quiz-'+quiz.id" class="py-3 flex items-center justify-between bg-accent-400/5 -mx-5 px-5">
            <span>📝 {{ quiz.title }} <span class="text-xs text-slate-400">(quiz)</span></span>
            <RouterLink
              v-if="auth.isAuthenticated && enrollment"
              :to="{ name: 'quiz', params: { id: quiz.id } }"
              class="text-sm text-primary-700 font-medium"
            >
              Passer le quiz →
            </RouterLink>
          </li>
        </ul>
      </div>
    </div>
  </div>
</template>
