<script setup>
import { ref, onMounted } from 'vue'
import api from '../services/api'

const courses = ref([])
const loading = ref(true)
const search = ref('')

async function loadCourses() {
  loading.value = true
  const { data } = await api.get('/courses', { params: { q: search.value || undefined } })
  courses.value = data.data
  loading.value = false
}

onMounted(loadCourses)
</script>

<template>
  <div class="max-w-6xl mx-auto px-4 py-10">
    <div class="mb-8">
      <h1 class="text-3xl font-display font-bold text-primary-900">Catalogue des cours</h1>
      <p class="text-slate-500 mt-1">Progressez à votre rythme, gagnez des points et des badges.</p>
    </div>

    <div class="flex gap-2 mb-8 max-w-md">
      <input v-model="search" @keyup.enter="loadCourses" type="text" placeholder="Rechercher un cours..." class="input" />
      <button @click="loadCourses" class="btn btn-primary shrink-0">Rechercher</button>
    </div>

    <div v-if="loading" class="text-slate-400">Chargement des cours...</div>

    <div v-else-if="courses.length === 0" class="text-slate-400">Aucun cours trouvé pour le moment.</div>

    <div v-else class="grid sm:grid-cols-2 lg:grid-cols-3 gap-6">
      <RouterLink
        v-for="course in courses"
        :key="course.id"
        :to="{ name: 'course-detail', params: { id: course.id } }"
        class="card hover:shadow-md transition group"
      >
        <div class="flex items-center justify-between mb-3">
          <span class="badge-pill">{{ course.category || 'Général' }}</span>
          <span class="text-xs uppercase tracking-wide text-slate-400">{{ course.level }}</span>
        </div>
        <h2 class="text-lg font-semibold text-primary-900 group-hover:text-primary-700">{{ course.title }}</h2>
        <p class="text-sm text-slate-500 mt-2 line-clamp-3">{{ course.description }}</p>
        <div class="flex items-center justify-between mt-4 text-xs text-slate-400">
          <span>👤 {{ course.formateur?.name }}</span>
          <span>🎓 {{ course.enrollments_count }} inscrits</span>
        </div>
      </RouterLink>
    </div>
  </div>
</template>
