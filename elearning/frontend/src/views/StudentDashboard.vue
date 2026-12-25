<script setup>
import { ref, onMounted } from 'vue'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'
import ProgressBar from '../components/ProgressBar.vue'
import { Bar } from 'vue-chartjs'
import { Chart as ChartJS, Title, Tooltip, Legend, BarElement, CategoryScale, LinearScale } from 'chart.js'

import { useToastStore } from '../stores/toast'

ChartJS.register(Title, Tooltip, Legend, BarElement, CategoryScale, LinearScale)

const auth = useAuthStore()
const toast = useToastStore()
const enrollments = ref([])
const leaderboard = ref([])
const interventions = ref([])
const replyForms = ref({})
const reminders = ref([])
const loading = ref(true)
const showMiniQuiz = ref(false)

function answerMiniQuiz(isCorrect) {
  if (isCorrect) {
    toast.success("Correct ! C'est la bonne réponse. Vous venez de consolider vos bases en UML.")
    showMiniQuiz.value = false
  } else {
    toast.error("Mauvaise réponse. Réessayez ou consultez les exercices corrigés !")
  }
}

async function submitReply(interventionId) {
  const text = replyForms.value[interventionId]
  if (!text?.trim()) return
  try {
    const { data } = await api.post(`/student/interventions/${interventionId}/reply`, { reply: text })
    const idx = interventions.value.findIndex(i => i.id === interventionId)
    interventions.value[idx] = data
    toast.success("Votre réponse a été transmise à l'enseignant !")
    replyForms.value[interventionId] = ''
  } catch (e) {
    toast.error("Erreur lors de la transmission de votre réponse.")
  }
}

const progressChartData = ref({ labels: [], datasets: [] })
const chartOptions = {
  responsive: true,
  maintainAspectRatio: false,
  plugins: {
    legend: { display: false }
  },
  scales: {
    y: {
      min: 0,
      max: 100,
      ticks: {
        callback: (value) => `${value}%`
      }
    }
  }
}

async function load() {
  loading.value = true
  const { data } = await api.get('/my-courses')
  enrollments.value = data
  await auth.fetchMe()

  try {
    const { data: lbData } = await api.get('/leaderboard')
    leaderboard.value = lbData
  } catch (err) {
    console.error('Failed to load leaderboard', err)
  }

  try {
    const { data: intData } = await api.get('/student/interventions')
    interventions.value = intData
  } catch (err) {
    console.error('Failed to load interventions', err)
  }

  try {
    const { data: evData } = await api.get('/events')
    const todayStr = new Date().toISOString().split('T')[0]
    
    const tomorrow = new Date()
    tomorrow.setDate(tomorrow.getDate() + 1)
    const tomorrowStr = tomorrow.toISOString().split('T')[0]

    const list = []
    evData.forEach(e => {
      const timeStr = e.start_time ? ` à ${e.start_time.substring(0, 5)}` : ''
      if (e.start_date === todayStr) {
        if (e.type === 'assignment') {
          list.push({ id: e.id, icon: '📄', text: `Devoir à rendre aujourd'hui : "${e.title}" avant 23h59.` })
        } else if (e.type === 'exam') {
          list.push({ id: e.id, icon: '🟥', text: `Aujourd'hui${timeStr} : EXAMEN de "${e.title}".` })
        } else {
          list.push({ id: e.id, icon: '⏰', text: `Aujourd'hui${timeStr} : Votre cours de "${e.title}" commence.` })
        }
      } else if (e.start_date === tomorrowStr) {
        const typeLabels = { exam: 'Examen', quiz: 'Quiz', course: 'Cours', meeting: 'Réunion', defense: 'Soutenance' }
        const label = typeLabels[e.type] || 'Événement'
        list.push({ id: e.id, icon: '📅', text: `Demain${timeStr} : ${label} de "${e.title}".` })
      }
    })
    reminders.value = list
  } catch (err) {
    console.error('Failed to load events', err)
  }

  progressChartData.value = {
    labels: enrollments.value.map((e) => e.course.title.length > 25 ? e.course.title.substring(0, 22) + '...' : e.course.title),
    datasets: [
      {
        label: 'Progression (%)',
        backgroundColor: '#264fea',
        borderRadius: 6,
        data: enrollments.value.map((e) => e.progress_percent),
      },
    ],
  }

  loading.value = false
}

