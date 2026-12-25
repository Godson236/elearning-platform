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
const examReviews = ref([])
const openGrades = ref({}) // { [attemptId]: { [answerId]: number } }
const reviewNotes = ref({}) // { [attemptId]: string }
const reviewingId = ref(null)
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
      course_id: selectedStudent.value.course_id || null,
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
  const [ov, stats, diff, inactive, reviews] = await Promise.all([
    api.get('/instructor/overview'),
    api.get('/instructor/course-stats'),
    api.get('/instructor/difficulties'),
    api.get('/instructor/inactive-students'),
    api.get('/instructor/exam-reviews').catch(() => ({ data: [] })),
  ])

  overview.value = ov.data
  courseStats.value = stats.data
  difficulties.value = diff.data
  inactiveStudents.value = inactive.data
  examReviews.value = reviews.data || []

  // Initialiser les notes de questions ouvertes
  for (const att of examReviews.value) {
    openGrades.value[att.id] = {}
    for (const ans of att.answers || []) {
      if (ans.question?.type === 'open') {
        openGrades.value[att.id][ans.id] = ans.points_awarded ?? Math.ceil((ans.question.points || 0) / 2)
      }
    }
    reviewNotes.value[att.id] = att.teacher_note || ''
  }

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

async function submitExamReview(attempt, decision) {
  if (decision === 'zero' && !confirm(`Confirmer la note de 0% pour ${attempt.user?.name} ?`)) {
    return
  }
  reviewingId.value = attempt.id
  try {
    const { data } = await api.post(`/instructor/exam-reviews/${attempt.id}`, {
      decision,
      open_grades: openGrades.value[attempt.id] || {},
      teacher_note: reviewNotes.value[attempt.id] || null,
    })
    examReviews.value = examReviews.value.filter((a) => a.id !== attempt.id)
    toast.success(data.message || 'Décision enregistrée.')
    // Rafraîchir les stats après validation
    const [ov, stats] = await Promise.all([
      api.get('/instructor/overview'),
      api.get('/instructor/course-stats'),
    ])
    overview.value = ov.data
    courseStats.value = stats.data
  } catch (e) {
    toast.error(e.response?.data?.message || 'Erreur lors de la validation de la copie.')
  } finally {
    reviewingId.value = null
  }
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

      <!-- Copies d'examen à vérifier / corriger -->
      <div v-if="examReviews.length > 0" class="card mb-8 border-2 border-rose-200 bg-rose-50/30">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
          <div>
            <h2 class="font-bold text-rose-900 text-lg flex items-center gap-2">
              <span>🛡️</span> Copies d'examen à vérifier / corriger ({{ examReviews.length }})
            </h2>
            <p class="text-xs text-rose-700">Copies envoyées automatiquement après 3 sorties ou contenant des questions ouvertes. Aucun 0 n'est appliqué sans votre décision.</p>
          </div>
        </div>

        <div class="space-y-4">
          <div v-for="att in examReviews" :key="att.id" class="bg-white rounded-2xl border border-rose-100 p-5 shadow-sm space-y-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
              <div>
                <p class="font-bold text-slate-900">{{ att.user?.name }} <span class="text-xs font-normal text-slate-400">({{ att.user?.email }})</span></p>
                <p class="text-xs text-slate-500 mt-0.5">{{ att.quiz?.module?.course?.title }} · <strong>{{ att.quiz?.title }}</strong></p>
              </div>
              <div class="flex flex-wrap gap-2 text-[10px] font-bold">
                <span class="px-2.5 py-1 rounded-full bg-slate-100 text-slate-700">
                  QCM auto : {{ att.score }} / {{ att.total_points }} pts
                </span>
                <span
                  class="px-2.5 py-1 rounded-full"
                  :class="att.tab_switch_count >= (att.quiz?.max_tab_switches || 3) ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-800'"
                >
                  Sorties : {{ att.tab_switch_count }} / {{ att.quiz?.max_tab_switches || 3 }}
                </span>
                <span v-if="att.auto_submitted" class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800">
                  Envoi automatique
                </span>
                <span v-if="att.camera_consented" class="px-2.5 py-1 rounded-full bg-emerald-100 text-emerald-700">
                  Caméra consentie (Loi 2008-12)
                </span>
              </div>
            </div>

            <!-- Questions ouvertes à noter -->
            <div v-for="ans in att.answers.filter(a => a.question?.type === 'open')" :key="ans.id" class="bg-purple-50/50 border border-purple-100 rounded-xl p-4 space-y-2">
              <p class="text-xs font-bold text-purple-900">✍️ {{ ans.question?.question_text }} ({{ ans.question?.points }} pts)</p>
              <p class="text-xs text-slate-700 bg-white border border-purple-100 rounded-lg p-3 whitespace-pre-wrap">
                {{ ans.open_answer || '(Aucune réponse saisie)' }}
              </p>
              <div class="flex items-center gap-2 text-xs">
                <label class="font-semibold text-purple-900">Note attribuée :</label>
                <input
                  v-model.number="openGrades[att.id][ans.id]"
                  type="number"
                  min="0"
                  :max="ans.question?.points"
                  class="input w-20 text-xs py-1"
                />
                <span class="text-slate-500">/ {{ ans.question?.points }} pts</span>
              </div>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center gap-3 pt-2 border-t border-slate-100">
              <input
                v-model="reviewNotes[att.id]"
                class="input text-xs flex-1"
                placeholder="Commentaire de l'enseignant (optionnel)..."
              />
              <div class="flex gap-2 shrink-0">
                <button
                  @click="submitExamReview(att, 'approve')"
                  :disabled="reviewingId === att.id"
                  class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-bold transition"
                >
                  ✅ Valider la note
                </button>
                <button
                  @click="submitExamReview(att, 'zero')"
                  :disabled="reviewingId === att.id"
                  class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold transition"
                >
                  ⛔ Mettre 0
                </button>
              </div>
            </div>
          </div>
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
            <li v-for="s in overview.difficult_students" :key="s.id + '-' + s.course_id" class="flex flex-col border-b border-slate-50 pb-3 last:border-0 last:pb-0">
              <div class="flex items-center justify-between gap-2">
                <div class="min-w-0">
                  <p class="text-xs font-bold text-slate-700">{{ s.name }}</p>
                  <p class="text-[10px] text-primary-700 font-semibold truncate">📘 {{ s.course_title }}</p>
                  <p class="text-[10px] text-slate-400">{{ s.email }}</p>
                </div>
                <span class="text-[10px] font-bold text-red-700 bg-red-50 px-2 py-0.5 rounded border border-red-100 shrink-0">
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
