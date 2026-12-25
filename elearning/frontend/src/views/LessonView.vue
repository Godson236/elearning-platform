<script setup>
import { ref, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import api from '../services/api'

const route = useRoute()
const router = useRouter()

const lesson = ref(null)
const loading = ref(true)
const completing = ref(false)
const done = ref(false)

async function load() {
  loading.value = true
  const { data } = await api.get(`/lessons/${route.params.id}`)
  lesson.value = data
  loading.value = false
}

async function markComplete() {
  completing.value = true
  await api.post(`/lessons/${lesson.value.id}/complete`)
  done.value = true
  completing.value = false
}

function backToCourse() {
  router.push({ name: 'course-detail', params: { id: lesson.value.module.course.id } })
}

onMounted(load)
</script>

<template>
  <div v-if="loading" class="max-w-3xl mx-auto px-4 py-10 text-slate-400">Chargement...</div>

  <div v-else-if="lesson" class="max-w-3xl mx-auto px-4 py-10">
    <button @click="backToCourse" class="text-sm text-primary-700 mb-4">← Retour au cours</button>

    <div class="flex flex-wrap items-center gap-2 mb-2">
      <span v-if="lesson.module?.title" class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-primary-50 text-primary-700 border border-primary-100">
        📑 {{ lesson.module.title }}
      </span>
      <span v-if="lesson.duration_minutes" class="text-xs text-slate-400">
        ⏱️ {{ lesson.duration_minutes }} min
      </span>
    </div>

    <h1 class="text-2xl font-display font-bold text-primary-900 mb-4">{{ lesson.title }}</h1>

    <div v-if="lesson.video_url" class="mb-6 aspect-video bg-black rounded-lg overflow-hidden">
      <iframe :src="lesson.video_url" class="w-full h-full" frameborder="0" allowfullscreen></iframe>
    </div>

    <div class="card prose max-w-none whitespace-pre-line leading-relaxed">
      {{ lesson.content }}
    </div>

    <!-- Support de cours PDF -->
    <div v-if="lesson.pdf_path" class="mt-6 p-4 bg-primary-50 border border-primary-100 rounded-2xl flex items-center justify-between">
      <div class="flex items-center gap-3">
        <span class="text-2xl bg-white p-2 rounded-xl shadow-sm border border-primary-50">📄</span>
        <div>
          <p class="text-sm font-bold text-primary-900">Support de cours PDF</p>
          <p class="text-xs text-slate-500">Téléchargez le document d'accompagnement officiel.</p>
        </div>
      </div>
      <a :href="lesson.pdf_path" target="_blank" download class="btn btn-outline text-xs py-2 px-4 shrink-0 bg-white shadow-sm hover:shadow transition">
        📥 Télécharger
      </a>
    </div>

    <div class="mt-6">
      <div v-if="done" class="bg-green-50 text-green-700 rounded-lg p-4 text-sm">
        ✅ Leçon marquée comme terminée — vos points ont été mis à jour !
      </div>
      <button v-else @click="markComplete" :disabled="completing" class="btn btn-primary">
        {{ completing ? 'Enregistrement...' : 'Marquer comme terminé (+5 pts)' }}
      </button>
    </div>
  </div>
</template>
