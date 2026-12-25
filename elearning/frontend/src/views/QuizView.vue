<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue'
import { useRoute } from 'vue-router'
import api from '../services/api'
import { useToastStore } from '../stores/toast'

const route = useRoute()
const toast = useToastStore()

const quiz = ref(null)
const answers = ref({})
const openAnswers = ref({})
const loading = ref(true)
const submitting = ref(false)
const result = ref(null)

// État examen surveillé
const examStarted = ref(false)
const starting = ref(false)
const attemptId = ref(null)
const remainingSeconds = ref(0)
const tabSwitchCount = ref(0)
const maxTabSwitches = ref(3)
const strikeModal = ref(null) // { level: 'warning'|'final_warning'|'auto_submit', message }
const cameraConsent = ref(false)
const cameraActive = ref(false)
const cameraError = ref('')
const videoRef = ref(null)

let timerInterval = null
let mediaStream = null
let lastSwitchAt = 0

const formattedTime = computed(() => {
  const sec = Math.max(0, remainingSeconds.value)
  const m = Math.floor(sec / 60).toString().padStart(2, '0')
  const s = (sec % 60).toString().padStart(2, '0')
  return `${m}:${s}`
})

const isLowTime = computed(() => remainingSeconds.value > 0 && remainingSeconds.value <= 120)
const isCriticalTime = computed(() => remainingSeconds.value > 0 && remainingSeconds.value <= 30)

async function load() {
  loading.value = true
  try {
    const { data } = await api.get(`/quizzes/${route.params.id}`)
    quiz.value = data
    maxTabSwitches.value = data.max_tab_switches || 3

    // Reprendre une tentative d'examen en cours si elle existe
    if (data.is_exam && data.active_attempt) {
      attemptId.value = data.active_attempt.id
      tabSwitchCount.value = data.active_attempt.tab_switch_count || 0
      remainingSeconds.value = data.active_attempt.remaining_seconds ?? (data.time_limit_minutes || 15) * 60
      examStarted.value = true
      attachExamGuards()
      startCountdown()
    }
  } catch (e) {
    toast.error("Impossible de charger l'évaluation.")
  } finally {
    loading.value = false
  }
}

async function startCameraPreview() {
  cameraError.value = ''
  try {
    if (!navigator.mediaDevices?.getUserMedia) {
      cameraError.value = 'Caméra non prise en charge sur ce navigateur.'
      return
    }
    mediaStream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false })
    cameraActive.value = true
    setTimeout(() => {
      if (videoRef.value && mediaStream) {
        videoRef.value.srcObject = mediaStream
      }
    }, 50)
  } catch (err) {
    cameraActive.value = false
    cameraError.value = "Accès caméra refusé ou indisponible (vous pouvez tout de même passer l'examen)."
  }
}

function stopCameraPreview() {
  if (mediaStream) {
    mediaStream.getTracks().forEach((t) => t.stop())
    mediaStream = null
  }
  cameraActive.value = false
}

async function enterFullscreen() {
  try {
    if (document.documentElement.requestFullscreen && !document.fullscreenElement) {
      await document.documentElement.requestFullscreen()
    }
  } catch (e) {
    // Certains navigateurs mobiles bloquent requestFullscreen : on continue sans crasher
  }
}

async function exitFullscreen() {
  try {
    if (document.fullscreenElement && document.exitFullscreen) {
      await document.exitFullscreen()
    }
  } catch (e) {
    // ignore
  }
}

async function startExam() {
  starting.value = true
  try {
    const { data } = await api.post(`/quizzes/${quiz.value.id}/start`, {
      camera_consented: cameraConsent.value,
    })

    attemptId.value = data.attempt.id
    tabSwitchCount.value = data.attempt.tab_switch_count || 0
    maxTabSwitches.value = data.max_tab_switches || 3
    remainingSeconds.value = data.remaining_seconds ?? (quiz.value.time_limit_minutes || 15) * 60
    examStarted.value = true

    await enterFullscreen()
    if (cameraConsent.value && quiz.value.allow_camera_check) {
      await startCameraPreview()
    }

    attachExamGuards()
    startCountdown()
  } catch (e) {
    toast.error(e.response?.data?.message || "Impossible de démarrer l'examen.")
  } finally {
    starting.value = false
  }
}

function startCountdown() {
  clearInterval(timerInterval)
  timerInterval = setInterval(() => {
    if (remainingSeconds.value <= 1) {
      remainingSeconds.value = 0
      clearInterval(timerInterval)
      if (!result.value && !submitting.value) {
        toast.info('Temps écoulé ! Votre copie est envoyée automatiquement.')
        submit(true)
      }
      return
    }
    remainingSeconds.value--
  }, 1000)
}

