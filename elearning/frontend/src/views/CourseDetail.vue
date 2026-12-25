<script setup>
import { ref, onMounted, computed } from 'vue'
import { useRoute } from 'vue-router'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'
import { useToastStore } from '../stores/toast'
import ProgressBar from '../components/ProgressBar.vue'

const props = defineProps({ id: { type: [String, Number], required: true } })
const route = useRoute()
const auth = useAuthStore()
const toast = useToastStore()

const course = ref(null)
const enrollment = ref(null)
const space = ref(null)
const accessDeniedMessage = ref('')
const enrolling = ref(false)
const loading = ref(true)

// Choix des chapitres à l'inscription ou à la modification
const enrollMode = ref('all') // 'all' | 'selected'
const selectedModuleIds = ref([])
const editingModules = ref(false)
const savingModules = ref(false)

const totalLessons = computed(() => {
  if (!course.value) return 0
  return course.value.modules.reduce((sum, m) => sum + m.lessons.length, 0)
})

const isModuleIncluded = (moduleId) => {
  if (!enrollment.value) return false
  if (enrollment.value.all_modules !== false) return true
  const ids = enrollment.value.selected_module_ids || []
  return ids.length === 0 || ids.includes(moduleId)
}

async function load() {
  loading.value = true
  accessDeniedMessage.value = ''
  try {
    const { data } = await api.get(`/courses/${route.params.id || props.id}`)
    course.value = data
  } catch (e) {
    if (e.response?.status === 403) {
      accessDeniedMessage.value = e.response?.data?.message || 'Accès refusé : cette matière appartient à une autre classe.'
    } else {
      accessDeniedMessage.value = 'Impossible de charger cette matière.'
    }
    loading.value = false
    return
  }

  if (auth.isAuthenticated) {
    const [progressRes, spaceRes] = await Promise.allSettled([
      api.get(`/courses/${course.value.id}/progress`),
      api.get(`/courses/${course.value.id}/space`),
    ])

    if (progressRes.status === 'fulfilled') {
      enrollment.value = progressRes.value.data
      enrollMode.value = enrollment.value.all_modules === false ? 'selected' : 'all'
      selectedModuleIds.value = enrollment.value.selected_module_ids?.length
        ? [...enrollment.value.selected_module_ids]
        : course.value.modules.map((m) => m.id)
    } else {
      enrollment.value = null
      enrollMode.value = 'all'
      selectedModuleIds.value = course.value.modules.map((m) => m.id)
    }

    if (spaceRes.status === 'fulfilled') {
      space.value = spaceRes.value.data
    }
  } else {
    selectedModuleIds.value = course.value.modules.map((m) => m.id)
  }
  loading.value = false
}

async function enroll() {
  if (enrollMode.value === 'selected' && selectedModuleIds.value.length === 0) {
    toast.error('Veuillez sélectionner au moins un chapitre ou choisir « Tout le cours ».')
    return
  }

  enrolling.value = true
  try {
    await api.post(`/courses/${course.value.id}/enroll`, {
      mode: enrollMode.value,
      module_ids: enrollMode.value === 'selected' ? selectedModuleIds.value : [],
    })
    toast.success(
      enrollMode.value === 'all'
        ? 'Inscription au cours complet confirmée !'
        : `Inscription confirmée (${selectedModuleIds.value.length} chapitre(s) choisi(s)).`
    )
    await load()
  } catch (e) {
    toast.error(e.response?.data?.message || "Erreur lors de l'inscription au cours.")
  } finally {
    enrolling.value = false
  }
}

async function saveModulesChoice() {
  if (enrollMode.value === 'selected' && selectedModuleIds.value.length === 0) {
    toast.error('Veuillez sélectionner au moins un chapitre.')
    return
  }

  savingModules.value = true
  try {
    await api.put(`/courses/${course.value.id}/enrollment-modules`, {
      mode: enrollMode.value,
      module_ids: enrollMode.value === 'selected' ? selectedModuleIds.value : [],
    })
    editingModules.value = false
    toast.success('Vos chapitres suivis ont été mis à jour !')
    await load()
  } catch (e) {
    toast.error(e.response?.data?.message || 'Erreur lors de la mise à jour des chapitres.')
  } finally {
    savingModules.value = false
  }
}

