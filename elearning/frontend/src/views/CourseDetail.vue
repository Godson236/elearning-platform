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
  const { data } = await api.get(`/courses/${route.params.id || props.id}`)
  course.value = data

  if (auth.isAuthenticated) {
    try {
      const res = await api.get(`/courses/${course.value.id}/progress`)
      enrollment.value = res.data
      enrollMode.value = res.data.all_modules === false ? 'selected' : 'all'
      selectedModuleIds.value = res.data.selected_module_ids?.length
        ? [...res.data.selected_module_ids]
        : course.value.modules.map((m) => m.id)
    } catch (e) {
      enrollment.value = null
      enrollMode.value = 'all'
      selectedModuleIds.value = course.value.modules.map((m) => m.id)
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
      <p class="text-sm text-slate-400 mt-2">
        👤 Formateur : {{ course.formateur?.name }} · {{ course.modules.length }} chapitre{{ course.modules.length > 1 ? 's' : '' }} · {{ totalLessons }} leçon{{ totalLessons > 1 ? 's' : '' }}
      </p>
    </div>

    <!-- Non connecté -->
    <div v-if="!auth.isAuthenticated" class="card mb-8">
      <p class="mb-3">Connectez-vous pour suivre ce cours (en entier ou par chapitres) et gagner des points.</p>
      <RouterLink :to="{ name: 'login', query: { redirect: route.fullPath } }" class="btn btn-primary">Se connecter</RouterLink>
    </div>

    <!-- Inscription : Tout le cours ou chapitres précis -->
    <div v-else-if="!enrollment" class="card mb-8 border border-primary-100">
      <h2 class="font-bold text-primary-900 text-lg mb-1">Choisissez votre formule d'inscription</h2>
      <p class="text-xs text-slate-500 mb-4">
        Vous pouvez suivre l'intégralité du cours ou sélectionner uniquement certains chapitres.
      </p>

      <div class="grid sm:grid-cols-2 gap-3 mb-4">
        <label
          class="p-4 rounded-xl border-2 cursor-pointer transition flex items-start gap-3"
          :class="enrollMode === 'all' ? 'border-primary-600 bg-primary-50/40' : 'border-slate-200 hover:bg-slate-50'"
        >
          <input type="radio" value="all" v-model="enrollMode" class="mt-1" />
          <div>
            <p class="font-bold text-sm text-primary-900">🎓 Tout le cours <span class="text-[10px] font-semibold text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded-full ml-1">Recommandé</span></p>
            <p class="text-xs text-slate-500 mt-0.5">Accès aux {{ course.modules.length }} chapitres. Éligible au certificat PDF officiel (règle RG6).</p>
          </div>
        </label>

        <label
          class="p-4 rounded-xl border-2 cursor-pointer transition flex items-start gap-3"
          :class="enrollMode === 'selected' ? 'border-primary-600 bg-primary-50/40' : 'border-slate-200 hover:bg-slate-50'"
        >
          <input type="radio" value="selected" v-model="enrollMode" class="mt-1" />
          <div>
            <p class="font-bold text-sm text-primary-900">📑 Choisir des chapitres</p>
            <p class="text-xs text-slate-500 mt-0.5">Progression calculée sur votre sélection. Vous pourrez ajouter les autres chapitres plus tard.</p>
          </div>
        </label>
      </div>

      <!-- Cases à cocher par chapitre -->
      <div v-if="enrollMode === 'selected'" class="bg-slate-50 border border-slate-200 rounded-xl p-4 mb-4 space-y-2">
        <p class="text-xs font-semibold text-slate-600 uppercase tracking-wide mb-2">Cochez les chapitres à suivre :</p>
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
          ℹ️ <strong>Règle RG6 :</strong> Le certificat officiel n'est délivré que lorsque <strong>100 % de tous les chapitres</strong> du cours sont validés.
        </p>
      </div>

      <button @click="enroll" :disabled="enrolling" class="btn btn-primary">
        {{ enrolling ? 'Inscription...' : (enrollMode === 'all' ? "S'inscrire au cours complet" : `S'inscrire (${selectedModuleIds.length} chapitre${selectedModuleIds.length > 1 ? 's' : ''})`) }}
      </button>
    </div>

    <!-- Déjà inscrit : Progression + Choix de chapitres -->
    <div v-else class="card mb-8 border border-slate-100">
      <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
        <div class="flex items-center gap-2 flex-wrap">
          <span class="font-semibold text-primary-900">
            {{ enrollment.all_modules === false ? 'Progression sur vos chapitres choisis' : 'Progression du cours complet' }}
          </span>
          <span
            class="px-2.5 py-0.5 rounded-full text-[11px] font-bold"
            :class="enrollment.all_modules === false ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700'"
          >
            {{ enrollment.all_modules === false ? `${enrollment.selected_modules_count} / ${enrollment.total_modules_count} chapitres` : 'Tout le cours' }}
          </span>
        </div>
        <div class="flex items-center gap-3">
          <span class="text-sm font-bold text-primary-800">{{ enrollment.progress_percent }}%</span>
          <button
            v-if="course.modules.length > 1"
            @click="openEditModules"
            class="text-xs text-primary-700 font-semibold underline hover:text-primary-900"
          >
            Modifier mes chapitres
          </button>
        </div>
      </div>

      <ProgressBar :percent="enrollment.progress_percent" />

      <!-- Info RG6 si inscription partielle -->
      <div v-if="enrollment.all_modules === false" class="mt-3 p-3 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-800 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
        <span>
          🏅 <strong>Certificat (règle RG6) :</strong> progression sur l'ensemble du cours = <strong>{{ enrollment.full_course_progress_percent ?? 0 }}%</strong>. Terminez 100 % de tous les chapitres pour obtenir le certificat.
        </span>
        <button @click="enrollMode = 'all'; saveModulesChoice()" class="px-3 py-1 bg-amber-500 hover:bg-amber-600 text-white rounded-lg font-bold text-[11px] shrink-0 transition">
          Passer au cours complet
        </button>
      </div>

      <p v-if="enrollment.completed_at" class="text-sm text-green-600 mt-3 font-medium">
        🎉 Cours complet terminé (100 % des chapitres) ! Consultez votre certificat dans « Certificats ».
      </p>

      <!-- Édition rapide des chapitres choisis -->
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
          <label
            v-for="mod in course.modules"
            :key="'edit-'+mod.id"
            class="flex items-center gap-2 p-2 bg-slate-50 border border-slate-200 rounded-lg text-xs cursor-pointer"
          >
            <input type="checkbox" :value="mod.id" v-model="selectedModuleIds" />
            <span>{{ mod.title }}</span>
          </label>
        </div>

        <div class="flex gap-2">
          <button @click="saveModulesChoice" :disabled="savingModules" class="btn btn-primary text-xs py-1.5 px-4">
            {{ savingModules ? 'Enregistrement...' : 'Enregistrer mon choix' }}
          </button>
          <button @click="editingModules = false" class="btn btn-outline text-xs py-1.5 px-4">Annuler</button>
        </div>
      </div>
    </div>

    <!-- Liste des chapitres -->
    <div class="space-y-6">
      <div
        v-for="module in course.modules"
        :key="module.id"
        class="card transition"
        :class="enrollment && !isModuleIncluded(module.id) ? 'opacity-60 border-dashed border-slate-300 bg-slate-50/70' : ''"
      >
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
          <h2 class="font-semibold text-primary-900">{{ module.title }}</h2>
          <span
            v-if="enrollment && !isModuleIncluded(module.id)"
            class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-200 text-slate-600"
          >
            🔒 Non inclus dans votre sélection
          </span>
        </div>

        <ul class="divide-y divide-slate-100">
          <li v-for="lesson in module.lessons" :key="lesson.id" class="py-3 flex items-center justify-between gap-2">
            <span class="text-sm text-slate-800">
              📄 {{ lesson.title }}
              <span v-if="lesson.duration_minutes" class="text-xs text-slate-400 ml-1">({{ lesson.duration_minutes }} min)</span>
            </span>
            <RouterLink
              v-if="auth.isAuthenticated && enrollment && isModuleIncluded(module.id)"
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
              <span
                v-if="quiz.is_exam"
                class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-700 border border-rose-200"
              >
                Examen surveillé · {{ quiz.time_limit_minutes || 15 }} min
              </span>
              <span v-else class="text-xs text-slate-400">(quiz · {{ quiz.time_limit_minutes || 15 }} min)</span>
            </div>
            <RouterLink
              v-if="auth.isAuthenticated && enrollment && isModuleIncluded(module.id)"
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
  </div>
</template>
