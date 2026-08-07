<script setup>
import { ref, onMounted, onUnmounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const course = ref(null)
const loading = ref(true)
let jitsiAPI = null

async function load() {
  loading.value = true
  const { data } = await api.get(`/courses/${route.params.id}`)
  course.value = data
  loading.value = false

  // Charger Jitsi Meet API dynamiquement
  const script = document.createElement('script')
  script.src = 'https://meet.jit.si/external_api.js'
  script.async = true
  script.onload = () => {
    const domain = 'meet.jit.si'
    // Créer un nom de room unique à partir du slug ou id
    const roomName = `isi-suptech-live-${course.value.id}-${course.value.slug}`
    const options = {
      roomName: roomName,
      width: '100%',
      height: '100%',
      parentNode: document.querySelector('#jitsi-container'),
      userInfo: {
        displayName: auth.user?.name || 'Utilisateur ISI',
        email: auth.user?.email || ''
      },
      configOverwrite: {
        startWithAudioMuted: true,
        startWithVideoMuted: true,
        disableDeepLinking: true,
      },
      interfaceConfigOverwrite: {
        SHOW_JITSI_WATERMARK: false,
        SHOW_BRAND_WATERMARK: false,
        SHOW_WATERMARK_FOR_GUESTS: false,
      }
    }
    jitsiAPI = new window.JitsiMeetExternalAPI(domain, options)
  }
  document.body.appendChild(script)
}

function leave() {
  if (jitsiAPI) {
    jitsiAPI.dispose()
  }
  router.push({ name: 'course-detail', params: { id: course.value.id } })
}

onMounted(load)
onUnmounted(() => {
  if (jitsiAPI) {
    jitsiAPI.dispose()
  }
})
</script>

<template>
  <div class="h-screen flex flex-col bg-slate-950 text-white">
    <!-- En-tête de visioconférence -->
    <header class="h-16 px-6 bg-slate-900 border-b border-slate-800 flex items-center justify-between shadow-md">
      <div class="flex items-center gap-3">
        <img src="/logo-isi.png" class="h-8 object-contain" alt="ISI Logo" />
        <div class="border-l border-slate-700 pl-3">
          <p class="text-xs text-rose-500 font-extrabold uppercase flex items-center gap-1.5">
            <span class="h-2 w-2 bg-rose-500 rounded-full animate-ping"></span> Live Classroom
          </p>
          <h1 class="text-sm font-bold text-slate-100 truncate max-w-md" v-if="course">
            {{ course.title }}
          </h1>
        </div>
      </div>
      
      <div class="flex items-center gap-3">
        <span class="text-xs text-slate-400 hidden sm:inline">Connecté : <strong>{{ auth.user?.name }}</strong></span>
        <button @click="leave" class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white rounded-xl font-bold text-xs transition shadow-md shadow-red-950/20">
          ❌ Quitter la classe
        </button>
      </div>
    </header>

    <!-- Zone principale Jitsi Meet -->
    <main class="flex-1 bg-slate-950 relative">
      <div v-if="loading" class="absolute inset-0 flex items-center justify-center bg-slate-950/90 text-slate-400 z-10">
        <div class="text-center">
          <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-primary-500 mx-auto"></div>
          <p class="mt-4 text-xs font-semibold">Connexion au serveur Jitsi Meet...</p>
        </div>
      </div>
      <div id="jitsi-container" class="w-full h-full"></div>
    </main>
  </div>
</template>