function openEditModules() {
  enrollMode.value = enrollment.value?.all_modules === false ? 'selected' : 'all'
  selectedModuleIds.value = enrollment.value?.selected_module_ids?.length
    ? [...enrollment.value.selected_module_ids]
    : course.value.modules.map((m) => m.id)
  editingModules.value = true
}

onMounted(load)
</script>

<template>
  <div v-if="loading" class="max-w-5xl mx-auto px-4 py-10 text-slate-400">Chargement...</div>

  <!-- Accès refusé (autre classe / autre enseignant) -->
  <div v-else-if="accessDeniedMessage" class="max-w-2xl mx-auto px-4 py-16 text-center">
    <div class="card border-2 border-rose-200 bg-rose-50/60 p-8">
      <div class="text-4xl mb-3">⛔</div>
      <h1 class="text-2xl font-display font-bold text-rose-900 mb-2">Accès non autorisé</h1>
      <p class="text-sm text-rose-700 mb-6">{{ accessDeniedMessage }}</p>
      <RouterLink to="/catalogue" class="btn btn-primary">← Retour à Mes matières</RouterLink>
    </div>
  </div>

  <div v-else-if="course" class="max-w-6xl mx-auto px-4 py-10">
    <!-- Bandeau Live Visioconférence -->
    <div v-if="course.is_live && enrollment" class="bg-gradient-to-r from-rose-600 via-red-600 to-rose-700 text-white p-5 rounded-2xl mb-8 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 shadow-lg border border-red-500/30">
      <div>
        <p class="font-extrabold text-base flex items-center gap-2">
          <span class="inline-block h-2.5 w-2.5 bg-white rounded-full animate-pulse"></span>
          🎥 Cours en direct visioconférence !
        </p>
        <p class="text-xs text-rose-100 mt-1">
          Votre enseignant a démarré une session interactive en temps réel.
        </p>
      </div>
      <RouterLink :to="{ name: 'live-classroom', params: { id: course.id } }" class="btn bg-white hover:bg-slate-100 text-red-600 font-bold border-0 text-xs py-2.5 px-4 shadow rounded-xl shrink-0">
        🚀 Rejoindre le direct
      </RouterLink>
    </div>

    <!-- En-tête de la matière (espace privé de cet enseignant) -->
    <div class="mb-8 flex flex-col md:flex-row md:items-start md:justify-between gap-4">
      <div>
        <div class="flex flex-wrap items-center gap-2 mb-3">
          <span class="badge-pill">{{ course.semestre || 'S1' }}</span>
          <span v-if="course.filiere && course.niveau" class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-primary-50 text-primary-700 border border-primary-100">
            {{ course.niveau }}, {{ course.filiere }}
          </span>
        </div>
        <h1 class="text-3xl font-display font-bold text-primary-900">{{ course.title }}</h1>
        <p class="text-slate-500 mt-2 max-w-2xl">{{ course.description }}</p>
        <p class="text-sm text-slate-400 mt-2">
          {{ course.modules.length }} chapitre{{ course.modules.length > 1 ? 's' : '' }} · {{ totalLessons }} leçon{{ totalLessons > 1 ? 's' : '' }}
        </p>
      </div>

      <!-- Carte enseignant de cette matière uniquement -->
      <div class="card border border-slate-200 flex items-center gap-3 shrink-0 py-3 px-4">
        <img
          v-if="course.formateur?.avatar"
          :src="course.formateur.avatar"
          :alt="course.formateur.name"
          class="w-12 h-12 rounded-full object-cover border border-slate-200"
        />
        <div v-else class="w-12 h-12 rounded-full bg-primary-100 text-primary-800 flex items-center justify-center font-bold text-lg">
          {{ course.formateur?.name?.charAt(0) || 'E' }}
        </div>
        <div>
          <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Enseignant</p>
          <p class="font-bold text-sm text-primary-900">{{ course.formateur?.name }}</p>
          <p v-if="space?.my_rank" class="text-[11px] font-semibold text-amber-700">
            Mon rang ici : #{{ space.my_rank.rank }} / {{ space.ranking.length }} ({{ space.my_rank.points }} XP)
          </p>
        </div>
      </div>
    </div>

    <div class="grid lg:grid-cols-3 gap-8">
      <!-- Colonne principale : inscription, chapitres, évaluations -->
      <div class="lg:col-span-2 space-y-6">
        <div v-if="!auth.isAuthenticated" class="card">
          <p class="mb-3">Connectez-vous pour accéder à cette matière et gagner des points.</p>
          <RouterLink :to="{ name: 'login', query: { redirect: route.fullPath } }" class="btn btn-primary">Se connecter</RouterLink>
        </div>

        <!-- Formulaire d'inscription : tout le cours ou chapitres précis -->
        <div v-else-if="!enrollment && auth.isApprenant" class="card border border-primary-100">
          <h2 class="font-bold text-primary-900 text-lg mb-1">Choisissez votre formule d'inscription</h2>
          <p class="text-xs text-slate-500 mb-4">
            Vous pouvez suivre tout le cours ou cocher uniquement certains chapitres.
          </p>

          <div class="grid sm:grid-cols-2 gap-3 mb-4">
            <label
              class="p-4 rounded-xl border-2 cursor-pointer transition flex items-start gap-3"
              :class="enrollMode === 'all' ? 'border-primary-600 bg-primary-50/40' : 'border-slate-200 hover:bg-slate-50'"
            >
              <input type="radio" value="all" v-model="enrollMode" class="mt-1" />
              <div>
                <p class="font-bold text-sm text-primary-900">🎓 Tout le cours <span class="text-[10px] font-semibold text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded-full ml-1">Recommandé</span></p>
                <p class="text-xs text-slate-500 mt-0.5">Accès aux {{ course.modules.length }} chapitres. Certificat officiel (RG6).</p>
              </div>
            </label>

            <label
              class="p-4 rounded-xl border-2 cursor-pointer transition flex items-start gap-3"
              :class="enrollMode === 'selected' ? 'border-primary-600 bg-primary-50/40' : 'border-slate-200 hover:bg-slate-50'"
            >
              <input type="radio" value="selected" v-model="enrollMode" class="mt-1" />
              <div>
                <p class="font-bold text-sm text-primary-900">📑 Choisir des chapitres</p>
                <p class="text-xs text-slate-500 mt-0.5">Progression sur votre sélection (modifiable plus tard).</p>
              </div>
            </label>
          </div>

          <div v-if="enrollMode === 'selected'" class="bg-slate-50 border border-slate-200 rounded-xl p-4 mb-4 space-y-2">
            <p class="text-xs font-semibold text-slate-600 uppercase tracking-wide mb-2">Cochez les chapitres :</p>
            <label
              v-for="mod in course.modules"
              :key="'pick-'+mod.id"
              class="flex items-center justify-between p-2.5 bg-white border border-slate-200 rounded-lg cursor-pointer hover:bg-primary-50/30 transition"
            >
              <span class="flex items-center gap-2.5 text-sm text-slate-800">
                <input type="checkbox" :value="mod.id" v-model="selectedModuleIds" />
                <span class="font-medium">{{ mod.title }}</span>
              </span>
              <span class="text-[11px] text-slate-400">{{ mod.lessons.length }} leçon{{ mod.lessons.length > 1 ? 's' : '' }}</span>
            </label>
            <p class="text-[11px] text-amber-700 bg-amber-50 border border-amber-200 rounded-lg p-2.5 mt-2">
              ℹ️ <strong>Règle RG6 :</strong> Le certificat officiel n'est délivré que lorsque <strong>100 % de tous les chapitres</strong> sont validés.
            </p>
          </div>

          <button @click="enroll" :disabled="enrolling" class="btn btn-primary">
            {{ enrolling ? 'Inscription...' : (enrollMode === 'all' ? "S'inscrire au cours complet" : `S'inscrire (${selectedModuleIds.length} chapitre${selectedModuleIds.length > 1 ? 's' : ''})`) }}
          </button>
        </div>

        <!-- Déjà inscrit : Progression -->
        <div v-else-if="enrollment" class="card border border-slate-100">
          <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <div class="flex items-center gap-2 flex-wrap">
              <span class="font-semibold text-primary-900">
                {{ enrollment.all_modules === false ? 'Progression sur vos chapitres choisis' : 'Progression du cours complet' }}
              </span>
              <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold" :class="enrollment.all_modules === false ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700'">
                {{ enrollment.all_modules === false ? `${enrollment.selected_modules_count} / ${enrollment.total_modules_count} chapitres` : 'Tout le cours' }}
              </span>
            </div>
            <div class="flex items-center gap-3">
              <span class="text-sm font-bold text-primary-800">{{ enrollment.progress_percent }}%</span>
              <button v-if="course.modules.length > 1" @click="openEditModules" class="text-xs text-primary-700 font-semibold underline">
                Modifier mes chapitres
              </button>
            </div>
          </div>

          <ProgressBar :percent="enrollment.progress_percent" />

          <div v-if="enrollment.all_modules === false" class="mt-3 p-3 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
            <span>
              🏅 <strong>Certificat (RG6) :</strong> {{ enrollment.full_course_progress_percent ?? 0 }}% du cours complet.
            </span>
            <button @click="enrollMode = 'all'; saveModulesChoice()" class="px-3 py-1 bg-amber-500 hover:bg-amber-600 text-white rounded-lg font-bold text-[11px] shrink-0">
              Passer au cours complet
            </button>
          </div>

          <p v-if="enrollment.completed_at" class="text-sm text-green-600 mt-3 font-medium">
            🎉 Matière terminée (100 % des chapitres) ! Certificat disponible dans « Certificats ».
          </p>

          <div v-if="editingModules" class="mt-4 pt-4 border-t border-slate-100 space-y-3">
            <div class="flex flex-wrap gap-4 text-sm">
              <label class="flex items-center gap-2 cursor-pointer font-medium">
                <input type="radio" value="all" v-model="enrollMode" /> Tout le cours
              </label>
              <label class="flex items-center gap-2 cursor-pointer font-medium">
                <input type="radio" value="selected" v-model="enrollMode" /> Chapitres sélectionnés
              </label>
            </div>
            <div v-if="enrollMode === 'selected'" class="grid sm:grid-cols-2 gap-2">
              <label v-for="mod in course.modules" :key="'edit-'+mod.id" class="flex items-center gap-2 p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs cursor-pointer">
                <input type="checkbox" :value="mod.id" v-model="selectedModuleIds" />
                <span>{{ mod.title }}</span>
              </label>
            </div>
            <div class="flex gap-2">
              <button @click="saveModulesChoice" :disabled="savingModules" class="btn btn-primary text-xs py-1.5 px-4">
                {{ savingModules ? 'Enregistrement...' : 'Enregistrer' }}
              </button>
              <button @click="editingModules = false" class="btn btn-outline text-xs py-1.5 px-4">Annuler</button>
            </div>
          </div>
        </div>

        <!-- Chapitres et évaluations -->
        <div
          v-for="module in course.modules"
          :key="module.id"
          class="card transition"
          :class="enrollment && !isModuleIncluded(module.id) ? 'opacity-60 border-dashed border-slate-300 bg-slate-50/70' : ''"
        >
          <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <h2 class="font-semibold text-primary-900">📑 {{ module.title }}</h2>
            <span v-if="enrollment && !isModuleIncluded(module.id)" class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-200 text-slate-600">
              🔒 Non inclus
            </span>
          </div>

          <ul class="divide-y divide-slate-100">
            <li v-for="lesson in module.lessons" :key="lesson.id" class="py-3 flex items-center justify-between gap-2">
              <span class="text-sm text-slate-800">
                📄 {{ lesson.title }}
                <span v-if="lesson.duration_minutes" class="text-xs text-slate-400 ml-1">({{ lesson.duration_minutes }} min)</span>
              </span>
              <RouterLink
                v-if="auth.isAuthenticated && (enrollment || !auth.isApprenant) && isModuleIncluded(module.id)"
                :to="{ name: 'lesson', params: { id: lesson.id } }"
                class="text-sm text-primary-700 font-medium shrink-0 hover:underline"
              >
                Ouvrir →
              </RouterLink>
            </li>

            <li
              v-for="quiz in module.quizzes"
              :key="'quiz-'+quiz.id"
              class="py-3 flex items-center justify-between gap-2 -mx-5 px-5"
              :class="quiz.is_exam ? 'bg-rose-50/70 border-t border-rose-100' : 'bg-accent-400/5'"
            >
              <div class="flex items-center gap-2 flex-wrap text-sm">
                <span>{{ quiz.is_exam ? '🛡️' : '📝' }} {{ quiz.title }}</span>
                <span v-if="quiz.is_exam" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-700 border border-rose-200">
                  Examen surveillé · {{ quiz.time_limit_minutes || 15 }} min
                </span>
                <span v-else class="text-xs text-slate-400">(quiz · {{ quiz.time_limit_minutes || 15 }} min)</span>
              </div>
              <RouterLink
                v-if="auth.isAuthenticated && (enrollment || !auth.isApprenant) && isModuleIncluded(module.id)"
                :to="{ name: 'quiz', params: { id: quiz.id } }"
                class="text-sm font-semibold shrink-0 hover:underline"
                :class="quiz.is_exam ? 'text-rose-700' : 'text-primary-700'"
              >
                {{ quiz.is_exam ? "Passer l'examen →" : 'Passer le quiz →' }}
              </RouterLink>
            </li>
          </ul>
        </div>
      </div>

      <!-- Colonne droite : Espace social strictement limité à CETTE matière -->
      <div v-if="space" class="space-y-6">
        <!-- Messages de CET enseignant pour CETTE matière uniquement -->
        <div v-if="space.messages?.length > 0" class="card border border-accent-200 bg-amber-50/30">
          <h3 class="font-bold text-xs uppercase tracking-wider text-accent-950 mb-3 flex items-center gap-1.5">
            <span>📩</span> Messages de cette matière
          </h3>
          <div class="space-y-2.5">
            <div v-for="msg in space.messages" :key="msg.id" class="bg-white border border-accent-100 rounded-xl p-3 text-xs">
              <p v-if="msg.title" class="font-bold text-slate-800">{{ msg.title }}</p>
              <p class="text-slate-600 mt-0.5 whitespace-pre-wrap">{{ msg.content }}</p>
              <p class="text-[10px] text-slate-400 mt-1 text-right italic">{{ msg.teacher?.name }}</p>
            </div>
          </div>
        </div>

        <!-- Classement de la matière (uniquement points gagnés dans CE cours) -->
        <div class="card border border-slate-100">
          <h3 class="font-bold text-sm text-primary-900 uppercase tracking-wider mb-1 flex items-center gap-2">
            <span>🏆</span> Classement de la matière
          </h3>
          <p class="text-[11px] text-slate-400 mb-4">Points gagnés uniquement dans ce cours.</p>

          <p v-if="space.ranking.length === 0" class="text-xs text-slate-400 py-4 text-center">
            Aucun camarade inscrit pour le moment.
          </p>

          <ul v-else class="space-y-2.5">
            <li
              v-for="student in space.ranking"
              :key="student.id"
              class="flex items-center justify-between gap-2 p-2.5 rounded-xl border text-xs"
              :class="student.id === auth.user?.id ? 'bg-accent-50/40 border-accent-300 font-semibold' : 'bg-white border-slate-100'"
            >
              <div class="flex items-center gap-2 min-w-0">
                <span class="font-bold w-5 text-center shrink-0">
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
                  <p class="truncate text-slate-800">{{ student.name }}</p>
                  <p class="text-[10px] text-slate-400">
                    {{ student.level_icon }} {{ student.level }}
                    <span v-if="student.badges?.length" class="ml-1">
                      <span v-for="b in student.badges.slice(0, 3)" :key="b.id" :title="b.name">{{ b.icon }}</span>
                    </span>
                  </p>
                </div>
              </div>
              <span class="px-2 py-0.5 rounded bg-primary-50 text-primary-700 font-bold text-[10px] shrink-0 border border-primary-100">
                {{ student.points }} XP
              </span>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </div>
</template>
