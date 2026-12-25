<script setup>
import { ref, onMounted, computed } from 'vue'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const courses = ref([])
const loading = ref(true)
const search = ref('')
const selectedTeacher = ref('all')
const selectedSemester = ref('all')
const classLabel = ref(null)
const missingClass = ref(false)
const availableTeachers = ref([])
const availableSemesters = ref([])

async function loadCourses() {
  loading.value = true
  try {
    const { data } = await api.get('/courses', {
      params: {
        q: search.value || undefined,
        formateur_id: selectedTeacher.value !== 'all' ? selectedTeacher.value : undefined,
        semestre: selectedSemester.value !== 'all' ? selectedSemester.value : undefined,
      },
    })
    courses.value = data.data || []
    classLabel.value = data.class_label || auth.user?.class_label || null
    missingClass.value = !!data.missing_class
    availableTeachers.value = data.available_teachers || []
    availableSemesters.value = data.available_semesters || []
  } finally {
    loading.value = false
  }
}

// Regroupement par semestre
const groupedBySemester = computed(() => {
  const groups = new Map()
  for (const c of courses.value) {
    const sem = c.semestre || 'Autre'
    if (!groups.has(sem)) groups.set(sem, [])
    groups.get(sem).push(c)
  }
  return Array.from(groups.entries())
    .sort((a, b) => a[0].localeCompare(b[0]))
    .map(([semestre, items]) => ({
      semestre,
      label: semestre === 'S1' ? 'Semestre 1' : (semestre === 'S2' ? 'Semestre 2' : semestre),
      courses: items,
    }))
})

function statusBadge(status) {
  if (status === 'termine') return { label: 'Terminé', cls: 'bg-emerald-100 text-emerald-700 border-emerald-200' }
  if (status === 'en_cours') return { label: 'En cours', cls: 'bg-blue-100 text-blue-700 border-blue-200' }
  return { label: 'Non inscrit', cls: 'bg-slate-100 text-slate-600 border-slate-200' }
}

function getGradient(courseId) {
  const gradients = [
    'from-blue-600 to-indigo-800',
    'from-purple-600 to-indigo-800',
    'from-emerald-600 to-teal-800',
    'from-amber-500 to-orange-700',
    'from-rose-500 to-pink-700',
    'from-cyan-500 to-blue-700',
  ]
  return gradients[courseId % gradients.length]
}

function resetFilters() {
  search.value = ''
  selectedTeacher.value = 'all'
  selectedSemester.value = 'all'
  loadCourses()
}

onMounted(loadCourses)
</script>

