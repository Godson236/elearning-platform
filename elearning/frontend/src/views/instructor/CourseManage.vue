<script setup>
import { ref, onMounted, computed } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import api from '../../services/api'
import { useAuthStore } from '../../stores/auth'
import { useToastStore } from '../../stores/toast'

const props = defineProps({ id: { type: [String, Number], default: null } })
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const toast = useToastStore()

const isNew = computed(() => !route.params.id && !props.id)
const courseId = computed(() => route.params.id || props.id)

const course = ref(null)
const instructors = ref([])
const loading = ref(!isNew.value)
const saving = ref(false)

const courseForm = ref({
  title: '', description: '', category: '', level: 'debutant', points_reward: 50,
  filiere: 'Génie Informatique', niveau: 'L3', semestre: 'S1', formateur_id: null,
})

const newModuleTitle = ref('')
const newLesson = ref({}) // { [moduleId]: { title, content } }
const quizBuilder = ref({}) // { [moduleId]: { title, description, passing_score, questions: [...] } }
const showQuizForm = ref({})

async function load() {
  if (auth.isAdmin) {
    try {
      const { data } = await api.get('/admin/instructors')
      instructors.value = data
    } catch (e) {
      // ignore
    }
  }
  if (isNew.value) return
  loading.value = true
  try {
    const { data } = await api.get(`/courses/${courseId.value}`)
    course.value = data
    courseForm.value = {
      title: data.title, description: data.description, category: data.category,
      level: data.level, points_reward: data.points_reward,
      filiere: data.filiere || 'Génie Informatique', niveau: data.niveau || 'L3', semestre: data.semestre || 'S1',
      formateur_id: data.formateur_id,
    }
  } catch (e) {
    toast.error(e.response?.data?.message || 'Accès refusé à ce cours.')
    router.replace({ name: 'instructor-dashboard' })
  } finally {
    loading.value = false
  }
}

async function saveCourseInfo() {
  saving.value = true
  try {
    if (isNew.value) {
      const { data } = await api.post('/courses', courseForm.value)
      toast.success("Cours créé avec succès !")
      if (data.warnings?.length) {
        toast.info(data.warnings[0])
      }
      router.replace({ name: 'course-manage', params: { id: data.id } })
      course.value = data
    } else {
      const { data } = await api.put(`/courses/${courseId.value}`, courseForm.value)
      toast.success("Informations du cours enregistrées.")
      if (data.warnings?.length) {
        toast.info(data.warnings[0])
      }
      course.value = { ...course.value, ...data }
    }
  } catch (e) {
    toast.error(e.response?.data?.message || "Erreur lors de la sauvegarde du cours.")
  } finally {
    saving.value = false
  }
}

async function togglePublish() {
  try {
    const { data } = await api.put(`/courses/${courseId.value}`, { published: !course.value.published })
    course.value.published = data.published
    toast.success(data.published ? "Le cours est désormais public 🚀" : "Le cours a été retiré du catalogue 🔒")
  } catch (e) {
    toast.error("Erreur lors de la modification du statut de publication.")
  }
}

async function startLive() {
  try {
    const { data } = await api.post(`/courses/${courseId.value}/start-live`)
    course.value.is_live = true
    toast.success("Cours en direct démarré ! Redirection...")
    router.push({ name: 'live-classroom', params: { id: courseId.value } })
  } catch (e) {
    toast.error("Impossible de démarrer le cours en direct.")
  }
}

async function stopLive() {
  try {
    await api.post(`/courses/${courseId.value}/stop-live`)
    course.value.is_live = false
    toast.success("Cours en direct arrêté.")
  } catch (e) {
    toast.error("Impossible d'arrêter le cours en direct.")
  }
}

function rejoinLive() {
  router.push({ name: 'live-classroom', params: { id: courseId.value } })
}

async function addModule() {
  if (!newModuleTitle.value.trim()) return
  try {
    const { data } = await api.post(`/courses/${courseId.value}/modules`, { title: newModuleTitle.value })
    course.value.modules.push({ ...data, lessons: [], quizzes: [] })
    newModuleTitle.value = ''
    toast.success("Chapitre ajouté !")
  } catch (e) {
    toast.error("Erreur lors de la création du chapitre.")
  }
}

const editingLessonId = ref(null)

function startEditLesson(lesson, moduleId) {
  editingLessonId.value = lesson.id
  newLesson.value[moduleId] = { 
    title: lesson.title, 
    content: lesson.content,
    video_url: lesson.video_url,
    pdf_path: lesson.pdf_path
  }
}

