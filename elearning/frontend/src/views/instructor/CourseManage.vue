<script setup>
import { ref, onMounted, computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import api from '../../services/api'

const props = defineProps({ id: { type: [String, Number], default: null } })
const route = useRoute()
const router = useRouter()

const isNew = computed(() => !route.params.id && !props.id)
const courseId = computed(() => route.params.id || props.id)

const course = ref(null)
const loading = ref(!isNew.value)
const saving = ref(false)

const courseForm = ref({
  title: '', description: '', category: '', level: 'debutant', points_reward: 50,
})

const newModuleTitle = ref('')
const newLesson = ref({}) // { [moduleId]: { title, content } }
const quizBuilder = ref({}) // { [moduleId]: { title, description, passing_score, questions: [...] } }
const showQuizForm = ref({})

async function load() {
  if (isNew.value) return
  loading.value = true
  const { data } = await api.get(`/courses/${courseId.value}`)
  course.value = data
  courseForm.value = {
    title: data.title, description: data.description, category: data.category,
    level: data.level, points_reward: data.points_reward,
  }
  loading.value = false
}

async function saveCourseInfo() {
  saving.value = true
  if (isNew.value) {
    const { data } = await api.post('/courses', courseForm.value)
    router.replace({ name: 'course-manage', params: { id: data.id } })
    course.value = data
  } else {
    const { data } = await api.put(`/courses/${courseId.value}`, courseForm.value)
    course.value = { ...course.value, ...data }
  }
  saving.value = false
}

async function togglePublish() {
  const { data } = await api.put(`/courses/${courseId.value}`, { published: !course.value.published })
  course.value.published = data.published
}

async function addModule() {
  if (!newModuleTitle.value.trim()) return
  const { data } = await api.post(`/courses/${courseId.value}/modules`, { title: newModuleTitle.value })
  course.value.modules.push({ ...data, lessons: [], quizzes: [] })
  newModuleTitle.value = ''
}

async function addLesson(moduleId) {
  const form = newLesson.value[moduleId]
  if (!form?.title?.trim()) return
  const { data } = await api.post(`/modules/${moduleId}/lessons`, form)
  const mod = course.value.modules.find((m) => m.id === moduleId)
  mod.lessons.push(data)
  newLesson.value[moduleId] = { title: '', content: '' }
}

function initQuizBuilder(moduleId) {
  showQuizForm.value[moduleId] = true
  quizBuilder.value[moduleId] = {
    title: '', description: '', passing_score: 60,
    questions: [{ question_text: '', points: 1, answers: [{ answer_text: '', is_correct: true }, { answer_text: '', is_correct: false }] }],
  }
}

function addQuestion(moduleId) {
  quizBuilder.value[moduleId].questions.push({
    question_text: '', points: 1,
    answers: [{ answer_text: '', is_correct: true }, { answer_text: '', is_correct: false }],
  })
}

function addAnswer(moduleId, qIndex) {
  quizBuilder.value[moduleId].questions[qIndex].answers.push({ answer_text: '', is_correct: false })
}

async function saveQuiz(moduleId) {
  const payload = quizBuilder.value[moduleId]
  const { data } = await api.post(`/modules/${moduleId}/quizzes`, payload)
  const mod = course.value.modules.find((m) => m.id === moduleId)
  mod.quizzes.push(data)
  showQuizForm.value[moduleId] = false
}

async function deleteCourse() {
  if (!confirm("Voulez-vous vraiment supprimer ce cours ? Cette action est irréversible.")) return
  await api.delete(`/courses/${courseId.value}`)
  router.push({ name: 'instructor-dashboard' })
}

async function deleteModule(moduleId) {
  if (!confirm("Voulez-vous vraiment supprimer ce module ?")) return
  await api.delete(`/modules/${moduleId}`)
  course.value.modules = course.value.modules.filter((m) => m.id !== moduleId)
}

async function deleteLesson(lessonId, moduleId) {
  if (!confirm("Voulez-vous vraiment supprimer cette leçon ?")) return
  await api.delete(`/lessons/${lessonId}`)
  const mod = course.value.modules.find((m) => m.id === moduleId)
  mod.lessons = mod.lessons.filter((l) => l.id !== lessonId)
}

onMounted(load)
</script>

<template>
  <div class="max-w-4xl mx-auto px-4 py-10">
    <h1 class="text-3xl font-display font-bold text-primary-900 mb-8">
      {{ isNew ? 'Nouveau cours' : 'Gérer le cours' }}
    </h1>

    <div v-if="loading" class="text-slate-400">Chargement...</div>

    <template v-else>
      <div class="card mb-8">
        <h2 class="font-semibold mb-4">Informations générales</h2>
        <div class="grid sm:grid-cols-2 gap-4">
          <div class="sm:col-span-2">
            <label class="text-sm font-medium">Titre du cours</label>
            <input v-model="courseForm.title" class="input mt-1" />
          </div>
          <div class="sm:col-span-2">
            <label class="text-sm font-medium">Description</label>
            <textarea v-model="courseForm.description" rows="3" class="input mt-1"></textarea>
          </div>
          <div>
            <label class="text-sm font-medium">Catégorie</label>
            <input v-model="courseForm.category" class="input mt-1" />
          </div>
          <div>
            <label class="text-sm font-medium">Niveau</label>
            <select v-model="courseForm.level" class="input mt-1">
              <option value="debutant">Débutant</option>
              <option value="intermediaire">Intermédiaire</option>
              <option value="avance">Avancé</option>
            </select>
          </div>
          <div>
            <label class="text-sm font-medium">Points à la fin du cours</label>
            <input v-model.number="courseForm.points_reward" type="number" class="input mt-1" />
          </div>
        </div>
        <div class="flex items-center gap-3 mt-4">
          <button @click="saveCourseInfo" :disabled="saving" class="btn btn-primary">
            {{ saving ? 'Enregistrement...' : 'Enregistrer' }}
          </button>
          <button v-if="!isNew" @click="togglePublish" class="btn btn-outline">
            {{ course.published ? '🔒 Dépublier' : '🚀 Publier le cours' }}
          </button>
          <button v-if="!isNew" @click="deleteCourse" class="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 font-medium transition text-sm">
            🗑️ Supprimer le cours
          </button>
        </div>
      </div>

      <template v-if="!isNew">
        <div class="card mb-8">
          <h2 class="font-semibold mb-4">Ajouter un module</h2>
          <div class="flex gap-2">
            <input v-model="newModuleTitle" placeholder="Titre du module" class="input" @keyup.enter="addModule" />
            <button @click="addModule" class="btn btn-primary shrink-0">Ajouter</button>
          </div>
        </div>

        <div v-for="mod in course.modules" :key="mod.id" class="card mb-6">
          <div class="flex justify-between items-center mb-3">
            <h3 class="font-semibold text-primary-900">{{ mod.title }}</h3>
            <button @click="deleteModule(mod.id)" class="text-red-600 hover:text-red-800 text-xs font-medium transition">
              🗑️ Supprimer le module
            </button>
          </div>

          <ul class="mb-4 divide-y divide-slate-100">
            <li v-for="l in mod.lessons" :key="l.id" class="py-2 text-sm flex justify-between items-center">
              <span>📄 {{ l.title }}</span>
              <button @click="deleteLesson(l.id, mod.id)" class="text-red-600 hover:text-red-800 transition ml-2" title="Supprimer la leçon">
                🗑️
              </button>
            </li>
            <li v-for="q in mod.quizzes" :key="'q'+q.id" class="py-2 text-sm">📝 {{ q.title }} (quiz)</li>
          </ul>

          <div class="bg-slate-50 rounded-lg p-4 mb-3">
            <p class="text-xs font-semibold text-slate-500 mb-2">Nouvelle leçon</p>
            <input
              v-model="(newLesson[mod.id] = newLesson[mod.id] || { title: '', content: '' }).title"
              placeholder="Titre de la leçon"
              class="input mb-2"
            />
            <textarea
              v-model="newLesson[mod.id].content"
              placeholder="Contenu de la leçon"
              rows="2"
              class="input mb-2"
            ></textarea>
            <button @click="addLesson(mod.id)" class="btn btn-outline text-sm">+ Ajouter la leçon</button>
          </div>

          <div v-if="!showQuizForm[mod.id]">
            <button @click="initQuizBuilder(mod.id)" class="btn btn-outline text-sm">+ Ajouter un quiz</button>
          </div>

          <div v-else class="bg-accent-400/5 rounded-lg p-4 space-y-4">
            <input v-model="quizBuilder[mod.id].title" placeholder="Titre du quiz" class="input" />
            <textarea v-model="quizBuilder[mod.id].description" placeholder="Description" rows="2" class="input"></textarea>
            <div>
              <label class="text-sm font-medium">Score minimum de réussite (%)</label>
              <input v-model.number="quizBuilder[mod.id].passing_score" type="number" class="input mt-1" />
            </div>

            <div v-for="(q, qi) in quizBuilder[mod.id].questions" :key="qi" class="border border-slate-200 rounded-lg p-3">
              <input v-model="q.question_text" placeholder="Intitulé de la question" class="input mb-2" />
              <div v-for="(a, ai) in q.answers" :key="ai" class="flex items-center gap-2 mb-1">
                <input type="radio" :name="'correct-'+mod.id+'-'+qi" :checked="a.is_correct" @change="q.answers.forEach((x,idx)=>x.is_correct = idx===ai)" />
                <input v-model="a.answer_text" placeholder="Texte de la réponse" class="input" />
              </div>
              <button @click="addAnswer(mod.id, qi)" class="text-xs text-primary-700">+ Ajouter une réponse</button>
            </div>

            <button @click="addQuestion(mod.id)" class="btn btn-outline text-sm">+ Ajouter une question</button>
            <div class="flex gap-2">
              <button @click="saveQuiz(mod.id)" class="btn btn-primary text-sm">Enregistrer le quiz</button>
              <button @click="showQuizForm[mod.id] = false" class="btn btn-outline text-sm">Annuler</button>
            </div>
          </div>
        </div>
      </template>
    </template>
  </div>
</template>