async function handleFocusLoss() {
  if (!examStarted.value || result.value || submitting.value || !attemptId.value) return

  // Éviter le double comptage (visibilitychange + blur déclenchés simultanément)
  const now = Date.now()
  if (now - lastSwitchAt < 1800) return
  lastSwitchAt = now

  try {
    const { data } = await api.post(`/quiz-attempts/${attemptId.value}/tab-switch`)
    tabSwitchCount.value = data.tab_switch_count

    if (data.action === 'auto_submit') {
      strikeModal.value = { level: 'auto_submit', message: data.message }
      await submit(true)
    } else if (data.action === 'final_warning') {
      strikeModal.value = { level: 'final_warning', message: data.message }
    } else if (data.action === 'warning') {
      strikeModal.value = { level: 'warning', message: data.message }
    }
  } catch (e) {
    // ignore network glitch
  }
}

function onVisibilityChange() {
  if (document.hidden) {
    handleFocusLoss()
  }
}

function onWindowBlur() {
  handleFocusLoss()
}

function attachExamGuards() {
  document.addEventListener('visibilitychange', onVisibilityChange)
  window.addEventListener('blur', onWindowBlur)
}

function detachExamGuards() {
  document.removeEventListener('visibilitychange', onVisibilityChange)
  window.removeEventListener('blur', onWindowBlur)
}

async function submit(autoSubmitted = false) {
  if (submitting.value || result.value) return
  submitting.value = true
  clearInterval(timerInterval)
  detachExamGuards()

  try {
    const { data } = await api.post(`/quizzes/${quiz.value.id}/submit`, {
      attempt_id: attemptId.value,
      answers: answers.value,
      open_answers: openAnswers.value,
      auto_submitted: autoSubmitted === true,
    })
    result.value = data
    examStarted.value = false
    strikeModal.value = null
  } catch (e) {
    toast.error(e.response?.data?.message || 'Erreur lors de la soumission.')
  } finally {
    stopCameraPreview()
    await exitFullscreen()
    submitting.value = false
  }
}

onMounted(load)

onBeforeUnmount(() => {
  clearInterval(timerInterval)
  detachExamGuards()
  stopCameraPreview()
})
</script>