function cancelEditLesson(moduleId) {
  editingLessonId.value = null
  newLesson.value[moduleId] = { title: '', content: '', video_url: '', pdf_path: '' }
}

async function saveLesson(moduleId) {
  const form = newLesson.value[moduleId]
  if (!form?.title?.trim()) return
  
  saving.value = true
  const formData = new FormData()
  formData.append('title', form.title)
  formData.append('content', form.content || '')
  if (form.video_url) {
    formData.append('video_url', form.video_url)
  }
  if (form.pdfFile) {
    formData.append('pdf_file', form.pdfFile)
  }

  try {
    if (editingLessonId.value) {
      formData.append('_method', 'PUT')
      const { data } = await api.post(`/lessons/${editingLessonId.value}`, formData, {
        headers: { 'Content-Type': 'multipart/form-data' }
      })
      const mod = course.value.modules.find((m) => m.id === moduleId)
      const idx = mod.lessons.findIndex((l) => l.id === editingLessonId.value)
      mod.lessons[idx] = data
      editingLessonId.value = null
      toast.success("Leçon modifiée !")
    } else {
      const { data } = await api.post(`/modules/${moduleId}/lessons`, formData, {
        headers: { 'Content-Type': 'multipart/form-data' }
      })
      const mod = course.value.modules.find((m) => m.id === moduleId)
      mod.lessons.push(data)
      toast.success("Leçon ajoutée !")
    }
    newLesson.value[moduleId] = { title: '', content: '', video_url: '', pdf_path: '' }
  } catch (e) {
    toast.error("Erreur lors de l'enregistrement de la leçon.")
  } finally {
    saving.value = false
  }
}

const editingQuizId = ref({})

function startEditQuiz(quiz, moduleId) {
  showQuizForm.value[moduleId] = true
  editingQuizId.value[moduleId] = quiz.id
  const copy = JSON.parse(JSON.stringify(quiz))
  copy.is_exam = !!copy.is_exam
  copy.allow_camera_check = copy.allow_camera_check !== false
  copy.max_tab_switches = copy.max_tab_switches || 3
  copy.time_limit_minutes = copy.time_limit_minutes || 15
  copy.questions = (copy.questions || []).map((q) => ({
    ...q,
    type: q.type || 'mcq',
    answers: q.answers || [],
  }))
  quizBuilder.value[moduleId] = copy
}

function cancelEditQuiz(moduleId) {
  showQuizForm.value[moduleId] = false
  editingQuizId.value[moduleId] = null
}

function initQuizBuilder(moduleId) {
  showQuizForm.value[moduleId] = true
  editingQuizId.value[moduleId] = null
  quizBuilder.value[moduleId] = {
    title: '', description: '', passing_score: 60,
    time_limit_minutes: 15, is_exam: false, max_tab_switches: 3, allow_camera_check: true,
    questions: [{ question_text: '', type: 'mcq', points: 2, answers: [{ answer_text: '', is_correct: true }, { answer_text: '', is_correct: false }] }],
  }
}

function addQuestion(moduleId, type = 'mcq') {
  quizBuilder.value[moduleId].questions.push({
    question_text: '',
    type,
    points: type === 'open' ? 5 : 2,
    answers: type === 'mcq' ? [{ answer_text: '', is_correct: true }, { answer_text: '', is_correct: false }] : [],
  })
}

function addAnswer(moduleId, qIndex) {
  quizBuilder.value[moduleId].questions[qIndex].answers.push({ answer_text: '', is_correct: false })
}

async function saveQuiz(moduleId) {
  const payload = quizBuilder.value[moduleId]
  const quizId = editingQuizId.value[moduleId]
  try {
    if (quizId) {
      const { data } = await api.put(`/quizzes/${quizId}`, payload)
      const mod = course.value.modules.find((m) => m.id === moduleId)
      const idx = mod.quizzes.findIndex((q) => q.id === quizId)
      mod.quizzes[idx] = data
      editingQuizId.value[moduleId] = null
      toast.success("Quiz modifié !")
    } else {
      const { data } = await api.post(`/modules/${moduleId}/quizzes`, payload)
      const mod = course.value.modules.find((m) => m.id === moduleId)
      mod.quizzes.push(data)
      toast.success("Quiz enregistré !")
    }
    showQuizForm.value[moduleId] = false
  } catch (e) {
    toast.error("Erreur lors de l'enregistrement du quiz.")
  }
}