// Stats calculées
const coursesCount = ref(0)
const completedCount = ref(0)

onMounted(async () => {
  await load()
  coursesCount.value = enrollments.value.length
  completedCount.value = enrollments.value.filter(e => e.completed_at).length
})
</script>

<template>
  <div class="max-w-5xl mx-auto px-4 py-10">
    <!-- En-tête -->
    <div class="mb-8 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-3xl font-display font-bold text-primary-900">Bonjour {{ auth.user?.name }} 👋</h1>
        <p class="text-slate-500 mt-1">Heureux de vous revoir ! Voici un aperçu de vos activités.</p>
      </div>
    </div>

    <!-- Chargement -->
    <div v-if="loading" class="text-slate-400 text-center py-12">
      <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-primary-600 mx-auto"></div>
      <p class="mt-4">Chargement de votre espace...</p>
    </div>

    <template v-else>
      <!-- Alerte de soutien / Remédiation -->
      <div v-if="auth.user?.average_quiz_score !== null && auth.user?.average_quiz_score < 50 && auth.user?.quiz_attempts_count > 0" class="bg-red-50 border border-red-200 text-red-800 p-5 rounded-2xl mb-8 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 shadow-sm">
        <div>
          <p class="font-bold text-base flex items-center gap-1.5">
            <span>⚠️</span> Alerte de Progression : Vous êtes en difficulté
          </p>
          <p class="text-xs text-red-700 mt-1">
            Votre moyenne aux quiz est actuellement de <strong>{{ auth.user.average_quiz_score }}%</strong> (seuil requis : 50%). Pas de panique ! Pour vous aider, la plateforme a automatiquement débloqué des **ressources de soutien** et des exercices d'entraînement complémentaires.
          </p>
        </div>
        <a href="#remediation-section" class="btn bg-red-600 hover:bg-red-700 text-white border-0 text-xs py-2 px-4 shadow shrink-0 rounded-xl transition">
          Consulter les ressources ↓
        </a>
      </div>

      <!-- Rappels du Calendrier -->
      <div v-if="reminders.length > 0" class="mb-8 bg-gradient-to-r from-primary-950 via-primary-900 to-indigo-950 text-white p-5 rounded-2xl shadow-md border border-primary-800">
        <h3 class="font-bold text-xs uppercase tracking-wider text-accent-300 mb-3 flex items-center gap-1.5">
          <span>⏰</span> Rappels importants (Calendrier)
        </h3>
        <ul class="space-y-2">
          <li v-for="r in reminders" :key="r.id" class="flex items-start gap-2.5 text-xs text-slate-100 font-medium">
            <span class="text-sm shrink-0">{{ r.icon }}</span>
            <span class="leading-relaxed">{{ r.text }}</span>
          </li>
        </ul>
      </div>

      <!-- Cartes de stats -->
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="card flex items-center gap-3">
          <span class="text-3xl">{{ auth.user?.level?.icon || '✨' }}</span>
          <div>
            <div class="text-2xl font-bold text-primary-900">{{ auth.user?.points || 0 }} XP</div>
            <div class="text-xs text-slate-500">Niveau {{ auth.user?.level?.name || 'Débutant' }}</div>
          </div>
        </div>
        <div class="card flex items-center gap-3">
          <span class="text-3xl">🔥</span>
          <div>
            <div class="text-2xl font-bold text-primary-900">{{ auth.user?.streak_days || 0 }} j</div>
            <div class="text-xs text-slate-500">
              {{ (auth.user?.streak_days || 0) > 1 ? `${auth.user.streak_days} jours d'affilée` : (auth.user?.streak_days === 1 ? '1 jour actif' : 'Aucune série') }}
            </div>
          </div>
        </div>
        <div class="card flex items-center gap-3">
          <span class="text-3xl">📚</span>
          <div>
            <div class="text-2xl font-bold text-primary-900">{{ coursesCount }}</div>
            <div class="text-xs text-slate-500">Cours suivis</div>
          </div>
        </div>
        <div class="card flex items-center gap-3">
          <span class="text-3xl">🎓</span>
          <div>
            <div class="text-2xl font-bold text-primary-900">{{ completedCount }}</div>
            <div class="text-xs text-slate-500">Cours terminés</div>
          </div>
        </div>
      </div>

      <!-- Progression Gamification : Niveau XP & Prochain Badge -->
      <div v-if="auth.user?.level" class="grid md:grid-cols-2 gap-4 mb-8">
        <!-- Carte Niveau -->
        <div class="card border border-primary-100 bg-gradient-to-br from-white to-primary-50/40">
          <div class="flex items-center justify-between gap-2 mb-3">
            <div class="flex items-center gap-2.5">
              <span class="text-2xl bg-primary-100/70 p-2 rounded-xl">{{ auth.user.level.icon }}</span>
              <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Niveau actuel</p>
                <p class="text-lg font-display font-bold text-primary-900">{{ auth.user.level.name }}</p>
              </div>
            </div>
            <span class="text-xs font-bold px-2.5 py-1 rounded-full bg-primary-100 text-primary-800">
              {{ auth.user.level.current_xp }} XP
            </span>
          </div>

          <ProgressBar :percent="auth.user.level.progress_percent" class="my-2" />

          <div class="flex items-center justify-between text-xs mt-2">
            <span v-if="!auth.user.level.is_max" class="font-semibold text-primary-800">
              Encore {{ auth.user.level.xp_remaining }} XP pour atteindre <strong>{{ auth.user.level.next_level_name }}</strong>
            </span>
            <span v-else class="font-semibold text-emerald-700">
              Niveau maximum atteint ! 🏆
            </span>
            <span class="text-slate-400 font-medium">{{ auth.user.level.progress_percent }}%</span>
          </div>

          <!-- Paliers -->
          <div class="flex items-center justify-between mt-3 pt-3 border-t border-slate-100 text-[10px] font-semibold">
            <span :class="auth.user.level.name === 'Débutant' ? 'text-primary-700 font-bold' : 'text-emerald-600'">
              🌱 Débutant (0)
            </span>
            <span :class="auth.user.level.name === 'Intermédiaire' ? 'text-primary-700 font-bold' : (auth.user.level.current_xp >= 200 ? 'text-emerald-600' : 'text-slate-400')">
              🚀 Intermédiaire (200)
            </span>
            <span :class="auth.user.level.name === 'Expert' ? 'text-primary-700 font-bold' : 'text-slate-400'">
              👑 Expert (500+)
            </span>
          </div>
        </div>

        <!-- Carte Prochain Badge -->
        <div class="card border border-accent-200/70 bg-gradient-to-br from-white to-amber-50/40 flex flex-col justify-between">
          <div v-if="auth.user?.next_badge">
            <div class="flex items-center justify-between gap-2 mb-3">
              <div class="flex items-center gap-2.5">
                <span class="text-2xl bg-amber-100/70 p-2 rounded-xl">{{ auth.user.next_badge.icon }}</span>
                <div>
                  <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Prochain badge</p>
                  <p class="text-lg font-display font-bold text-primary-900">{{ auth.user.next_badge.name }}</p>
                </div>
              </div>
              <span class="text-xs font-bold px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 whitespace-nowrap">
                {{ auth.user.next_badge.current }} / {{ auth.user.next_badge.target }} {{ auth.user.next_badge.unit }}
              </span>
            </div>

            <div class="w-full bg-amber-100 rounded-full h-2.5 overflow-hidden my-2">
              <div
                class="bg-accent-500 h-2.5 rounded-full transition-all duration-500"
                :style="{ width: `${auth.user.next_badge.progress_percent}%` }"
              ></div>
            </div>

            <div class="flex items-center justify-between text-xs mt-2">
              <span class="text-slate-600">{{ auth.user.next_badge.description }}</span>
              <span class="font-bold text-amber-700">{{ auth.user.next_badge.progress_percent }}%</span>
            </div>
          </div>
          <div v-else class="flex items-center gap-3 py-4">
            <span class="text-3xl">🏅</span>
            <div>
              <p class="font-bold text-primary-900">Tous les badges sont débloqués !</p>
              <p class="text-xs text-slate-500">Félicitations pour votre régularité et vos performances.</p>
            </div>
          </div>

          <div class="flex items-center justify-between mt-3 pt-3 border-t border-slate-100 text-[11px]">
            <span class="text-slate-500">
              🔥 Régularité : <strong>{{ auth.user?.streak_days || 0 }} jour{{ (auth.user?.streak_days || 0) > 1 ? 's' : '' }} d'affilée</strong>
            </span>
            <RouterLink to="/badges" class="text-primary-700 font-semibold hover:underline">
              Voir tous les badges →
            </RouterLink>
          </div>
        </div>
      </div>      <!-- Grid layout -->
      <div class="grid md:grid-cols-3 gap-8">
        <!-- Colonne Gauche : Activités & Graphique -->
        <div class="md:col-span-2 space-y-8">
          <!-- Graphique de progression (visible seulement si inscrit à des cours) -->
          <div v-if="enrollments.length > 0" class="card">
            <h2 class="font-semibold text-primary-900 mb-4">Graphique de progression par cours</h2>
            <div style="height: 250px">
              <Bar :data="progressChartData" :options="chartOptions" />
            </div>
          </div>

          <!-- Liste des cours -->
          <div>
            <h2 class="font-semibold text-primary-900 mb-4">Suivi de vos cours</h2>
            <div v-if="enrollments.length === 0" class="card text-center py-12">
              <p class="text-slate-500 mb-4">Vous n'êtes inscrit à aucun cours pour l'instant.</p>
              <RouterLink to="/catalogue" class="btn btn-primary">Découvrir le catalogue</RouterLink>
            </div>

            <div v-else class="grid sm:grid-cols-2 gap-6">
              <div v-for="e in enrollments" :key="e.id" class="card hover:shadow-md transition flex flex-col justify-between">
                <div>
                  <div class="flex items-center justify-between mb-2">
                    <h3 class="font-semibold text-primary-900 line-clamp-1 text-sm">{{ e.course.title }}</h3>
                    <span v-if="e.completed_at" class="text-[10px] bg-green-50 text-green-700 px-2 py-0.5 rounded-full border border-green-100 font-semibold shrink-0">
                      ✅ Terminé
                    </span>
                  </div>
                  <ProgressBar :percent="e.progress_percent" class="my-3" />
                </div>
                <div class="flex items-center justify-between mt-3 text-xs">
                  <span class="text-slate-400 font-medium">{{ e.progress_percent }}% complété</span>
                  <RouterLink :to="{ name: 'course-detail', params: { id: e.course.id } }" class="text-primary-700 font-semibold hover:underline">
                    Continuer →
                  </RouterLink>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Colonne Droite : Badges & Leaderboard -->
        <div class="space-y-6">
          <!-- Relances & Messages de vos Enseignants -->
          <div v-if="interventions.length > 0" class="card bg-accent-50/10 border-accent-200 shadow-sm p-4 rounded-2xl">
            <h2 class="font-bold text-accent-950 text-xs uppercase tracking-wider mb-4 flex items-center gap-2">
              <span>📩</span> Messages des Enseignants
            </h2>
            <div class="space-y-3">
              <div v-for="int in interventions" :key="int.id" class="p-3 bg-white border border-accent-100 rounded-xl shadow-xs">
                <div class="flex items-center justify-between gap-2 mb-1.5">
                  <span class="text-[9px] font-extrabold uppercase px-1.5 py-0.5 rounded" :class="{
                    'bg-blue-50 text-blue-700': int.type === 'message',
                    'bg-purple-50 text-purple-700': int.type === 'rattrapage',
                    'bg-orange-50 text-orange-700': int.type === 'td',
                    'bg-emerald-50 text-emerald-700': int.type === 'exercice'
                  }">
                    {{ int.type }}
                  </span>
                  <span class="text-[8px] text-slate-400 font-semibold">
                    {{ new Date(int.created_at).toLocaleDateString() }}
                  </span>
                </div>
                <p v-if="int.title" class="text-xs font-bold text-slate-800 leading-tight mb-1">
                  {{ int.title }}
                </p>
                <p class="text-[10px] text-slate-600 leading-relaxed whitespace-pre-wrap">
                  {{ int.content }}
                </p>
                <div v-if="int.date" class="mt-2 text-[9px] font-bold text-purple-700 bg-purple-50/50 p-1.5 rounded border border-purple-100 flex items-center gap-1">
                  <span>📅</span> Date : {{ new Date(int.date).toLocaleDateString() }}
                </div>
                <p class="text-[8px] text-slate-400 text-right mt-1.5 italic font-medium">
                  Par {{ int.teacher?.name }}
                </p>

                <!-- Réponse de l'étudiant -->
                <div v-if="int.student_reply" class="mt-2.5 p-2 bg-slate-50 border border-slate-100 rounded-lg shadow-inner">
                  <p class="text-[9px] font-bold text-slate-500">Votre réponse :</p>
                  <p class="text-[10px] text-slate-700 mt-0.5 leading-relaxed">{{ int.student_reply }}</p>
                  <p v-if="int.replied_at" class="text-[8px] text-slate-400 text-right mt-1">
                    transmis le {{ new Date(int.replied_at).toLocaleDateString() }}
                  </p>
                </div>
                <div v-else class="mt-2.5 pt-2 border-t border-slate-100/50">
                  <div class="flex gap-1.5">
                    <input 
                      v-model="replyForms[int.id]" 
                      placeholder="Répondre à l'enseignant..." 
                      class="input text-[10px] py-1 px-2 h-7"
                      @keyup.enter="submitReply(int.id)"
                    />
                    <button @click="submitReply(int.id)" class="px-2.5 py-1 bg-primary-700 hover:bg-primary-800 text-white rounded-lg text-[9px] font-bold shrink-0 transition">
                      Envoyer
                    </button>
                  </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Badges débloqués -->
          <div class="card bg-white border border-slate-100 shadow-sm">
            <h2 class="font-bold text-primary-900 text-sm uppercase tracking-wider mb-4 flex items-center gap-2">
              <span>🎖️</span> Mes Badges Débloqués
            </h2>
            <div v-if="!auth.user?.badges || auth.user?.badges.length === 0" class="text-slate-400 text-xs py-6 text-center border border-dashed border-slate-100 rounded-xl bg-slate-50/50">
              <p class="text-2xl mb-1.5">🌱</p>
              <p class="px-4">Aucun badge débloqué pour le moment. Répondez aux quiz de l'ISI pour gagner vos premiers badges !</p>
            </div>
            <div v-else class="grid grid-cols-1 gap-3">
              <div v-for="badge in auth.user.badges" :key="badge.id" class="flex items-center gap-3 p-3 bg-slate-50/50 rounded-xl border border-slate-100 hover:bg-slate-50 transition">
                <span class="text-2xl bg-white p-1.5 rounded-lg shadow-sm border border-slate-50">{{ badge.icon }}</span>
                <div>
                  <p class="font-bold text-slate-800 text-xs">{{ badge.name }}</p>
                  <p class="text-slate-400 text-[10px] mt-0.5">{{ badge.description }}</p>
                </div>
              </div>
            </div>
          </div>

          <!-- Leaderboard (Tableau d'Honneur) -->
          <div class="card bg-white border border-slate-100 shadow-sm">
            <h2 class="font-bold text-primary-900 text-sm uppercase tracking-wider mb-4 flex items-center gap-2">
              <span>🏆</span> Classement ISI-SUPTECH
            </h2>
            <div class="space-y-2.5">
              <div
                v-for="(user, index) in leaderboard"
                :key="user.id"
                class="flex items-center justify-between p-2.5 rounded-xl border transition"
                :class="user.id === auth.user?.id 
                  ? 'bg-accent-50/30 border-accent-200 text-slate-900 font-semibold shadow-sm' 
                  : 'bg-white border-slate-100 text-slate-600'"
              >
                <div class="flex items-center gap-2">
                  <span class="text-xs font-bold w-5 text-center flex justify-center">
                    <span v-if="index === 0">🥇</span>
                    <span v-else-if="index === 1">🥈</span>
                    <span v-else-if="index === 2">🥉</span>
                    <span v-else class="text-slate-400">{{ index + 1 }}</span>
                  </span>
                  <span class="text-xs truncate max-w-[110px]" :class="user.id === auth.user?.id ? 'text-slate-950 font-bold' : ''">
                    {{ user.name.split(' ')[0] }}
                  </span>
                </div>
                <span class="text-[10px] font-bold text-primary-700 bg-primary-50 px-2 py-0.5 rounded border border-primary-100">
                  {{ user.points }} XP
                </span>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Section de Remédiation (Exercices Supplémentaires) -->
      <div v-if="auth.user?.average_quiz_score !== null && auth.user?.average_quiz_score < 50 && auth.user?.quiz_attempts_count > 0" id="remediation-section" class="card mt-8 border-red-200 bg-red-50/5 shadow-inner">
        <div class="flex items-center gap-2 mb-4">
          <span class="text-2xl">⚡</span>
          <div>
            <h2 class="font-semibold text-primary-900">Ressources de Soutien & Remédiation Débloquées</h2>
            <p class="text-xs text-slate-500">Ces ressources ont été débloquées par l'institut suite à vos difficultés aux quiz.</p>
          </div>
        </div>

        <div class="grid md:grid-cols-3 gap-6">
          <!-- 1. Vidéos complémentaires -->
          <div class="card bg-white border border-slate-100 flex flex-col justify-between p-4 rounded-2xl shadow-sm">
            <div>
              <span class="text-xl">📺</span>
              <h3 class="font-bold text-xs text-slate-800 mt-2">Vidéo complémentaire</h3>
              <p class="text-[11px] text-slate-400 mt-1">Reprenez pas à pas les bases de l'architecture API REST avec Laravel.</p>
            </div>
            <div class="mt-4">
              <a href="https://www.youtube.com/watch?v=PSG35V0tVnU" target="_blank" class="btn btn-outline text-[10px] w-full text-center py-2 bg-slate-50 hover:bg-slate-100 rounded-xl">
                🎥 Regarder la vidéo (12 min)
              </a>
            </div>
          </div>

          <!-- 2. Exercices corrigés -->
          <div class="card bg-white border border-slate-100 flex flex-col justify-between p-4 rounded-2xl shadow-sm">
            <div>
              <span class="text-xl">📝</span>
              <h3 class="font-bold text-xs text-slate-800 mt-2">Exercices corrigés</h3>
              <p class="text-[11px] text-slate-400 mt-1">Téléchargez un exercice de modélisation de base de données avec sa correction détaillée.</p>
            </div>
            <div class="mt-4">
              <a href="/logo-isi.png" download target="_blank" class="btn btn-outline text-[10px] w-full text-center py-2 bg-slate-50 hover:bg-slate-100 rounded-xl">
                📥 Exercice corrigé (PDF)
              </a>
            </div>
          </div>

          <!-- 3. Quiz d'entraînement interactif -->
          <div class="card bg-white border border-slate-100 flex flex-col justify-between p-4 rounded-2xl shadow-sm">
            <div>
              <span class="text-xl">🎯</span>
              <h3 class="font-bold text-xs text-slate-800 mt-2">Quiz d'entraînement</h3>
              <p class="text-[11px] text-slate-400 mt-1">Testez vos connaissances immédiatement avec notre mini-quiz interactif.</p>
            </div>
            <div class="mt-4">
              <button @click="showMiniQuiz = !showMiniQuiz" class="btn btn-primary text-[10px] w-full text-center py-2 rounded-xl">
                {{ showMiniQuiz ? 'Fermer le mini-quiz' : '👉 Lancer le mini-quiz' }}
              </button>
            </div>
          </div>
        </div>

        <!-- Mini Quiz Interactif Déroulant -->
        <div v-if="showMiniQuiz" class="mt-6 p-4 bg-white border border-slate-200 rounded-2xl space-y-3 shadow-inner">
          <p class="text-xs font-bold text-slate-800">
            Mini-Quiz : "Quelle est la principale différence entre une agrégation et une composition en UML ?"
          </p>
          <div class="space-y-2">
            <button @click="answerMiniQuiz(false)" class="w-full text-left text-xs p-2.5 rounded-xl border border-slate-100 hover:bg-slate-50 transition">
              A) Il n'y a aucune différence, ce sont des synonymes exacts.
            </button>
            <button @click="answerMiniQuiz(true)" class="w-full text-left text-xs p-2.5 rounded-xl border border-slate-100 hover:bg-slate-50 transition">
              B) Dans la composition, la destruction de l'objet composé entraîne la destruction de ses composants.
            </button>
            <button @click="answerMiniQuiz(false)" class="w-full text-left text-xs p-2.5 rounded-xl border border-slate-100 hover:bg-slate-50 transition">
              C) L'agrégation est une relation d'héritage alors que la composition est une association simple.
            </button>
          </div>
        </div>
      </div>
    </template>
  </div>
</template>
