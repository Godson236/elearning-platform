<script setup>
import { ref, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import api from '../services/api'

const route = useRoute()

const quiz = ref(null)
const answers = ref({})
const loading = ref(true)
const submitting = ref(false)
const result = ref(null)

async function load() {
  loading.value = true
  const { data } = await api.get(`/quizzes/${route.params.id}`)
  quiz.value = data
  loading.value = false
}

async function submit() {
  submitting.value = true
  const { data } = await api.post(`/quizzes/${quiz.value.id}/submit`, { answers: answers.value })
  result.value = data
  submitting.value = false
}

onMounted(load)
</script>

<template>
  <div v-if="loading" class="max-w-3xl mx-auto px-4 py-10 text-slate-400">Chargement du quiz...</div>

  <div v-else-if="result" class="max-w-2xl mx-auto px-4 py-16 text-center">
    <div class="card">
      <div class="text-5xl mb-4">{{ result.passed ? '🎉' : '💪' }}</div>
      <h1 class="text-2xl font-display font-bold text-primary-900">
        {{ result.passed ? 'Quiz réussi !' : 'Quiz terminé' }}
      </h1>
      <p class="text-slate-500 mt-2">Votre score : <strong>{{ result.score_percent }}%</strong></p>
      <p v-if="!result.passed" class="text-sm text-slate-400 mt-2">
        N'hésitez pas à revoir la leçon et retenter le quiz pour vous améliorer.
      </p>
      <RouterLink :to="{ name: 'course-detail', params: { id: quiz.module.course_id } }" class="btn btn-primary mt-6">
        Retour au cours
      </RouterLink>
    </div>
  </div>

  <div v-else-if="quiz" class="max-w-3xl mx-auto px-4 py-10">
    <h1 class="text-2xl font-display font-bold text-primary-900 mb-2">{{ quiz.title }}</h1>
    <p class="text-slate-500 mb-8">{{ quiz.description }}</p>

    <form @submit.prevent="submit" class="space-y-6">
      <div v-for="(question, i) in quiz.questions" :key="question.id" class="card">
        <p class="font-medium mb-3">{{ i + 1 }}. {{ question.question_text }}</p>
        <div class="space-y-2">
          <label
            v-for="answer in question.answers"
            :key="answer.id"
            class="flex items-center gap-2 rounded-lg border border-slate-200 px-3 py-2 cursor-pointer hover:bg-slate-50"
          >
            <input type="radio" :name="'q'+question.id" :value="answer.id" v-model="answers[question.id]" />
            <span>{{ answer.answer_text }}</span>
          </label>
        </div>
      </div>

      <button :disabled="submitting" class="btn btn-primary w-full">
        {{ submitting ? 'Correction en cours...' : 'Soumettre mes réponses' }}
      </button>
    </form>
  </div>
</template>