async function deleteCourse() {
  if (!confirm("Voulez-vous vraiment supprimer ce cours ? Cette action est irréversible.")) return
  try {
    await api.delete(`/courses/${courseId.value}`)
    toast.success("Cours supprimé avec succès.")
    router.push({ name: 'instructor-dashboard' })
  } catch (e) {
    toast.error("Erreur lors de la suppression du cours.")
  }
}

async function deleteModule(moduleId) {
  if (!confirm("Voulez-vous vraiment supprimer ce chapitre ?")) return
  try {
    await api.delete(`/modules/${moduleId}`)
    course.value.modules = course.value.modules.filter((m) => m.id !== moduleId)
    toast.success("Chapitre supprimé.")
  } catch (e) {
    toast.error("Erreur lors de la suppression du chapitre.")
  }
}

async function deleteLesson(lessonId, moduleId) {
  if (!confirm("Voulez-vous vraiment supprimer cette leçon ?")) return
  try {
    await api.delete(`/lessons/${lessonId}`)
    const mod = course.value.modules.find((m) => m.id === moduleId)
    mod.lessons = mod.lessons.filter((l) => l.id !== lessonId)
    toast.success("Leçon supprimée.")
  } catch (e) {
    toast.error("Erreur lors de la suppression de la leçon.")
  }
}

