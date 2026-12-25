<script setup>
import { ref, onMounted, computed } from 'vue'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
const courses = ref([])
const loading = ref(true)
const search = ref('')
const selectedCategory = ref('Tous')
const profileFilterApplied = ref(false)
const missingProfileFields = ref([])

const categories = ['Tous', 'Génie Informatique', 'Bases de Données', 'Développement', 'Réseaux', 'Sécurité']

async function loadCourses() {
  loading.value = true
  const { data } = await api.get('/courses', { params: { q: search.value || undefined } })
  courses.value = data.data
  profileFilterApplied.value = !!data.profile_filter_applied
  missingProfileFields.value = data.missing_profile_fields || []
  loading.value = false
}

// Filtrer localement par catégorie
const filteredCourses = computed(() => {
  if (selectedCategory.value === 'Tous') {
    return courses.value
  }
  return courses.value.filter(c => c.category?.toLowerCase() === selectedCategory.value.toLowerCase())
})

// Obtenir une couleur de dégradé déterministe par ID de cours pour le visuel des cartes
function getGradient(courseId) {
  const gradients = [
    'from-blue-600 to-indigo-800',
    'from-purple-600 to-indigo-800',
    'from-emerald-600 to-teal-800',
    'from-amber-500 to-orange-700',
    'from-rose-500 to-pink-700',
    'from-cyan-500 to-blue-700'
  ]
  return gradients[courseId % gradients.length]
}

function getLevelBadgeClass(level) {
  const lvl = level?.toLowerCase() || 'debutant'
  if (lvl.includes('deb')) return 'bg-emerald-50 text-emerald-700 border-emerald-100'
  if (lvl.includes('int')) return 'bg-amber-50 text-amber-700 border-amber-100'
  return 'bg-rose-50 text-rose-700 border-rose-100'
}

function handleCategorySelect(cat) {
  selectedCategory.value = cat
}

onMounted(loadCourses)
</script>