<template>
  <div v-if="loading" class="max-w-3xl mx-auto px-4 py-10 text-slate-400">Chargement...</div>

  <!-- Résultat final -->
  <div v-else-if="result" class="max-w-2xl mx-auto px-4 py-14 text-center">
    <div class="card border border-slate-100 p-8">
      <div class="text-5xl mb-4">
        {{ result.review_status === 'pending_review' ? '🕒' : (result.passed ? '🎉' : '💪') }}
      </div>

      <span
        v-if="result.review_status === 'pending_review'"
        class="inline-block px-3 py-1 rounded-full text-xs font-bold uppercase tracking-wide bg-amber-100 text-amber-800 mb-3"
      >
        Copie marquée « à vérifier »
      </span>

      <h1 class="text-2xl font-display font-bold text-primary-900">
        <template v-if="result.review_status === 'pending_review'">
          Copie envoyée pour vérification
        </template>
        <template v-else>
          {{ result.passed ? 'Quiz réussi !' : 'Quiz terminé' }}
        </template>
      </h1>

      <div v-if="result.review_status === 'pending_review'" class="text-sm text-slate-600 mt-4 space-y-3 text-left bg-amber-50/60 border border-amber-200 rounded-xl p-4">
        <p>
          <strong>Score provisoire (QCM auto-corrigés) :</strong> {{ result.score_percent }}%
        </p>
        <p v-if="result.flagged_for_strikes" class="text-amber-800">
          ⚠️ <strong>Sorties d'onglet détectées :</strong> {{ result.tab_switch_count }} / {{ maxTabSwitches }}. Conformément à la politique graduée, <strong>aucun 0 automatique</strong> n'a été attribué : votre enseignant vérifiera la copie avant de statuer.
        </p>
        <p v-if="result.has_open_questions" class="text-slate-700">
          ✍️ Cet examen contient des <strong>questions ouvertes</strong> qui seront corrigées manuellement par votre enseignant.
        </p>
        <p v-if="result.expired_on_server" class="text-rose-700">
          ⏱️ Le temps imparti (géré côté serveur) étant écoulé, votre copie a été clôturée automatiquement.
        </p>
      </div>

      <template v-else>
        <p class="text-slate-500 mt-2">Votre score : <strong>{{ result.score_percent }}%</strong></p>
        <p v-if="!result.passed" class="text-sm text-slate-400 mt-2">
          N'hésitez pas à revoir la leçon et retenter le quiz pour vous améliorer.
        </p>
      </template>

      <RouterLink :to="{ name: 'course-detail', params: { id: quiz.module.course_id } }" class="btn btn-primary mt-6">
        Retour au cours
      </RouterLink>
    </div>
  </div>

  <!-- Écran de briefing avant examen surveillé -->
  <div v-else-if="quiz && quiz.is_exam && !examStarted" class="max-w-2xl mx-auto px-4 py-10">
    <div class="card border border-rose-200 p-8 space-y-5">
      <div class="flex items-center gap-3">
        <span class="text-3xl bg-rose-50 border border-rose-200 p-2.5 rounded-2xl">🛡️</span>
        <div>
          <span class="text-[10px] font-bold uppercase tracking-wider text-rose-600">Examen surveillé</span>
          <h1 class="text-2xl font-display font-bold text-primary-900">{{ quiz.title }}</h1>
        </div>
      </div>

      <p class="text-sm text-slate-600">{{ quiz.description }}</p>

      <div class="grid sm:grid-cols-3 gap-3 text-center text-xs">
        <div class="bg-slate-50 border border-slate-200 rounded-xl p-3">
          <p class="text-lg font-bold text-primary-900">⏱️ {{ quiz.time_limit_minutes || 15 }} min</p>
          <p class="text-slate-500">Chrono côté serveur</p>
        </div>
        <div class="bg-slate-50 border border-slate-200 rounded-xl p-3">
          <p class="text-lg font-bold text-primary-900">{{ quiz.questions.length }}</p>
          <p class="text-slate-500">Question{{ quiz.questions.length > 1 ? 's' : '' }}</p>
        </div>
        <div class="bg-slate-50 border border-slate-200 rounded-xl p-3">
          <p class="text-lg font-bold text-rose-600">{{ maxTabSwitches }} sorties max</p>
          <p class="text-slate-500">Avertissements gradués</p>
        </div>
      </div>

      <!-- Règles graduées -->
      <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-xs text-amber-900 space-y-1.5">
        <p class="font-bold">Règles de surveillance bienveillante (pas de 0 automatique) :</p>
        <p>• <strong>Mode plein écran</strong> activé au démarrage de l'épreuve.</p>
        <p>• <strong>1re sortie d'onglet</strong> : avertissement.</p>
        <p>• <strong>2e sortie d'onglet</strong> : dernier avertissement.</p>
        <p>• <strong>3e sortie d'onglet</strong> : copie envoyée automatiquement et marquée <strong>« à vérifier »</strong> (l'enseignant décide de la note).</p>
        <p>• <strong>Limites connues :</strong> le navigateur ne bloque pas l'ordinateur et ne peut pas détecter un second appareil.</p>
      </div>

      <!-- Consentement caméra optionnel (Loi 2008-12 Sénégal) -->
      <label
        v-if="quiz.allow_camera_check"
        class="flex items-start gap-3 p-4 rounded-xl border border-primary-100 bg-primary-50/40 cursor-pointer text-xs text-slate-700"
      >
        <input type="checkbox" v-model="cameraConsent" class="mt-0.5" />
        <span>
          <strong class="text-primary-900">Activer l'aperçu caméra local (optionnel) — Conformité Loi n° 2008-12 (Sénégal)</strong><br />
          En cochant cette case, je consens à afficher ma caméra localement pendant l'épreuve.
          <strong>Aucune vidéo ni aucun son n'est enregistré, stocké ou transmis au serveur.</strong>
        </span>
      </label>

      <div class="flex flex-wrap gap-3 pt-2">
        <button @click="startExam" :disabled="starting" class="btn bg-rose-600 hover:bg-rose-700 text-white border-0 px-6 py-2.5 rounded-xl font-bold shadow">
          {{ starting ? 'Démarrage...' : "🚀 Démarrer l'examen surveillé" }}
        </button>
        <RouterLink :to="{ name: 'course-detail', params: { id: quiz.module.course_id } }" class="btn btn-outline py-2.5 px-5 rounded-xl">
          Annuler
        </RouterLink>
      </div>
    </div>
  </div>

  <!-- Épreuve en cours (quiz normal OU examen surveillé) -->
  <div v-else-if="quiz" class="max-w-3xl mx-auto px-4 py-8">
    <!-- Barre de surveillance sticky (uniquement examen surveillé) -->
    <div
      v-if="quiz.is_exam"
      class="sticky top-16 z-30 mb-6 bg-slate-900 text-white rounded-2xl p-3.5 shadow-lg flex flex-wrap items-center justify-between gap-3"
    >
      <div class="flex items-center gap-3">
        <span class="px-2.5 py-1 rounded-lg text-xs font-bold bg-rose-600">🛡️ EXAMEN SURVEILLÉ</span>
        <span
          class="font-mono text-sm font-bold px-3 py-1 rounded-lg"
          :class="isCriticalTime ? 'bg-red-600 animate-pulse' : (isLowTime ? 'bg-amber-500 text-slate-950' : 'bg-slate-800')"
        >
          ⏱️ {{ formattedTime }}
        </span>
      </div>
      <div class="flex items-center gap-3 text-xs">
        <span
          class="px-2.5 py-1 rounded-lg font-bold"
          :class="tabSwitchCount === 0 ? 'bg-emerald-600/30 text-emerald-200' : (tabSwitchCount >= maxTabSwitches - 1 ? 'bg-red-600 text-white' : 'bg-amber-500 text-slate-950')"
        >
          Sorties : {{ tabSwitchCount }} / {{ maxTabSwitches }}
        </span>
        <button type="button" @click="enterFullscreen" class="px-2.5 py-1 bg-slate-700 hover:bg-slate-600 rounded-lg font-semibold transition">
          ⛶ Plein écran
        </button>
      </div>
    </div>

    <div v-if="cameraError" class="mb-4 text-xs text-amber-800 bg-amber-50 border border-amber-200 rounded-xl p-3">
      📷 {{ cameraError }}
    </div>

    <h1 class="text-2xl font-display font-bold text-primary-900 mb-2">{{ quiz.title }}</h1>
    <p class="text-slate-500 mb-8">{{ quiz.description }}</p>

    <form @submit.prevent="submit(false)" class="space-y-6">
      <div v-for="(question, i) in quiz.questions" :key="question.id" class="card">
        <div class="flex items-start justify-between gap-2 mb-3">
          <p class="font-medium">{{ i + 1 }}. {{ question.question_text }}</p>
          <span class="text-[10px] font-bold px-2 py-0.5 rounded-full shrink-0" :class="question.type === 'open' ? 'bg-purple-100 text-purple-700' : 'bg-slate-100 text-slate-600'">
            {{ question.type === 'open' ? 'Question ouverte' : 'QCM' }} · {{ question.points }} pt{{ question.points > 1 ? 's' : '' }}
          </span>
        </div>

        <!-- Question ouverte -->
        <div v-if="question.type === 'open'">
          <textarea
            v-model="openAnswers[question.id]"
            rows="4"
            class="input bg-slate-50 focus:bg-white text-sm"
            placeholder="Rédigez votre réponse ici (sera corrigée par votre enseignant)..."
          ></textarea>
        </div>

        <!-- QCM -->
        <div v-else class="space-y-2">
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

      <button :disabled="submitting" class="btn btn-primary w-full py-3">
        {{ submitting ? 'Envoi et correction en cours...' : (quiz.is_exam ? "Remettre ma copie d'examen" : 'Soumettre mes réponses') }}
      </button>
    </form>

    <!-- Widget aperçu caméra local (non enregistré) -->
    <div
      v-if="quiz.is_exam && cameraActive"
      class="fixed bottom-4 right-4 z-40 w-40 rounded-2xl overflow-hidden shadow-2xl border-2 border-slate-800 bg-black"
    >
      <video ref="videoRef" autoplay playsinline muted class="w-full h-28 object-cover"></video>
      <div class="bg-slate-900 text-white text-[9px] font-semibold text-center py-1 px-2">
        ● Aperçu local · Non enregistré
      </div>
    </div>

    <!-- Modal d'avertissement gradué -->
    <div
      v-if="strikeModal"
      class="fixed inset-0 bg-slate-900/70 backdrop-blur-sm z-50 flex items-center justify-center p-4"
    >
      <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full p-6 border-2" :class="strikeModal.level === 'warning' ? 'border-amber-400' : 'border-rose-500'">
        <div class="text-3xl mb-2">{{ strikeModal.level === 'warning' ? '⚠️' : '🚨' }}</div>
        <h3 class="font-bold text-lg text-slate-900 mb-2">
          {{ strikeModal.level === 'final_warning' ? 'Dernier avertissement !' : 'Sortie d\'onglet détectée' }}
        </h3>
        <p class="text-sm text-slate-600 mb-5">{{ strikeModal.message }}</p>
        <button
          @click="strikeModal = null; enterFullscreen()"
          class="btn btn-primary w-full"
        >
          J'ai compris, revenir à l'examen
        </button>
      </div>
    </div>
  </div>
</template>
