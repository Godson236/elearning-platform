<script setup>
import { ref, onMounted } from 'vue'
import { Bar, Doughnut } from 'vue-chartjs'
import { Chart as ChartJS, Title, Tooltip, Legend, BarElement, CategoryScale, LinearScale, ArcElement } from 'chart.js'
import api from '../../services/api'
import { useToastStore } from '../../stores/toast'

ChartJS.register(Title, Tooltip, Legend, BarElement, CategoryScale, LinearScale, ArcElement)

const overview = ref(null)
const courseStats = ref([])
const difficulties = ref([])
const inactiveStudents = ref([])
const loading = ref(true)
const toast = useToastStore()

const selectedStudent = ref(null)
const actionType = ref(null) // 'message', 'rattrapage', 'td', 'exercice'
const actionForm = ref({ text: '', date: '', title: '' })

function openActionModal(student, type) {
  selectedStudent.value = student
  actionType.value = type
  actionForm.value = { text: '', date: '', title: '' }
  if (type === 'message') {
    actionForm.value.text = `Bonjour ${student.name.split(' ')[0]}, j'ai remarqué que vous aviez quelques difficultés aux derniers quiz. Restons en contact pour en discuter.`
  } else if (type === 'rattrapage') {
    actionForm.value.title = "Séance de rattrapage Génie Logiciel"
    actionForm.value.date = new Date().toISOString().substring(0, 10)
  } else if (type === 'td') {
    actionForm.value.title = "Travaux Dirigés supplémentaires"
  } else if (type === 'exercice') {
    actionForm.value.title = "Exercice d'entraînement : Algorithmique avancée"
  }
}

async function submitAction() {
  const studentName = selectedStudent.value.name
  try {
    await api.post('/instructor/interventions', {
      student_id: selectedStudent.value.id,
      type: actionType.value,
      title: actionForm.value.title || (actionType.value === 'message' ? 'Message de relance' : ''),
      content: actionForm.value.text || '',
      date: actionForm.value.date || null,
    })
    if (actionType.value === 'message') {
      toast.success(`Message envoyé avec succès à ${studentName} !`)
    } else if (actionType.value === 'rattrapage') {
      toast.success(`Séance de rattrapage planifiée le ${actionForm.value.date} pour ${studentName} !`)
    } else if (actionType.value === 'td') {
      toast.success(`Travail Dirigé "${actionForm.value.title}" partagé avec ${studentName} !`)
    } else if (actionType.value === 'exercice') {
      toast.success(`Nouvel exercice "${actionForm.value.title}" publié pour ${studentName} !`)
    }
  } catch (e) {
    toast.error("Erreur lors de l'enregistrement de l'action.")
  }
  closeActionModal()
}

