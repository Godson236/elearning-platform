<script setup>
import { ref, computed, onMounted } from 'vue'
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
const classLeaderboard = ref({
  missing_class: false,
  class_label: null,
  classmates_count: 0,
  class_size: 0,
  top: [],
  my_entry: null,
})
const interventions = ref([])
const replyForms = ref({})
const reminders = ref([])
const loading = ref(true)
const showMiniQuiz = ref(false)

// Filtres "Tous mes cours"
const filterTeacher = ref('all')
const filterStatus = ref('all') // 'all' | 'in_progress' | 'completed'

// KPI globaux calculés par cours
const coursesCount = computed(() => enrollments.value.length)
const completedCount = computed(() => enrollments.value.filter((e) => e.completed_at).length)

const averageProgress = computed(() => {
  if (enrollments.value.length === 0) return 0
  const sum = enrollments.value.reduce((acc, e) => acc + (e.progress_percent || 0), 0)
  return Math.round(sum / enrollments.value.length)
})

const globalAverageGrade = computed(() => {
  const graded = enrollments.value.filter((e) => e.course_average_score !== null && e.course_average_score !== undefined)
  if (graded.length === 0) return null
  const sum = graded.reduce((acc, e) => acc + Number(e.course_average_score), 0)
  return Math.round((sum / graded.length) * 10) / 10
})

// "Continuer" : les 3 cours non terminés avec l'activité la plus récente
const continueCourses = computed(() => {
  return [...enrollments.value]
    .filter((e) => !e.completed_at)
    .sort((a, b) => {
      const da = new Date(a.last_activity_at || a.updated_at || a.created_at).getTime()
      const db = new Date(b.last_activity_at || b.updated_at || b.created_at).getTime()
      return db - da
    })
    .slice(0, 3)
})

// Liste unique des enseignants pour le filtre
const availableTeachers = computed(() => {
  const map = new Map()
  for (const e of enrollments.value) {
    const t = e.course?.formateur
    if (t && !map.has(t.id)) {
      map.set(t.id, t)
    }
  }
  return Array.from(map.values()).sort((a, b) => a.name.localeCompare(b.name))
})

const filteredEnrollments = computed(() => {
  return enrollments.value.filter((e) => {
    if (filterTeacher.value !== 'all' && e.course?.formateur?.id !== Number(filterTeacher.value)) {
      return false
    }
    if (filterStatus.value === 'completed' && !e.completed_at) return false
    if (filterStatus.value === 'in_progress' && e.completed_at) return false
    return true
  })
})

function riskBadge(level) {
  if (level === 'eleve') return { label: 'Risque élevé', cls: 'bg-rose-100 text-rose-700 border-rose-200' }
  if (level === 'modere') return { label: 'Risque modéré', cls: 'bg-amber-100 text-amber-800 border-amber-200' }
  return { label: 'Risque faible', cls: 'bg-emerald-100 text-emerald-700 border-emerald-200' }
}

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
    const idx = interventions.value.findIndex((i) => i.id === interventionId)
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
    legend: { display: false },
  },
  scales: {
    y: {
      min: 0,
      max: 100,
      ticks: {
        callback: (value) => `${value}%`,
      },
    },
  },
}