<template>
  <div class="max-w-6xl mx-auto px-4 py-12">
    <!-- Header Section -->
    <div class="relative rounded-3xl overflow-hidden bg-gradient-to-r from-primary-900 via-primary-800 to-primary-700 text-white p-8 md:p-12 shadow-md mb-12">
      <div class="absolute inset-0 bg-[radial-gradient(circle_at_70%_120%,rgba(201,162,39,0.15),transparent)] pointer-events-none"></div>
      <div class="relative z-10 max-w-2xl">
        <span class="text-accent-400 font-semibold tracking-wider text-xs uppercase bg-white/10 px-3 py-1 rounded-full border border-white/15">
          📚 Espace d'Apprentissage
        </span>
        <h1 class="text-3xl md:text-5xl font-display font-bold mt-4 mb-3">Catalogue des cours</h1>
        <p class="text-slate-300 text-sm md:text-base leading-relaxed">
          Développez de nouvelles compétences en ingénierie logicielle. Suivez vos leçons, passez vos évaluations et débloquez vos récompenses.
        </p>
      </div>
    </div>

    <!-- Notice de filtrage par parcours académique -->
    <div v-if="auth.isApprenant && profileFilterApplied" class="mb-6 bg-primary-50 border border-primary-100 rounded-2xl p-4 text-xs text-primary-900 flex flex-wrap items-center justify-between gap-2">
      <span>
        🎓 Catalogue filtré pour votre parcours : <strong>{{ auth.user?.filiere }}</strong> · <strong>{{ auth.user?.niveau }}</strong> · <strong>{{ auth.user?.semestre }}</strong>.
      </span>
      <span class="text-primary-700 font-semibold">Vos inscriptions existantes restent accessibles dans « Mes cours ».</span>
    </div>
    <div v-else-if="auth.isApprenant && missingProfileFields.length > 0" class="mb-6 bg-amber-50 border border-amber-200 rounded-2xl p-4 text-xs text-amber-800">
      ⚠️ Certaines informations manquent dans votre profil (<strong>{{ missingProfileFields.join(', ') }}</strong>). Contactez l'administrateur pour filtrer précisément votre catalogue.
    </div>

    <!-- Search and Filter Bar -->
    <div class="bg-white rounded-2xl shadow-sm border border-slate-100 p-6 mb-10 space-y-6">
      <div class="flex flex-col md:flex-row gap-4">
        <div class="relative flex-1">
          <span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
            🔍
          </span>
          <input
            v-model="search"
            @keyup.enter="loadCourses"
            type="text"
            placeholder="Rechercher par titre de cours..."
            class="input pl-10 bg-slate-50 border-slate-200"
          />
        </div>
        <button @click="loadCourses" class="btn btn-primary shrink-0 px-6 py-2.5 rounded-xl shadow">
          Rechercher
        </button>
      </div>

      <!-- Quick Categories Filters -->
      <div>
        <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider mb-3">Filtrer par catégorie</p>
        <div class="flex flex-wrap gap-2">
          <button
            v-for="cat in categories"
            :key="cat"
            @click="handleCategorySelect(cat)"
            class="px-4 py-2 text-xs font-medium rounded-full transition border"
            :class="selectedCategory === cat 
              ? 'bg-primary-900 text-white border-primary-900 shadow-sm' 
              : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100 hover:text-slate-900'"
          >
            {{ cat }}
          </button>
        </div>
      </div>
    </div>

    <!-- Loading State -->
    <div v-if="loading" class="flex flex-col items-center py-20 text-slate-400">
      <span class="animate-spin text-3xl mb-4">🌀</span>
      <span>Chargement des cours en cours...</span>
    </div>

    <!-- Empty State -->
    <div v-else-if="filteredCourses.length === 0" class="text-center py-20 bg-white rounded-2xl border border-dashed border-slate-200">
      <p class="text-3xl mb-3">📭</p>
      <p class="text-slate-500 font-medium">Aucun cours trouvé dans cette catégorie.</p>
      <button @click="search = ''; selectedCategory = 'Tous'; loadCourses();" class="text-xs text-primary-600 font-semibold underline mt-2 hover:text-primary-800">
        Réinitialiser les filtres
      </button>
    </div>

    <!-- Courses Grid -->
    <div v-else class="grid sm:grid-cols-2 lg:grid-cols-3 gap-8">
      <RouterLink
        v-for="course in filteredCourses"
        :key="course.id"
        :to="{ name: 'course-detail', params: { id: course.id } }"
        class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden flex flex-col justify-between hover:-translate-y-1.5 hover:shadow-md duration-300 group"
      >
        <!-- Card Cover Placeholder Gradient -->
        <div class="h-32 bg-gradient-to-br relative overflow-hidden" :class="getGradient(course.id)">
          <div class="absolute inset-0 bg-[radial-gradient(circle_at_70%_120%,rgba(255,255,255,0.15),transparent)]"></div>
          <span class="absolute top-4 left-4 bg-white/20 backdrop-blur-md text-white text-xs font-bold px-2.5 py-1 rounded-full border border-white/20">
            {{ course.category || 'Général' }}
          </span>
          <span class="absolute top-4 right-4 bg-accent-400 text-slate-900 text-xs font-bold px-2.5 py-1 rounded-full shadow-sm">
            ✨ +{{ course.points_reward || 50 }} XP
          </span>
        </div>

        <!-- Card Body -->
        <div class="p-6 flex-1 flex flex-col justify-between">
          <div>
            <div class="flex items-center gap-2 mb-3">
              <span class="text-xs border px-2 py-0.5 rounded font-medium capitalize" :class="getLevelBadgeClass(course.level)">
                {{ course.level || 'débutant' }}
              </span>
            </div>
            <h2 class="text-lg font-bold text-primary-900 group-hover:text-primary-700 leading-snug line-clamp-2">
              {{ course.title }}
            </h2>
            <p class="text-slate-500 text-sm mt-3 line-clamp-3 leading-relaxed">
              {{ course.description }}
            </p>
          </div>

          <!-- Card Footer -->
          <div class="border-t border-slate-50 pt-4 mt-6 flex items-center justify-between text-xs text-slate-400">
            <div class="flex items-center gap-2 min-w-0">
              <div class="w-6 h-6 rounded-full bg-primary-100 text-primary-800 flex items-center justify-center font-bold text-[10px] shrink-0">
                {{ course.formateur?.name?.charAt(0) || 'F' }}
              </div>
              <span class="font-medium text-slate-700 truncate">Enseignant : {{ course.formateur?.name || 'Non attribué' }}</span>
            </div>
            <span class="flex items-center gap-1 font-medium text-slate-500 shrink-0 ml-2">
              👥 {{ course.enrollments_count || 0 }}
            </span>
          </div>
        </div>
      </RouterLink>
    </div>
  </div>
</template>