function closeActionModal() {
  selectedStudent.value = null
  actionType.value = null
}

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
        <div class="card text-center" :class="overview.inactive_students_count > 0 ? 'border-red-200' : ''">
          <div class="text-3xl font-bold" :class="overview.inactive_students_count > 0 ? 'text-red-500' : 'text-primary-900'">
            {{ overview.inactive_students_count }}
          </div>
          <div class="text-xs text-slate-500 mt-1">Apprenants inactifs (+3j)</div>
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

      <!-- Suivi Académique (Gamification & Monitoring) -->
      <div class="grid lg:grid-cols-3 gap-6 mb-8">
        <!-- Meilleurs apprenants -->
        <div class="card bg-white border border-slate-100 shadow-sm">
          <h2 class="font-semibold mb-4 text-slate-800 flex items-center gap-2">
            <span>🏆</span> Top Apprenants (Quiz)
          </h2>
          <p v-if="!overview.best_students || overview.best_students.length === 0" class="text-slate-400 text-xs py-6 text-center">
            Aucun score de quiz enregistré.
          </p>
          <ul v-else class="space-y-3">
            <li v-for="(s, index) in overview.best_students" :key="s.id" class="flex items-center justify-between border-b border-slate-50 pb-2 last:border-0">
              <div class="flex items-center gap-2">
                <span class="text-xs font-bold text-slate-400 w-5">#{{ index + 1 }}</span>
                <div>
                  <p class="text-xs font-bold text-slate-700">{{ s.name }}</p>
                  <p class="text-[10px] text-slate-400">{{ s.email }}</p>
                </div>
              </div>
              <span class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded border border-emerald-100">
                {{ s.avg_score }}%
              </span>
            </li>
          </ul>
        </div>

        <!-- Apprenants en difficulté -->
        <div class="card bg-white border border-slate-100 shadow-sm">
          <h2 class="font-semibold mb-4 text-slate-800 flex items-center gap-2">
            <span>⚠️</span> Suivi des difficultés (< 50%)
          </h2>
          <p v-if="!overview.difficult_students || overview.difficult_students.length === 0" class="text-slate-400 text-xs py-6 text-center">
            Aucun apprenant en difficulté, excellent !
          </p>
          <ul v-else class="space-y-4">
            <li v-for="s in overview.difficult_students" :key="s.id" class="flex flex-col border-b border-slate-50 pb-3 last:border-0 last:pb-0">
              <div class="flex items-center justify-between">
                <div>
                  <p class="text-xs font-bold text-slate-700">{{ s.name }}</p>
                  <p class="text-[10px] text-slate-400">{{ s.email }}</p>
                </div>
                <span class="text-[10px] font-bold text-red-700 bg-red-50 px-2 py-0.5 rounded border border-red-100">
                  {{ s.avg_score }}% moy.
                </span>
              </div>
              <div class="flex flex-wrap gap-1 mt-2.5 bg-slate-50 p-1.5 rounded-xl border border-slate-100/50 justify-between items-center">
                <span class="text-[9px] font-semibold text-slate-400 pl-1">Actions :</span>
                <div class="flex gap-1">
                  <button @click="openActionModal(s, 'message')" class="px-2 py-0.5 bg-white hover:bg-slate-100 border border-slate-200 text-slate-700 rounded text-[9px] font-medium transition">💬 Msg</button>
                  <button @click="openActionModal(s, 'rattrapage')" class="px-2 py-0.5 bg-white hover:bg-slate-100 border border-slate-200 text-slate-700 rounded text-[9px] font-medium transition">📅 Rattrapage</button>
                  <button @click="openActionModal(s, 'td')" class="px-2 py-0.5 bg-white hover:bg-slate-100 border border-slate-200 text-slate-700 rounded text-[9px] font-medium transition">👥 TD</button>
                  <button @click="openActionModal(s, 'exercice')" class="px-2 py-0.5 bg-white hover:bg-slate-100 border border-slate-200 text-slate-700 rounded text-[9px] font-medium transition">📄 Exo</button>
                </div>
              </div>
            </li>
          </ul>
        </div>

        <!-- Apprenants inactifs -->
        <div class="card bg-white border border-slate-100 shadow-sm">
          <h2 class="font-semibold mb-4 text-slate-800 flex items-center gap-2">
            <span>😴</span> Apprenants inactifs (+3j)
          </h2>
          <p v-if="inactiveStudents.length === 0" class="text-slate-400 text-xs py-6 text-center">
            Tout le monde est actif !
          </p>
          <ul v-else class="space-y-4">
            <li v-for="s in inactiveStudents" :key="s.id" class="flex flex-col border-b border-slate-50 pb-3 last:border-0 last:pb-0">
              <div class="flex items-center justify-between">
                <div>
                  <p class="text-xs font-bold text-slate-700">{{ s.name }}</p>
                  <p class="text-[10px] text-slate-400">{{ s.email }}</p>
                </div>
                <span class="text-[10px] text-red-500 font-semibold bg-red-50/50 px-2 py-0.5 rounded border border-red-100/50">
                  {{ s.days_inactive >= 999 ? 'Jamais actif' : `${s.days_inactive} jours` }}
                </span>
              </div>
              <div class="flex flex-wrap gap-1 mt-2.5 bg-slate-50 p-1.5 rounded-xl border border-slate-100/50 justify-between items-center">
                <span class="text-[9px] font-semibold text-slate-400 pl-1">Actions :</span>
                <div class="flex gap-1">
                  <button @click="openActionModal(s, 'message')" class="px-2 py-0.5 bg-white hover:bg-slate-100 border border-slate-200 text-slate-700 rounded text-[9px] font-medium transition">💬 Msg</button>
                  <button @click="openActionModal(s, 'rattrapage')" class="px-2 py-0.5 bg-white hover:bg-slate-100 border border-slate-200 text-slate-700 rounded text-[9px] font-medium transition">📅 Rattrapage</button>
                  <button @click="openActionModal(s, 'exercice')" class="px-2 py-0.5 bg-white hover:bg-slate-100 border border-slate-200 text-slate-700 rounded text-[9px] font-medium transition">📄 Exo</button>
                </div>
              </div>
            </li>
          </ul>
        </div>
      </div>

      <div class="grid lg:grid-cols-3 gap-6">
        <!-- Questions difficiles -->
        <div class="card lg:col-span-2">
          <h2 class="font-semibold mb-4">🎯 Questions les plus difficiles</h2>
          <p v-if="difficulties.length === 0" class="text-slate-400 text-sm">Aucune tentative de quiz enregistrée.</p>
          <ul v-else class="grid md:grid-cols-2 gap-4">
            <li v-for="d in difficulties" :key="d.question_id" class="p-3 bg-slate-50 rounded-xl border border-slate-100 flex flex-col justify-between">
              <p class="text-xs font-medium text-slate-800 leading-relaxed">{{ d.question_text }}</p>
              <div class="flex items-center justify-between text-[10px] text-slate-400 mt-2 border-t border-slate-100 pt-1.5">
                <span>{{ d.quiz_title }}</span>
                <span class="text-red-500 font-semibold">{{ d.fail_rate_percent }}% d'échec</span>
              </div>
            </li>
          </ul>
        </div>

        <!-- Réponses reçues des étudiants -->
        <div class="card">
          <h2 class="font-semibold mb-4 text-slate-800 flex items-center gap-2">
            <span>💬</span> Réponses des Étudiants
          </h2>
          <p v-if="!overview.replies || overview.replies.length === 0" class="text-slate-400 text-xs py-6 text-center">
            Aucune réponse reçue pour le moment.
          </p>
          <ul v-else class="space-y-3">
            <li v-for="rep in overview.replies" :key="rep.id" class="border-b border-slate-100 pb-2.5 last:border-0 last:pb-0">
              <div class="flex items-center justify-between gap-2 mb-1">
                <span class="text-[10px] font-bold text-slate-700">{{ rep.student?.name }}</span>
                <span class="text-[8px] text-slate-400 font-medium">le {{ new Date(rep.replied_at).toLocaleDateString() }}</span>
              </div>
              <p class="text-[9px] text-slate-400 leading-tight italic bg-slate-50 p-1.5 rounded border border-slate-100/50 mb-1.5 line-clamp-2">
                "{{ rep.content }}"
              </p>
              <p class="text-[10px] text-primary-950 bg-primary-50/50 p-1.5 rounded border border-primary-100/50 font-semibold leading-normal">
                👉 {{ rep.student_reply }}
              </p>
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

      <!-- Modal d'Action Pédagogique Enseignant -->
      <div v-if="selectedStudent" class="fixed inset-0 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center z-50 p-4">
        <div class="bg-white rounded-3xl max-w-md w-full p-6 shadow-2xl border border-slate-100 animate-in fade-in zoom-in duration-200">
          <div class="flex items-center justify-between mb-4">
            <h3 class="font-bold text-slate-950 text-sm flex items-center gap-2">
              <span v-if="actionType === 'message'">💬 Envoyer un message</span>
              <span v-else-if="actionType === 'rattrapage'">📅 Planifier un Rattrapage</span>
              <span v-else-if="actionType === 'td'">👥 Organiser un Travail Dirigé (TD)</span>
              <span v-else-if="actionType === 'exercice'">📄 Publier un Exercice Supplémentaire</span>
            </h3>
            <button @click="closeActionModal" class="text-slate-400 hover:text-slate-600 font-bold text-sm">✕</button>
          </div>

          <p class="text-[11px] text-slate-500 mb-4 bg-slate-50 p-2 rounded-lg border border-slate-100">
            Action destinée à : <strong>{{ selectedStudent.name }}</strong> ({{ selectedStudent.email }})
          </p>

          <div class="space-y-4">
            <div v-if="actionType === 'message'">
              <label class="text-[11px] font-semibold text-slate-600 block mb-1">Contenu du message de relance</label>
              <textarea v-model="actionForm.text" rows="4" class="input text-xs"></textarea>
            </div>

            <div v-else-if="actionType === 'rattrapage'" class="space-y-3">
              <div>
                <label class="text-[11px] font-semibold text-slate-600 block mb-1">Sujet de la séance de rattrapage</label>
                <input v-model="actionForm.title" class="input text-xs" />
              </div>
              <div>
                <label class="text-[11px] font-semibold text-slate-600 block mb-1">Date proposée</label>
                <input v-model="actionForm.date" type="date" class="input text-xs" />
              </div>
            </div>

            <div v-else-if="actionType === 'td'" class="space-y-3">
              <div>
                <label class="text-[11px] font-semibold text-slate-600 block mb-1">Titre du TD à partager</label>
                <input v-model="actionForm.title" class="input text-xs" />
              </div>
              <div>
                <label class="text-[11px] font-semibold text-slate-600 block mb-1">Consignes et notes complémentaires</label>
                <textarea v-model="actionForm.text" placeholder="Ajoutez les consignes..." rows="3" class="input text-xs"></textarea>
              </div>
            </div>

            <div v-else-if="actionType === 'exercice'" class="space-y-3">
              <div>
                <label class="text-[11px] font-semibold text-slate-600 block mb-1">Titre de l'exercice supplémentaire</label>
                <input v-model="actionForm.title" class="input text-xs" />
              </div>
              <div>
                <label class="text-[11px] font-semibold text-slate-600 block mb-1">Énoncé de l'exercice</label>
                <textarea v-model="actionForm.text" placeholder="Saisissez l'énoncé de l'exercice..." rows="3" class="input text-xs"></textarea>
              </div>
            </div>
          </div>

          <div class="flex gap-2 justify-end mt-6">
            <button @click="closeActionModal" class="btn btn-outline text-[11px] py-1.5 px-4 rounded-xl">Annuler</button>
            <button @click="submitAction" class="btn btn-primary text-[11px] py-1.5 px-4 rounded-xl">Confirmer l'action</button>
          </div>
        </div>
      </div>
    </template>
  </div>
</template>