async function load() {
  loading.value = true
  const { data } = await api.get('/my-courses')
  enrollments.value = data
  await auth.fetchMe()

  try {
    const { data: lbData } = await api.get('/leaderboard')
    classLeaderboard.value = lbData
  } catch (err) {
    console.error('Failed to load class leaderboard', err)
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
    evData.forEach((e) => {
      const timeStr = e.start_time ? ` à ${e.start_time.substring(0, 5)}` : ''
      if (e.start_date === todayStr) {
        if (e.type === 'assignment') {
          list.push({ id: e.id, icon: '📄', text: `Devoir à rendre aujourd'hui : "${e.title}" avant 23h59.` })
        } else if (e.type === 'exam') {
          list.push({ id: e.id, icon: '🟥', text: `Aujourd'hui${timeStr} : EXAMEN de "${e.title}".` })
        } else {
          list.push({ id: e.id, icon: '⏰', text: `Aujourd'hui${timeStr} : "${e.title}".` })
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
    labels: enrollments.value.map((e) => (e.course?.title?.length > 22 ? e.course.title.substring(0, 20) + '...' : e.course?.title || '')),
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

onMounted(load)
</script>

<template>
  <div class="max-w-6xl mx-auto px-4 py-10">
    <!-- En-tête : Ma classe -->
    <div class="mb-8 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-3xl font-display font-bold text-primary-900">
          <template v-if="auth.user?.class_label">
            Ma classe : {{ auth.user.class_label }}
          </template>
          <template v-else>
            Bonjour {{ auth.user?.name }} 👋
          </template>
        </h1>
        <p v-if="auth.user?.class_label" class="text-slate-500 mt-1 flex flex-wrap items-center gap-2">
          <span>Bonjour <strong>{{ auth.user?.name }}</strong></span>
          <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-primary-50 text-primary-700 border border-primary-100">
            👥 {{ auth.user?.classmates_count ?? classLeaderboard.classmates_count ?? 0 }} camarade{{ (auth.user?.classmates_count ?? 0) > 1 ? 's' : '' }}
          </span>
        </p>
        <p v-else class="text-amber-700 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2 text-xs font-semibold mt-2 inline-block">
          ⚠️ Votre classe n'est pas encore définie, contactez l'administration.
        </p>
      </div>
      <RouterLink to="/catalogue" class="btn btn-primary text-sm self-start sm:self-auto">
        📚 Mes matières
      </RouterLink>
    </div>

    <!-- Chargement -->
    <div v-if="loading" class="text-slate-400 text-center py-12">
      <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-primary-600 mx-auto"></div>
      <p class="mt-4">Chargement de votre espace...</p>
    </div>

    <template v-else>
      <!-- Rappels du Calendrier -->
      <div v-if="reminders.length > 0" class="mb-6 bg-gradient-to-r from-primary-950 via-primary-900 to-indigo-950 text-white p-5 rounded-2xl shadow-md border border-primary-800">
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

      <!-- 4 KPI principaux demandés : Points, Nombre de cours, Progression moyenne, Moyenne générale -->
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <div class="card flex items-center gap-3">
          <span class="text-3xl">✨</span>
          <div>
            <div class="text-2xl font-bold text-primary-900">{{ auth.user?.points || 0 }} XP</div>
            <div class="text-xs text-slate-500">Points (tous cours)</div>
          </div>
        </div>
        <div class="card flex items-center gap-3">
          <span class="text-3xl">📚</span>
          <div>
            <div class="text-2xl font-bold text-primary-900">{{ coursesCount }}</div>
            <div class="text-xs text-slate-500">Cours suivis ({{ completedCount }} terminé{{ completedCount > 1 ? 's' : '' }})</div>
          </div>
        </div>
        <div class="card flex items-center gap-3">
          <span class="text-3xl">📈</span>
          <div>
            <div class="text-2xl font-bold text-primary-900">{{ averageProgress }}%</div>
            <div class="text-xs text-slate-500">Progression moyenne</div>
          </div>
        </div>
        <div class="card flex items-center gap-3">
          <span class="text-3xl">🎯</span>
          <div>
            <div class="text-2xl font-bold text-primary-900">
              {{ globalAverageGrade !== null ? `${globalAverageGrade}%` : '—' }}
            </div>
            <div class="text-xs text-slate-500">Moyenne générale</div>
          </div>
        </div>
      </div>

      <!-- Progression Gamification : Niveau XP, Série active & Prochain Badge -->
      <div v-if="auth.user?.level" class="grid md:grid-cols-2 gap-4 mb-8">
        <div class="card border border-primary-100 bg-gradient-to-br from-white to-primary-50/40">
          <div class="flex items-center justify-between gap-2 mb-3">
            <div class="flex items-center gap-2.5">
              <span class="text-2xl bg-primary-100/70 p-2 rounded-xl">{{ auth.user.level.icon }}</span>
              <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Niveau actuel</p>
                <p class="text-lg font-display font-bold text-primary-900">{{ auth.user.level.name }}</p>
              </div>
            </div>
            <span class="text-xs font-bold px-2.5 py-1 rounded-full bg-amber-100 text-amber-800">
              🔥 {{ auth.user?.streak_days || 0 }} jour{{ (auth.user?.streak_days || 0) > 1 ? 's' : '' }} d'affilée
            </span>
          </div>

          <ProgressBar :percent="auth.user.level.progress_percent" class="my-2" />

          <div class="flex items-center justify-between text-xs mt-2">
            <span v-if="!auth.user.level.is_max" class="font-semibold text-primary-800">
              Encore {{ auth.user.level.xp_remaining }} XP pour atteindre <strong>{{ auth.user.level.next_level_name }}</strong>
            </span>
            <span v-else class="font-semibold text-emerald-700">Niveau maximum atteint ! 🏆</span>
            <span class="text-slate-400 font-medium">{{ auth.user.level.progress_percent }}%</span>
          </div>
        </div>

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
              <div class="bg-accent-500 h-2.5 rounded-full transition-all duration-500" :style="{ width: `${auth.user.next_badge.progress_percent}%` }"></div>
            </div>
            <div class="flex items-center justify-between text-xs mt-2">
              <span class="text-slate-600">{{ auth.user.next_badge.description }}</span>
              <RouterLink to="/badges" class="text-primary-700 font-semibold hover:underline">Voir tout →</RouterLink>
            </div>
          </div>
          <div v-else class="flex items-center justify-between gap-3 py-2">
            <div class="flex items-center gap-3">
              <span class="text-3xl">🏅</span>
              <div>
                <p class="font-bold text-primary-900">Tous les badges sont débloqués !</p>
                <p class="text-xs text-slate-500">Félicitations pour votre régularité.</p>
              </div>
            </div>
            <RouterLink to="/badges" class="text-xs text-primary-700 font-semibold hover:underline shrink-0">Voir →</RouterLink>
          </div>
        </div>
      </div>

      <!-- Alerte de soutien si moyenne < 50% sur au moins un cours -->
      <div v-if="enrollments.some(e => e.course_average_score !== null && e.course_average_score < 50)" class="bg-red-50 border border-red-200 text-red-800 p-5 rounded-2xl mb-8 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 shadow-sm">
        <div>
          <p class="font-bold text-base flex items-center gap-1.5">
            <span>⚠️</span> Alerte de Progression (par cours)
          </p>
          <p class="text-xs text-red-700 mt-1">
            Votre moyenne est inférieure à 50% dans le(s) cours suivant(s) :
            <strong>{{ enrollments.filter(e => e.course_average_score !== null && e.course_average_score < 50).map(e => `${e.course?.title} (${e.course_average_score}%)`).join(', ') }}</strong>.
            Seul l'enseignant concerné reçoit cette alerte.
          </p>
        </div>
        <a href="#remediation-section" class="btn bg-red-600 hover:bg-red-700 text-white border-0 text-xs py-2 px-4 shadow shrink-0 rounded-xl transition">
          Ressources de soutien ↓
        </a>
      </div>

      <!-- Section "Continuer" : les 3 cours non terminés les plus récents -->
      <section v-if="continueCourses.length > 0" class="mb-8">
        <h2 class="font-display font-bold text-xl text-primary-900 mb-4 flex items-center gap-2">
          <span>▶️</span> Continuer
        </h2>
        <div class="grid md:grid-cols-3 gap-4">
          <div v-for="e in continueCourses" :key="'cont-'+e.id" class="card border border-primary-100 hover:shadow-md transition flex flex-col justify-between">
            <div>
              <div class="flex items-start justify-between gap-2 mb-2">
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold border" :class="riskBadge(e.risk_level).cls">
                  {{ riskBadge(e.risk_level).label }}
                </span>
                <span v-if="e.course_average_score !== null" class="text-[11px] font-bold text-slate-600">
                  Note : {{ e.course_average_score }}%
                </span>
              </div>
              <h3 class="font-bold text-primary-900 text-sm line-clamp-2">{{ e.course?.title }}</h3>
              <p class="text-[11px] text-slate-500 mt-1">👨‍🏫 {{ e.course?.formateur?.name }}</p>
              <ProgressBar :percent="e.progress_percent" class="my-3" />
            </div>
            <div class="flex items-center justify-between text-xs pt-1">
              <span class="text-slate-500">{{ e.progress_percent }}%</span>
              <RouterLink :to="{ name: 'course-detail', params: { id: e.course?.id } }" class="btn btn-primary text-xs !py-1 !px-3">
                Reprendre →
              </RouterLink>
            </div>
          </div>
        </div>
      </section>

      <!-- Grid principale -->
      <div class="grid lg:grid-cols-3 gap-8">
        <!-- Colonne gauche : Graphique adaptatif + Tous mes cours -->
        <div class="lg:col-span-2 space-y-8">
          <!-- Visualisation de progression : graphique si <= 6 cours, liste avec barres si > 6 cours -->
          <div v-if="enrollments.length > 0" class="card">
            <div class="flex items-center justify-between mb-4">
              <h2 class="font-semibold text-primary-900">
                {{ enrollments.length > 6 ? 'Progression par cours (vue liste)' : 'Graphique de progression par cours' }}
              </h2>
              <span class="text-[11px] text-slate-400">{{ enrollments.length }} cours</span>
            </div>

            <div v-if="enrollments.length <= 6" style="height: 250px">
              <Bar :data="progressChartData" :options="chartOptions" />
            </div>

            <div v-else class="space-y-3 max-h-96 overflow-y-auto pr-1">
              <div v-for="e in enrollments" :key="'bar-'+e.id" class="space-y-1">
                <div class="flex items-center justify-between text-xs">
                  <span class="font-medium text-slate-800 truncate pr-2">{{ e.course?.title }}</span>
                  <span class="font-bold text-primary-800 shrink-0">{{ e.progress_percent }}%</span>
                </div>
                <ProgressBar :percent="e.progress_percent" />
              </div>
            </div>
          </div>

          <!-- Tous mes cours avec filtres enseignant & état -->
          <div>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
              <h2 class="font-display font-bold text-xl text-primary-900">Tous mes cours ({{ filteredEnrollments.length }})</h2>

              <div v-if="enrollments.length > 0" class="flex flex-wrap gap-2">
                <select v-model="filterTeacher" class="input text-xs py-1.5 w-auto">
                  <option value="all">Tous les enseignants</option>
                  <option v-for="t in availableTeachers" :key="t.id" :value="t.id">{{ t.name }}</option>
                </select>
                <select v-model="filterStatus" class="input text-xs py-1.5 w-auto">
                  <option value="all">Tous les états</option>
                  <option value="in_progress">En cours</option>
                  <option value="completed">Terminé</option>
                </select>
              </div>
            </div>

            <div v-if="enrollments.length === 0" class="card text-center py-12">
              <p class="text-slate-500 mb-4">Vous n'êtes inscrit à aucun cours pour l'instant.</p>
              <RouterLink to="/catalogue" class="btn btn-primary">Découvrir le catalogue</RouterLink>
            </div>

            <div v-else-if="filteredEnrollments.length === 0" class="card text-center py-8 text-slate-400 text-sm">
              Aucun cours ne correspond aux filtres sélectionnés.
            </div>

            <div v-else class="grid sm:grid-cols-2 gap-4">
              <div v-for="e in filteredEnrollments" :key="e.id" class="card hover:shadow-md transition flex flex-col justify-between">
                <div>
                  <div class="flex items-start justify-between gap-2 mb-2">
                    <h3 class="font-semibold text-primary-900 text-sm leading-snug line-clamp-2">{{ e.course?.title }}</h3>
                    <span
                      class="text-[10px] px-2 py-0.5 rounded-full font-bold shrink-0"
                      :class="e.completed_at ? 'bg-green-50 text-green-700 border border-green-100' : 'bg-blue-50 text-blue-700 border border-blue-100'"
                    >
                      {{ e.completed_at ? '✅ Terminé' : 'En cours' }}
                    </span>
                  </div>

                  <!-- Photo + nom de l'enseignant + rang dans la matière -->
                  <div class="flex items-center justify-between gap-2 mb-2">
                    <div class="flex items-center gap-2 min-w-0">
                      <img
                        v-if="e.course?.formateur?.avatar"
                        :src="e.course.formateur.avatar"
                        :alt="e.course.formateur.name"
                        class="w-6 h-6 rounded-full object-cover border border-slate-200 shrink-0"
                      />
                      <div v-else class="w-6 h-6 rounded-full bg-primary-100 text-primary-800 flex items-center justify-center font-bold text-[10px] shrink-0">
                        {{ e.course?.formateur?.name?.charAt(0) || 'E' }}
                      </div>
                      <span class="text-xs text-slate-600 truncate">{{ e.course?.formateur?.name || 'Enseignant' }}</span>
                    </div>
                    <span v-if="e.course_rank" class="px-2 py-0.5 rounded-full bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-bold shrink-0">
                      Rang #{{ e.course_rank }}/{{ e.course_rank_total }}
                    </span>
                  </div>

                  <ProgressBar :percent="e.progress_percent" class="my-2" />

                  <div class="flex flex-wrap items-center gap-2 mt-2 text-[11px]">
                    <span class="px-2 py-0.5 rounded bg-primary-50 text-primary-700 font-semibold border border-primary-100">
                      {{ e.course_points || 0 }} XP matière
                    </span>
                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-semibold">
                      Note : {{ e.course_average_score !== null ? `${e.course_average_score}%` : '—' }}
                    </span>
                    <span class="px-2 py-0.5 rounded border font-semibold" :class="riskBadge(e.risk_level).cls">
                      {{ riskBadge(e.risk_level).label }}
                    </span>
                    <span v-if="e.all_modules === false" class="px-2 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 font-semibold">
                      {{ e.selected_modules_count }}/{{ e.total_modules_count }} chap.
                    </span>
                  </div>
                </div>

                <div class="flex items-center justify-between mt-4 pt-3 border-t border-slate-50 text-xs">
                  <span class="text-slate-400 font-medium">{{ e.progress_percent }}% complété</span>
                  <RouterLink :to="{ name: 'course-detail', params: { id: e.course?.id } }" class="text-primary-700 font-semibold hover:underline">
                    Entrer dans la matière →
                  </RouterLink>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Colonne droite : Messages, Badges, Classement -->
        <div class="space-y-6">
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
                <p v-if="int.course?.title" class="text-[10px] font-semibold text-primary-700 mb-1">
                  📘 {{ int.course.title }}
                </p>
                <p v-if="int.title" class="text-xs font-bold text-slate-800 leading-tight mb-1">{{ int.title }}</p>
                <p class="text-[10px] text-slate-600 leading-relaxed whitespace-pre-wrap">{{ int.content }}</p>
                <div v-if="int.date" class="mt-2 text-[9px] font-bold text-purple-700 bg-purple-50/50 p-1.5 rounded border border-purple-100 flex items-center gap-1">
                  <span>📅</span> Date : {{ new Date(int.date).toLocaleDateString() }}
                </div>
                <p class="text-[8px] text-slate-400 text-right mt-1.5 italic font-medium">Par {{ int.teacher?.name }}</p>

                <div v-if="int.student_reply" class="mt-2.5 p-2 bg-slate-50 border border-slate-100 rounded-lg shadow-inner">
                  <p class="text-[9px] font-bold text-slate-500">Votre réponse :</p>
                  <p class="text-[10px] text-slate-700 mt-0.5 leading-relaxed">{{ int.student_reply }}</p>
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

          <div class="card bg-white border border-slate-100 shadow-sm">
            <h2 class="font-bold text-primary-900 text-sm uppercase tracking-wider mb-4 flex items-center gap-2">
              <span>🎖️</span> Mes Badges Débloqués
            </h2>
            <div v-if="!auth.user?.badges || auth.user?.badges.length === 0" class="text-slate-400 text-xs py-6 text-center border border-dashed border-slate-100 rounded-xl bg-slate-50/50">
              <p class="text-2xl mb-1.5">🌱</p>
              <p class="px-4">Aucun badge débloqué pour le moment.</p>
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

          <!-- Classement de ma classe (uniquement camarades de la même filière et du même niveau) -->
          <div class="card bg-white border border-slate-100 shadow-sm">
            <h2 class="font-bold text-primary-900 text-sm uppercase tracking-wider mb-1 flex items-center gap-2">
              <span>🏆</span> Classement de ma classe
            </h2>
            <p v-if="classLeaderboard.class_label" class="text-[11px] text-slate-400 mb-4">
              {{ classLeaderboard.class_label }} · {{ classLeaderboard.class_size }} élève{{ classLeaderboard.class_size > 1 ? 's' : '' }}
            </p>

            <div v-if="classLeaderboard.missing_class" class="text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-xl p-3">
              Votre classe n'est pas encore définie, contactez l'administration.
            </div>

            <div v-else-if="classLeaderboard.top.length === 0" class="text-xs text-slate-400 py-4 text-center">
              Aucun camarade actif dans votre classe pour le moment.
            </div>

            <div v-else class="space-y-2.5">
              <div
                v-for="student in classLeaderboard.top"
                :key="student.id"
                class="flex items-center justify-between gap-2 p-2.5 rounded-xl border transition"
                :class="student.id === auth.user?.id ? 'bg-accent-50/40 border-accent-300 text-slate-900 font-semibold shadow-sm' : 'bg-white border-slate-100 text-slate-700'"
              >
                <div class="flex items-center gap-2 min-w-0">
                  <span class="text-xs font-bold w-5 text-center shrink-0">
                    <span v-if="student.rank === 1">🥇</span>
                    <span v-else-if="student.rank === 2">🥈</span>
                    <span v-else-if="student.rank === 3">🥉</span>
                    <span v-else class="text-slate-400">{{ student.rank }}</span>
                  </span>
                  <img v-if="student.avatar" :src="student.avatar" :alt="student.name" class="w-7 h-7 rounded-full object-cover shrink-0" />
                  <div v-else class="w-7 h-7 rounded-full bg-primary-100 text-primary-800 flex items-center justify-center font-bold text-[10px] shrink-0">
                    {{ student.name?.charAt(0) }}
                  </div>
                  <div class="min-w-0">
                    <p class="text-xs truncate" :class="student.id === auth.user?.id ? 'text-slate-950 font-bold' : ''">
                      {{ student.name }}
                    </p>
                    <p class="text-[10px] text-slate-400">
                      {{ student.level_icon }} {{ student.level }}
                      <span v-if="student.badges?.length" class="ml-1">
                        <span v-for="b in student.badges.slice(0, 3)" :key="b.id" :title="b.name">{{ b.icon }}</span>
                      </span>
                    </p>
                  </div>
                </div>
                <span class="text-[10px] font-bold text-primary-700 bg-primary-50 px-2 py-0.5 rounded border border-primary-100 shrink-0">
                  {{ student.points }} XP
                </span>
              </div>

              <!-- Position de l'apprenant s'il n'est pas dans le top 5 -->
              <template v-if="classLeaderboard.my_entry">
                <div class="text-center text-slate-300 text-xs py-0.5">•••</div>
                <div class="flex items-center justify-between gap-2 p-2.5 rounded-xl border bg-accent-50/40 border-accent-300 text-slate-900 font-semibold shadow-sm">
                  <div class="flex items-center gap-2 min-w-0">
                    <span class="text-xs font-bold w-5 text-center text-primary-800 shrink-0">#{{ classLeaderboard.my_entry.rank }}</span>
                    <div class="min-w-0">
                      <p class="text-xs truncate font-bold">{{ classLeaderboard.my_entry.name }} (Vous)</p>
                      <p class="text-[10px] text-slate-500">{{ classLeaderboard.my_entry.level_icon }} {{ classLeaderboard.my_entry.level }}</p>
                    </div>
                  </div>
                  <span class="text-[10px] font-bold text-primary-700 bg-primary-50 px-2 py-0.5 rounded border border-primary-100 shrink-0">
                    {{ classLeaderboard.my_entry.points }} XP
                  </span>
                </div>
              </template>
            </div>
          </div>
        </div>
      </div>

      <!-- Section de Remédiation -->
      <div v-if="enrollments.some(e => e.course_average_score !== null && e.course_average_score < 50)" id="remediation-section" class="card mt-8 border-red-200 bg-red-50/5 shadow-inner">
        <div class="flex items-center gap-2 mb-4">
          <span class="text-2xl">⚡</span>
          <div>
            <h2 class="font-semibold text-primary-900">Ressources de Soutien & Remédiation Débloquées</h2>
            <p class="text-xs text-slate-500">Ressources débloquées suite à vos difficultés sur un ou plusieurs cours.</p>
          </div>
        </div>
        <div class="grid md:grid-cols-3 gap-6">
          <div class="card bg-white border border-slate-100 flex flex-col justify-between p-4 rounded-2xl shadow-sm">
            <div>
              <span class="text-xl">📺</span>
              <h3 class="font-bold text-xs text-slate-800 mt-2">Vidéo complémentaire</h3>
              <p class="text-[11px] text-slate-400 mt-1">Reprenez pas à pas les bases de l'architecture API REST avec Laravel.</p>
            </div>
            <a href="https://www.youtube.com/watch?v=PSG35V0tVnU" target="_blank" class="btn btn-outline text-[10px] w-full text-center py-2 bg-slate-50 hover:bg-slate-100 rounded-xl mt-4">
              🎥 Regarder la vidéo (12 min)
            </a>
          </div>
          <div class="card bg-white border border-slate-100 flex flex-col justify-between p-4 rounded-2xl shadow-sm">
            <div>
              <span class="text-xl">📝</span>
              <h3 class="font-bold text-xs text-slate-800 mt-2">Exercices corrigés</h3>
              <p class="text-[11px] text-slate-400 mt-1">Exercice de modélisation de base de données avec sa correction.</p>
            </div>
            <a href="/logo-isi.png" download target="_blank" class="btn btn-outline text-[10px] w-full text-center py-2 bg-slate-50 hover:bg-slate-100 rounded-xl mt-4">
              📥 Exercice corrigé (PDF)
            </a>
          </div>
          <div class="card bg-white border border-slate-100 flex flex-col justify-between p-4 rounded-2xl shadow-sm">
            <div>
              <span class="text-xl">🎯</span>
              <h3 class="font-bold text-xs text-slate-800 mt-2">Quiz d'entraînement</h3>
              <p class="text-[11px] text-slate-400 mt-1">Testez vos connaissances avec notre mini-quiz interactif.</p>
            </div>
            <button @click="showMiniQuiz = !showMiniQuiz" class="btn btn-primary text-[10px] w-full text-center py-2 rounded-xl mt-4">
              {{ showMiniQuiz ? 'Fermer le mini-quiz' : '👉 Lancer le mini-quiz' }}
            </button>
          </div>
        </div>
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
