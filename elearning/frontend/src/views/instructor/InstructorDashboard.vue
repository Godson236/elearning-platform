<script setup>
import { ref, onMounted } from 'vue'
import { Bar, Doughnut } from 'vue-chartjs'
import { Chart as ChartJS, Title, Tooltip, Legend, BarElement, CategoryScale, LinearScale, ArcElement } from 'chart.js'
import api from '../../services/api'

ChartJS.register(Title, Tooltip, Legend, BarElement, CategoryScale, LinearScale, ArcElement)

const overview = ref(null)
const courseStats = ref([])
const difficulties = ref([])
const inactiveStudents = ref([])
const loading = ref(true)

const scoreChartData = ref({ labels: [], datasets: [] })
const completionChartData = ref({ labels: [], datasets: [] })

async function load() {
  loading.value = true
  const [ov, stats, diff, inactive] = await Promise.all([
    api.get('/instructor/overview'),
    api.get('/instructor/course-stats'),
    api.get('/instructor/difficulties'),
    api.get('/instructor/inactive-students'),
  ])

  overview.value = ov.data
  courseStats.value = stats.data
  difficulties.value = diff.data
  inactiveStudents.value = inactive.data

  scoreChartData.value = {
    labels: courseStats.value.map((c) => c.title),
    datasets: [
      {
        label: 'Score moyen (%)',
        backgroundColor: '#264fea',
        data: courseStats.value.map((c) => c.average_score_percent),
      },
    ],
  }

  const totalCompleted = courseStats.value.reduce((s, c) => s + c.completed_count, 0)
  const totalEnrolled = courseStats.value.reduce((s, c) => s + c.enrollments_count, 0)

  completionChartData.value = {
    labels: ['Terminés', 'En cours'],
    datasets: [
      {
        backgroundColor: ['#22c55e', '#c9a227'],
        data: [totalCompleted, Math.max(0, totalEnrolled - totalCompleted)],
      },
    ],
  }

  loading.value = false
}

const chartOptions = { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
const doughnutOptions = { responsive: true, maintainAspectRatio: false }

onMounted(load)
</script>

<template>
  <div class="max-w-6xl mx-auto px-4 py-10">
    <div class="flex items-center justify-between mb-8">
      <div>
        <h1 class="text-3xl font-display font-bold text-primary-900">Tableau de bord formateur</h1>
        <p class="text-slate-500 mt-1">Suivez les performances et l'engagement de vos apprenants.</p>
      </div>
      <RouterLink to="/formateur/cours/nouveau" class="btn btn-primary">+ Nouveau cours</RouterLink>
    </div>

    <div v-if="loading" class="text-slate-400">Chargement des statistiques...</div>

    <template v-else>
      <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-8">
        <div class="card text-center">
          <div class="text-3xl font-bold text-primary-900">{{ overview.total_courses }}</div>
          <div class="text-xs text-slate-500 mt-1">Cours créés</div>
        </div>
        <div class="card text-center">
          <div class="text-3xl font-bold text-primary-900">{{ overview.total_students }}</div>
          <div class="text-xs text-slate-500 mt-1">Apprenants inscrits</div>
        </div>
        <div class="card text-center">
          <div class="text-3xl font-bold text-primary-900">{{ overview.average_score_percent }}%</div>
          <div class="text-xs text-slate-500 mt-1">Score moyen aux quiz</div>
        </div>
        <div class="card text-center" :class="overview.inactive_students > 0 ? 'border-red-200' : ''">
          <div class="text-3xl font-bold" :class="overview.inactive_students > 0 ? 'text-red-500' : 'text-primary-900'">
            {{ overview.inactive_students }}
          </div>
          <div class="text-xs text-slate-500 mt-1">Apprenants inactifs (+7j)</div>
        </div>
      </div>

      <div class="grid lg:grid-cols-3 gap-6 mb-8">
        <div class="card lg:col-span-2">
          <h2 class="font-semibold mb-4">Score moyen par cours</h2>
          <div style="height: 260px">
            <Bar v-if="scoreChartData.labels.length" :data="scoreChartData" :options="chartOptions" />
            <p v-else class="text-slate-400 text-sm">Pas encore de données de quiz.</p>
          </div>
        </div>
        <div class="card">
          <h2 class="font-semibold mb-4">Taux de complétion global</h2>
          <div style="height: 260px">
            <Doughnut :data="completionChartData" :options="doughnutOptions" />
          </div>
        </div>
      </div>

      <div class="grid lg:grid-cols-2 gap-6">
        <div class="card">
          <h2 class="font-semibold mb-4">🎯 Questions les plus difficiles</h2>
          <p v-if="difficulties.length === 0" class="text-slate-400 text-sm">Aucune tentative de quiz enregistrée.</p>
          <ul v-else class="space-y-3">
            <li v-for="d in difficulties" :key="d.question_id" class="border-b border-slate-100 pb-2 last:border-0">
              <p class="text-sm font-medium">{{ d.question_text }}</p>
              <div class="flex items-center justify-between text-xs text-slate-400 mt-1">
                <span>{{ d.quiz_title }}</span>
                <span class="text-red-500 font-semibold">{{ d.fail_rate_percent }}% d'échec ({{ d.attempts }} tentatives)</span>
              </div>
            </li>
          </ul>
        </div>

        <div class="card">
          <h2 class="font-semibold mb-4">😴 Apprenants inactifs</h2>
          <p v-if="inactiveStudents.length === 0" class="text-slate-400 text-sm">Tout le monde est actif, bravo !</p>
          <ul v-else class="space-y-3">
            <li v-for="s in inactiveStudents" :key="s.id" class="flex items-center justify-between border-b border-slate-100 pb-2 last:border-0">
              <div>
                <p class="text-sm font-medium">{{ s.name }}</p>
                <p class="text-xs text-slate-400">{{ s.email }}</p>
              </div>
              <span class="text-xs text-red-500 font-semibold">{{ s.days_inactive >= 999 ? 'Jamais actif' : `${s.days_inactive} j` }}</span>
            </li>
          </ul>
        </div>
      </div>

      <div class="card mt-8">
        <h2 class="font-semibold mb-4">Mes cours</h2>
        <table class="w-full text-sm">
          <thead>
            <tr class="text-left text-slate-400 border-b border-slate-100">
              <th class="py-2">Titre</th>
              <th class="py-2">Inscrits</th>
              <th class="py-2">Terminés</th>
              <th class="py-2">Score moyen</th>
              <th class="py-2"></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="c in courseStats" :key="c.id" class="border-b border-slate-50">
              <td class="py-2 font-medium">{{ c.title }}</td>
              <td class="py-2">{{ c.enrollments_count }}</td>
              <td class="py-2">{{ c.completed_count }}</td>
              <td class="py-2">{{ c.average_score_percent }}%</td>
              <td class="py-2 text-right">
                <RouterLink :to="{ name: 'course-manage', params: { id: c.id } }" class="text-primary-700 font-medium">
                  Gérer →
                </RouterLink>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>
  </div>
</template>