async function deleteQuiz(quizId, moduleId) {
  if (!confirm("Voulez-vous vraiment supprimer ce quiz ?")) return
  try {
    await api.delete(`/quizzes/${quizId}`)
    const mod = course.value.modules.find((m) => m.id === moduleId)
    mod.quizzes = mod.quizzes.filter((q) => q.id !== quizId)
    toast.success("Quiz supprimé.")
  } catch (e) {
    toast.error("Erreur lors de la suppression du quiz.")
  }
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
            <label class="text-sm font-medium">Niveau d'études</label>
            <select v-model="courseForm.niveau" class="input mt-1">
              <option value="L1">Licence 1 (L1)</option>
              <option value="L2">Licence 2 (L2)</option>
              <option value="L3">Licence 3 (L3)</option>
              <option value="Master">Master (M1/M2)</option>
            </select>
          </div>
          <div>
            <label class="text-sm font-medium">Filière</label>
            <select v-model="courseForm.filiere" class="input mt-1">
              <option value="Génie Informatique">Génie Informatique</option>
              <option value="Bases de Données">Bases de Données</option>
              <option value="Développement">Développement</option>
              <option value="Réseaux">Réseaux</option>
              <option value="Sécurité">Sécurité</option>
              <option value="Génie logiciel">Génie logiciel</option>
              <option value="Informatique">Informatique</option>
            </select>
          </div>
          <div v-if="auth.isAdmin && instructors.length > 0" class="sm:col-span-2">
            <label class="text-sm font-medium">Enseignant responsable (Admin)</label>
            <select v-model.number="courseForm.formateur_id" class="input mt-1">
              <option v-for="inst in instructors" :key="inst.id" :value="inst.id">
                {{ inst.name }} ({{ inst.email }}) — {{ inst.courses_created_count }} cours
              </option>
            </select>
          </div>
          <div>
            <label class="text-sm font-medium">Semestre</label>
            <select v-model="courseForm.semestre" class="input mt-1">
              <option value="S1">Semestre 1 (S1)</option>
              <option value="S2">Semestre 2 (S2)</option>
            </select>
          </div>
          <div>
            <label class="text-sm font-medium">Difficulté (Niveau)</label>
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
        <div class="flex flex-wrap items-center gap-3 mt-4">
          <button @click="saveCourseInfo" :disabled="saving" class="btn btn-primary">
            {{ saving ? 'Enregistrement...' : 'Enregistrer' }}
          </button>
          <button v-if="!isNew" @click="togglePublish" class="btn btn-outline">
            {{ course.published ? '🔒 Dépublier' : '🚀 Publier le cours' }}
          </button>
          <button v-if="!isNew && !course.is_live" @click="startLive" class="btn bg-emerald-600 hover:bg-emerald-700 text-white border-0 text-sm">
            🎙️ Démarrer le direct
          </button>
          <template v-if="!isNew && course.is_live">
            <button @click="rejoinLive" class="btn bg-rose-600 hover:bg-rose-700 text-white border-0 text-sm animate-pulse">
              🎙️ Rejoindre la visio
            </button>
            <button @click="stopLive" class="btn btn-outline border-red-200 text-red-600 hover:bg-red-50 text-sm">
              🛑 Arrêter la visio
            </button>
          </template>
          <button v-if="!isNew" @click="deleteCourse" class="px-4 py-2 bg-red-600 text-white rounded-lg hover:bg-red-700 font-medium transition text-sm">
            🗑️ Supprimer le cours
          </button>
        </div>
      </div>

      <template v-if="!isNew">
        <div class="card mb-8">
          <h2 class="font-semibold mb-4">Ajouter un chapitre</h2>
          <div class="flex gap-2">
            <input v-model="newModuleTitle" placeholder="Ex : Chapitre 1 : Introduction et objectifs" class="input" @keyup.enter="addModule" />
            <button @click="addModule" class="btn btn-primary shrink-0">Ajouter</button>
          </div>
        </div>

        <div v-for="mod in course.modules" :key="mod.id" class="card mb-6">
          <div class="flex justify-between items-center mb-3">
            <h3 class="font-semibold text-primary-900">📑 {{ mod.title }}</h3>
            <button @click="deleteModule(mod.id)" class="text-red-600 hover:text-red-800 text-xs font-medium transition">
              🗑️ Supprimer le chapitre
            </button>
          </div>

          <ul class="mb-4 divide-y divide-slate-100">
            <li v-for="l in mod.lessons" :key="l.id" class="py-2 text-sm flex justify-between items-center">
              <span class="flex items-center gap-2">
                <span>📄 {{ l.title }}</span>
                <button @click="startEditLesson(l, mod.id)" class="text-blue-600 hover:text-blue-800 text-xs font-semibold" title="Modifier la leçon">✏️ Modifier</button>
              </span>
              <button @click="deleteLesson(l.id, mod.id)" class="text-red-600 hover:text-red-800 transition ml-2" title="Supprimer la leçon">
                🗑️
              </button>
            </li>
            <li v-for="q in mod.quizzes" :key="'q'+q.id" class="py-2 text-sm flex justify-between items-center">
              <span class="flex items-center gap-2 flex-wrap">
                <span>{{ q.is_exam ? '🛡️' : '📝' }} {{ q.title }}</span>
                <span v-if="q.is_exam" class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-rose-100 text-rose-700">Examen surveillé</span>
                <span v-else class="text-xs text-slate-400">(quiz)</span>
                <button @click="startEditQuiz(q, mod.id)" class="text-blue-600 hover:text-blue-800 text-xs font-semibold" title="Modifier">✏️ Modifier</button>
              </span>
              <button @click="deleteQuiz(q.id, mod.id)" class="text-red-600 hover:text-red-800 transition ml-2" title="Supprimer">
                🗑️
              </button>
            </li>
          </ul>

          <!-- Formulaire leçon -->
          <div class="bg-slate-50 rounded-lg p-4 mb-3 space-y-2">
            <p class="text-xs font-semibold text-slate-500 mb-1">
              {{ editingLessonId ? 'Modifier la leçon' : 'Nouvelle leçon' }}
            </p>
            <input
              v-model="(newLesson[mod.id] = newLesson[mod.id] || { title: '', content: '', video_url: '', pdf_path: '' }).title"
              placeholder="Titre de la leçon"
              class="input"
            />
            <textarea
              v-model="newLesson[mod.id].content"
              placeholder="Contenu de la leçon"
              rows="2"
              class="input"
            ></textarea>
            <input
              v-model="newLesson[mod.id].video_url"
              placeholder="URL de la vidéo de cours (optionnel)"
              class="input text-xs"
            />
            <div class="p-2 border border-slate-200 bg-white rounded-lg">
              <label class="text-[11px] font-semibold text-slate-500 block mb-1">Document PDF d'accompagnement (optionnel)</label>
              <input
                type="file"
                accept=".pdf"
                @change="(e) => newLesson[mod.id].pdfFile = e.target.files[0]"
                class="block w-full text-xs text-slate-500 file:mr-4 file:py-1 file:px-2 file:rounded file:border-0 file:text-[11px] file:font-semibold file:bg-primary-50 file:text-primary-700 hover:file:bg-primary-100"
              />
              <p v-if="newLesson[mod.id].pdf_path" class="text-[10px] text-emerald-600 font-semibold mt-1">
                📂 Un fichier PDF est déjà associé. <a :href="newLesson[mod.id].pdf_path" target="_blank" class="underline">Voir le fichier actuel</a>
              </p>
            </div>
            <div class="flex gap-2 pt-1">
              <button @click="saveLesson(mod.id)" class="btn btn-outline text-xs">
                {{ editingLessonId ? 'Enregistrer les modifications' : '+ Ajouter la leçon' }}
              </button>
              <button v-if="editingLessonId" @click="cancelEditLesson(mod.id)" class="btn btn-outline text-xs">Annuler</button>
            </div>
          </div>

          <!-- Formulaire quiz / examen surveillé -->
          <div v-if="!showQuizForm[mod.id]">
            <button @click="initQuizBuilder(mod.id)" class="btn btn-outline text-sm">+ Ajouter un quiz / examen surveillé</button>
          </div>

          <div v-else class="bg-accent-400/5 rounded-lg p-4 space-y-4 border border-slate-200">
            <input v-model="quizBuilder[mod.id].title" placeholder="Titre du quiz ou examen" class="input" />
            <textarea v-model="quizBuilder[mod.id].description" placeholder="Consignes et description" rows="2" class="input"></textarea>

            <div class="grid sm:grid-cols-3 gap-3">
              <div>
                <label class="text-xs font-semibold text-slate-600">Score minimum (%)</label>
                <input v-model.number="quizBuilder[mod.id].passing_score" type="number" class="input mt-1" />
              </div>
              <div>
                <label class="text-xs font-semibold text-slate-600">Durée serveur (min)</label>
                <input v-model.number="quizBuilder[mod.id].time_limit_minutes" type="number" min="1" class="input mt-1" />
              </div>
              <div>
                <label class="text-xs font-semibold text-slate-600">Sorties max</label>
                <input v-model.number="quizBuilder[mod.id].max_tab_switches" type="number" min="1" max="10" class="input mt-1" />
              </div>
            </div>

            <div class="flex flex-wrap gap-4 bg-white p-3 rounded-lg border border-slate-200 text-xs">
              <label class="flex items-center gap-2 font-semibold text-rose-700 cursor-pointer">
                <input type="checkbox" v-model="quizBuilder[mod.id].is_exam" />
                🛡️ Mode Examen surveillé (plein écran, 3 avertissements, chrono serveur)
              </label>
              <label v-if="quizBuilder[mod.id].is_exam" class="flex items-center gap-2 font-medium text-slate-700 cursor-pointer">
                <input type="checkbox" v-model="quizBuilder[mod.id].allow_camera_check" />
                📷 Aperçu caméra local optionnel (Loi 2008-12)
              </label>
            </div>

            <div v-for="(q, qi) in quizBuilder[mod.id].questions" :key="qi" class="border border-slate-200 bg-white rounded-lg p-3 space-y-2">
              <div class="flex flex-wrap items-center gap-2">
                <select v-model="q.type" class="input w-auto text-xs">
                  <option value="mcq">QCM (correction auto)</option>
                  <option value="open">Question ouverte (correction prof)</option>
                </select>
                <input v-model.number="q.points" type="number" min="1" class="input w-24 text-xs" placeholder="Points" />
                <button type="button" @click="quizBuilder[mod.id].questions.splice(qi, 1)" class="ml-auto text-xs text-red-600 hover:underline">Supprimer</button>
              </div>
              <input v-model="q.question_text" placeholder="Intitulé de la question" class="input" />

              <template v-if="q.type !== 'open'">
                <div v-for="(a, ai) in q.answers" :key="ai" class="flex items-center gap-2 mb-1">
                  <input type="radio" :name="'correct-'+mod.id+'-'+qi" :checked="a.is_correct" @change="q.answers.forEach((x,idx)=>x.is_correct = idx===ai)" />
                  <input v-model="a.answer_text" placeholder="Texte de la réponse" class="input" />
                </div>
                <button type="button" @click="addAnswer(mod.id, qi)" class="text-xs text-primary-700">+ Ajouter une réponse</button>
              </template>
              <p v-else class="text-[11px] text-purple-700 bg-purple-50 border border-purple-100 rounded p-2">
                ✍️ Cette question ouverte sera corrigée manuellement depuis votre tableau de bord formateur.
              </p>
            </div>

            <div class="flex flex-wrap gap-2">
              <button type="button" @click="addQuestion(mod.id, 'mcq')" class="btn btn-outline text-xs">+ Question QCM</button>
              <button type="button" @click="addQuestion(mod.id, 'open')" class="btn btn-outline text-xs border-purple-200 text-purple-700">+ Question ouverte</button>
            </div>
            <div class="flex gap-2">
              <button @click="saveQuiz(mod.id)" class="btn btn-primary text-sm">
                {{ editingQuizId[mod.id] ? 'Enregistrer les modifications' : 'Enregistrer' }}
              </button>
              <button @click="cancelEditQuiz(mod.id)" class="btn btn-outline text-sm">Annuler</button>
            </div>
          </div>
        </div>
      </template>
    </template>
  </div>
</template>