<template>
  <div class="max-w-6xl mx-auto px-4 py-12">
    <!-- En-tête -->
    <div class="relative rounded-3xl overflow-hidden bg-gradient-to-r from-primary-900 via-primary-800 to-primary-700 text-white p-8 md:p-10 shadow-md mb-10">
      <div class="absolute inset-0 bg-[radial-gradient(circle_at_70%_120%,rgba(201,162,39,0.15),transparent)] pointer-events-none"></div>
      <div class="relative z-10 max-w-2xl">
        <span class="text-accent-400 font-semibold tracking-wider text-xs uppercase bg-white/10 px-3 py-1 rounded-full border border-white/15">
          🏫 Salle de classe
        </span>
        <h1 class="text-3xl md:text-5xl font-display font-bold mt-4 mb-2">Mes matières</h1>
        <p v-if="classLabel" class="text-accent-300 font-semibold text-base md:text-lg">
          {{ classLabel }}
        </p>
        <p v-else class="text-slate-300 text-sm md:text-base leading-relaxed">
          Retrouvez vos matières, vos enseignants et vos chapitres regroupés par semestre.
        </p>
      </div>
    </div>

    <!-- Message si la classe n'est pas encore définie -->
    <div v-if="!loading && auth.isApprenant && missingClass" class="card border-2 border-amber-200 bg-amber-50 text-amber-900 text-center py-12 px-6">
      <p class="text-4xl mb-3">🏫</p>
      <p class="text-lg font-bold">Votre classe n'est pas encore définie, contactez l'administration.</p>
      <p class="text-xs text-amber-700 mt-2">Seul l'administrateur peut attribuer votre filière et votre niveau après validation du compte.</p>
    </div>

    <template v-else>
      <!-- Barre de recherche & filtres Enseignant / Semestre -->
      <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-6 mb-10 space-y-5">
        <div class="flex flex-col md:flex-row gap-4">
          <div class="relative flex-1">
            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
              🔍
            </span>
            <input
              v-model="search"
              @keyup.enter="loadCourses"
              type="text"
              placeholder="Rechercher une matière..."
              class="input !pl-11 bg-slate-50 border-slate-200 focus:bg-white"
            />
          </div>
          <button @click="loadCourses" class="btn btn-primary shrink-0 px-6 py-2.5 rounded-xl shadow">
            Rechercher
          </button>
        </div>

        <div v-if="availableSemesters.length > 0 || availableTeachers.length > 0" class="flex flex-col sm:flex-row gap-4">
          <!-- Filtre par semestre (uniquement semestres contenant >= 1 cours) -->
          <div v-if="availableSemesters.length > 0" class="flex-1">
            <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-2">Filtrer par semestre</p>
            <div class="flex flex-wrap gap-2">
              <button
                @click="selectedSemester = 'all'; loadCourses()"
                class="px-4 py-1.5 text-xs font-medium rounded-full transition border"
                :class="selectedSemester === 'all' ? 'bg-primary-900 text-white border-primary-900' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'"
              >
                Tous
              </button>
              <button
                v-for="sem in availableSemesters"
                :key="sem"
                @click="selectedSemester = sem; loadCourses()"
                class="px-4 py-1.5 text-xs font-medium rounded-full transition border"
                :class="selectedSemester === sem ? 'bg-primary-900 text-white border-primary-900' : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100'"
              >
                {{ sem === 'S1' ? 'Semestre 1' : (sem === 'S2' ? 'Semestre 2' : sem) }}
              </button>
            </div>
          </div>

          <!-- Filtre par enseignant (uniquement enseignants ayant >= 1 cours) -->
          <div v-if="availableTeachers.length > 0" class="sm:w-72">
            <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-2">Filtrer par enseignant</p>
            <select v-model="selectedTeacher" @change="loadCourses" class="input text-xs py-2 bg-slate-50 border-slate-200">
              <option value="all">Tous les enseignants</option>
              <option v-for="t in availableTeachers" :key="t.id" :value="t.id">{{ t.name }}</option>
            </select>
          </div>
        </div>
      </div>

      <!-- Chargement -->
      <div v-if="loading" class="flex flex-col items-center py-20 text-slate-400">
        <span class="animate-spin text-3xl mb-4">🌀</span>
        <span>Chargement de vos matières...</span>
      </div>

      <!-- Vide -->
      <div v-else-if="courses.length === 0" class="text-center py-20 bg-white rounded-2xl border border-dashed border-slate-200">
        <p class="text-3xl mb-3">📭</p>
        <p class="text-slate-500 font-medium">Aucune matière trouvée pour ces critères.</p>
        <button @click="resetFilters" class="text-xs text-primary-600 font-semibold underline mt-2 hover:text-primary-800">
          Réinitialiser les filtres
        </button>
      </div>

      <!-- Groupement par semestre -->
      <div v-else class="space-y-12">
        <section v-for="group in groupedBySemester" :key="group.semestre">
          <div class="flex items-center justify-between border-b border-slate-200 pb-3 mb-6">
            <h2 class="text-2xl font-display font-bold text-primary-900">📅 {{ group.label }}</h2>
            <span class="text-xs font-bold px-3 py-1 rounded-full bg-primary-50 text-primary-700 border border-primary-100">
              {{ group.courses.length }} matière{{ group.courses.length > 1 ? 's' : '' }}
            </span>
          </div>

          <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-7">
            <RouterLink
              v-for="course in group.courses"
              :key="course.id"
              :to="{ name: 'course-detail', params: { id: course.id } }"
              class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden flex flex-col justify-between hover:-translate-y-1.5 hover:shadow-md duration-300 group"
            >
              <!-- Bandeau -->
              <div class="h-28 bg-gradient-to-br relative overflow-hidden" :class="getGradient(course.id)">
                <div class="absolute inset-0 bg-[radial-gradient(circle_at_70%_120%,rgba(255,255,255,0.15),transparent)]"></div>
                <span class="absolute top-3 left-3 bg-white/20 backdrop-blur-md text-white text-[11px] font-bold px-2.5 py-1 rounded-full border border-white/20">
                  {{ course.semestre || 'S1' }}
                </span>
                <span class="absolute top-3 right-3 bg-accent-400 text-slate-900 text-[11px] font-bold px-2.5 py-1 rounded-full shadow-sm">
                  ✨ {{ auth.isApprenant && course.enrollment_status !== 'non_inscrit' ? `${course.course_points || 0} XP` : `+${course.points_reward || 50} XP` }}
                </span>
              </div>

              <!-- Corps -->
              <div class="p-5 flex-1 flex flex-col justify-between">
                <div>
                  <div class="flex items-center justify-between gap-2 mb-2.5">
                    <span class="text-[11px] text-slate-500 font-semibold">
                      📑 {{ course.modules_count ?? 0 }} chapitre{{ (course.modules_count ?? 0) > 1 ? 's' : '' }}
                    </span>
                    <span
                      v-if="auth.isApprenant"
                      class="text-[10px] font-bold px-2.5 py-0.5 rounded-full border"
                      :class="statusBadge(course.enrollment_status).cls"
                    >
                      {{ statusBadge(course.enrollment_status).label }}
                    </span>
                  </div>

                  <h3 class="text-base font-bold text-primary-900 group-hover:text-primary-700 leading-snug line-clamp-2">
                    {{ course.title }}
                  </h3>
                  <p class="text-slate-500 text-xs mt-2 line-clamp-2 leading-relaxed">
                    {{ course.description }}
                  </p>
                </div>

                <!-- Pied : Enseignant + photo/avatar -->
                <div class="border-t border-slate-100 pt-3.5 mt-5 flex items-center justify-between text-xs">
                  <div class="flex items-center gap-2 min-w-0">
                    <img
                      v-if="course.formateur?.avatar"
                      :src="course.formateur.avatar"
                      :alt="course.formateur.name"
                      class="w-7 h-7 rounded-full object-cover border border-slate-200 shrink-0"
                    />
                    <div v-else class="w-7 h-7 rounded-full bg-primary-100 text-primary-800 flex items-center justify-center font-bold text-[11px] shrink-0">
                      {{ course.formateur?.name?.charAt(0) || 'E' }}
                    </div>
                    <span class="font-medium text-slate-700 truncate">{{ course.formateur?.name || 'Enseignant' }}</span>
                  </div>
                  <span class="text-primary-700 font-semibold shrink-0 ml-2">Ouvrir →</span>
                </div>
              </div>
            </RouterLink>
          </div>
        </section>
      </div>
    </template>
  </div>
</template>
