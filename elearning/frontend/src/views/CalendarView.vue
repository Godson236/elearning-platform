<script setup>
import { ref, onMounted } from 'vue'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'
import { useToastStore } from '../stores/toast'
import FullCalendar from '@fullcalendar/vue3'
import dayGridPlugin from '@fullcalendar/daygrid'
import interactionPlugin from '@fullcalendar/interaction'

const auth = useAuthStore()
const toast = useToastStore()

const events = ref([])
const upcomingEvents = ref([])
const loading = ref(true)

// Modals
const showDetailModal = ref(false)
const showEditModal = ref(false)
const selectedEvent = ref(null)

// Formulaire
const isEditing = ref(false)
const eventForm = ref({
  id: null,
  title: '',
  description: '',
  type: 'course',
  start_date: '',
  end_date: '',
  start_time: '',
  end_time: '',
  location: '',
  meeting_link: '',
  filiere: '',
  niveau: '',
})

// Options de FullCalendar
const calendarOptions = ref({
  plugins: [dayGridPlugin, interactionPlugin],
  initialView: 'dayGridMonth',
  locale: 'fr',
  firstDay: 1,
  headerToolbar: {
    left: 'prev,next today',
    center: 'title',
    right: 'dayGridMonth,dayGridWeek'
  },
  buttonText: {
    today: "Aujourd'hui",
    month: 'Mois',
    week: 'Semaine'
  },
  events: [],
  eventClick: handleEventClick,
  dateClick: handleDateClick,
  height: 'auto',
})

// Palette de couleurs par type
const typeColors = {
  course: { bg: '#3b82f6', text: '#ffffff', label: 'Cours' },
  assignment: { bg: '#10b981', text: '#ffffff', label: 'Devoir' },
  exam: { bg: '#ef4444', text: '#ffffff', label: 'Examen' },
  defense: { bg: '#f59e0b', text: '#ffffff', label: 'Soutenance' },
  meeting: { bg: '#8b5cf6', text: '#ffffff', label: 'Réunion' },
  holiday: { bg: '#1f2937', text: '#ffffff', label: 'Vacances' },
  quiz: { bg: '#a16207', text: '#ffffff', label: 'Quiz' },
}

async function loadEvents() {
  loading.value = true
  try {
    const { data } = await api.get('/events')
    events.value = data
    
    // Formater pour FullCalendar
    calendarOptions.value.events = data.map(e => {
      const colors = typeColors[e.type] || { bg: '#64748b', text: '#ffffff' }
      return {
        id: e.id,
        title: e.title,
        start: e.start_time ? `${e.start_date}T${e.start_time}` : e.start_date,
        end: e.end_date ? (e.end_time ? `${e.end_date}T${e.end_time}` : e.end_date) : null,
        backgroundColor: colors.bg,
        borderColor: colors.bg,
        textColor: colors.text,
        extendedProps: { ...e }
      }
    })

    // Calculer les événements à venir (date >= aujourd'hui)
    const todayStr = new Date().toISOString().split('T')[0]
    upcomingEvents.value = data
      .filter(e => e.start_date >= todayStr)
      .slice(0, 5)
  } catch (e) {
    toast.error("Erreur lors du chargement du calendrier.")
  } finally {
    loading.value = false
  }
}

function handleEventClick(info) {
  selectedEvent.value = info.event.extendedProps
  showDetailModal.value = true
}

function handleDateClick(info) {
  // Seuls les admins et formateurs peuvent ajouter
  if (auth.user?.role !== 'admin' && auth.user?.role !== 'formateur') return
  
  isEditing.value = false
  eventForm.value = {
    id: null,
    title: '',
    description: '',
    type: 'course',
    start_date: info.dateStr,
    end_date: info.dateStr,
    start_time: '08:00',
    end_time: '10:00',
    location: '',
    meeting_link: '',
    filiere: auth.user?.role === 'formateur' ? 'Informatique' : '',
    niveau: auth.user?.role === 'formateur' ? 'L3' : '',
  }
  showEditModal.value = true
}

function openCreateModal() {
  isEditing.value = false
  const todayStr = new Date().toISOString().split('T')[0]
  eventForm.value = {
    id: null,
    title: '',
    description: '',
    type: 'course',
    start_date: todayStr,
    end_date: todayStr,
    start_time: '08:00',
    end_time: '10:00',
    location: '',
    meeting_link: '',
    filiere: '',
    niveau: '',
  }
  showEditModal.value = true
}

function openEditFromDetail() {
  isEditing.value = true
  eventForm.value = { ...selectedEvent.value }
  showDetailModal.value = false
  showEditModal.value = true
}

async function saveEvent() {
  try {
    if (isEditing.value) {
      await api.put(`/events/${eventForm.value.id}`, eventForm.value)
      toast.success("Événement mis à jour.")
    } else {
      await api.post('/events', eventForm.value)
      toast.success("Nouvel événement créé.")
    }
    showEditModal.value = false
    await loadEvents()
  } catch (e) {
    toast.error(e.response?.data?.message || "Erreur lors de l'enregistrement.")
  }
}

async function deleteEvent() {
  if (!confirm("Voulez-vous vraiment supprimer cet événement ?")) return
  try {
    await api.delete(`/events/${selectedEvent.value.id}`)
    toast.success("Événement supprimé.")
    showDetailModal.value = false
    await loadEvents()
  } catch (e) {
    toast.error("Erreur lors de la suppression.")
  }
}

onMounted(loadEvents)
</script>

<template>
  <div class="max-w-7xl mx-auto px-4 py-8">
    <div class="flex items-center justify-between mb-8">
      <div>
        <h1 class="text-3xl font-display font-bold text-primary-900">Calendrier Académique</h1>
        <p class="text-sm text-slate-500 mt-1">Consultez l'agenda, les cours en direct, examens et devoirs de l'institut.</p>
      </div>
      
      <button 
        v-if="auth.user?.role === 'admin' || auth.user?.role === 'formateur'"
        @click="openCreateModal" 
        class="btn btn-primary flex items-center gap-2"
      >
        <span>➕</span> Nouvel Événement
      </button>
    </div>

    <div class="grid lg:grid-cols-4 gap-8">
      <!-- Colonne Calendrier principal -->
      <div class="lg:col-span-3 card p-6 bg-white border border-slate-100 shadow-sm rounded-2xl">
        <div v-if="loading" class="py-12 text-center text-slate-400">
          <div class="animate-spin rounded-full h-10 w-10 border-b-2 border-primary-600 mx-auto mb-4"></div>
          Chargement du calendrier...
        </div>
        <FullCalendar v-else :options="calendarOptions" />
      </div>

      <!-- Colonne Latérale: Légendes & Prochains Événements -->
      <div class="space-y-6">
        <!-- Légende -->
        <div class="card p-4 bg-slate-50 border border-slate-100 rounded-xl">
          <h3 class="font-bold text-xs uppercase tracking-wider text-slate-600 mb-3">Légende</h3>
          <div class="space-y-2">
            <div v-for="(color, type) in typeColors" :key="type" class="flex items-center gap-2.5 text-xs text-slate-600 font-medium">
              <span class="inline-block w-3.5 h-3.5 rounded" :style="{ backgroundColor: color.bg }"></span>
              {{ color.label }}
            </div>
          </div>
        </div>

        <!-- Événements à venir -->
        <div class="card p-4 bg-white border border-slate-100 shadow-sm rounded-xl">
          <h3 class="font-bold text-xs uppercase tracking-wider text-slate-600 mb-4 flex items-center gap-2">
            <span>📅</span> Événements à venir
          </h3>
          
          <p v-if="upcomingEvents.length === 0" class="text-xs text-slate-400 text-center py-6">
            Aucun événement important de prévu.
          </p>

          <ul v-else class="space-y-3">
            <li 
              v-for="e in upcomingEvents" 
              :key="e.id" 
              class="p-3 bg-slate-50 hover:bg-slate-100/70 border border-slate-100 rounded-lg cursor-pointer transition"
              @click="selectedEvent = e; showDetailModal = true"
            >
              <div class="flex items-center justify-between mb-1">
                <span class="text-[9px] font-extrabold uppercase px-1.5 py-0.5 rounded" :style="{
                  backgroundColor: typeColors[e.type]?.bg + '20',
                  color: typeColors[e.type]?.bg
                }">
                  {{ typeColors[e.type]?.label }}
                </span>
                <span class="text-[9px] text-slate-400 font-bold">
                  {{ new Date(e.start_date).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' }) }}
                </span>
              </div>
              <h4 class="text-xs font-bold text-slate-800 leading-snug line-clamp-1">{{ e.title }}</h4>
              <p v-if="e.start_time" class="text-[9px] text-slate-400 font-medium mt-1">🕒 {{ e.start_time.substring(0, 5) }}</p>
            </li>
          </ul>
        </div>
      </div>
    </div>

    <!-- Modal Détails de l'événement -->
    <div v-if="showDetailModal" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
      <div class="bg-white rounded-2xl max-w-md w-full shadow-2xl overflow-hidden border border-slate-100">
        <div class="p-6">
          <div class="flex items-center justify-between mb-4">
            <span class="text-[10px] font-extrabold uppercase px-2 py-0.5 rounded-full" :style="{
              backgroundColor: typeColors[selectedEvent.type]?.bg + '20',
              color: typeColors[selectedEvent.type]?.bg
            }">
              {{ typeColors[selectedEvent.type]?.label }}
            </span>
            <button @click="showDetailModal = false" class="text-slate-400 hover:text-slate-600 text-lg font-bold">×</button>
          </div>

          <h3 class="text-lg font-bold text-slate-800 leading-snug">{{ selectedEvent.title }}</h3>
          <p class="text-xs text-slate-500 mt-2 whitespace-pre-wrap">{{ selectedEvent.description || 'Aucune description fournie.' }}</p>

          <div class="mt-4 space-y-2 border-t border-slate-100 pt-4 text-xs text-slate-600">
            <div class="flex items-center gap-2">
              <span class="font-bold">📅 Date :</span>
              <span>{{ new Date(selectedEvent.start_date).toLocaleDateString('fr-FR', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' }) }}</span>
            </div>
            <div v-if="selectedEvent.start_time" class="flex items-center gap-2">
              <span class="font-bold">🕒 Horaire :</span>
              <span>{{ selectedEvent.start_time.substring(0, 5) }} <span v-if="selectedEvent.end_time">à {{ selectedEvent.end_time.substring(0, 5) }}</span></span>
            </div>
            <div v-if="selectedEvent.location" class="flex items-center gap-2">
              <span class="font-bold">📍 Lieu :</span>
              <span>{{ selectedEvent.location }}</span>
            </div>
            <div v-if="selectedEvent.filiere" class="flex items-center gap-2">
              <span class="font-bold">🎓 Classe :</span>
              <span>{{ selectedEvent.niveau }} {{ selectedEvent.filiere }}</span>
            </div>
            <div class="flex items-center gap-2">
              <span class="font-bold">👤 Organisé par :</span>
              <span>{{ selectedEvent.creator?.name || 'Institut' }}</span>
            </div>
          </div>

          <div class="mt-6 flex items-center justify-between gap-3">
            <div class="flex gap-2">
              <button 
                v-if="auth.user?.role === 'admin' || selectedEvent.created_by === auth.user?.id"
                @click="openEditFromDetail" 
                class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl text-xs font-bold transition"
              >
                ✏️ Modifier
              </button>
              <button 
                v-if="auth.user?.role === 'admin' || selectedEvent.created_by === auth.user?.id"
                @click="deleteEvent" 
                class="px-4 py-2 bg-red-50 hover:bg-red-100 text-red-600 rounded-xl text-xs font-bold transition"
              >
                🗑️ Supprimer
              </button>
            </div>
            
            <a 
              v-if="selectedEvent.meeting_link" 
              :href="selectedEvent.meeting_link" 
              target="_blank" 
              class="px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold shadow-md shadow-rose-600/10 transition"
            >
              🎙️ Rejoindre la visio
            </a>
          </div>
        </div>
      </div>
    </div>

    <!-- Modal d'édition/création d'événement -->
    <div v-if="showEditModal" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 backdrop-blur-xs p-4">
      <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl overflow-hidden border border-slate-100">
        <header class="p-5 border-b border-slate-100 flex items-center justify-between bg-slate-50">
          <h3 class="font-bold text-sm text-slate-800">{{ isEditing ? "Modifier l'événement" : "Nouvel événement académique" }}</h3>
          <button @click="showEditModal = false" class="text-slate-400 hover:text-slate-600 text-lg font-bold">×</button>
        </header>

        <form @submit.prevent="saveEvent" class="p-6 space-y-4 max-h-[75vh] overflow-y-auto">
          <div>
            <label class="text-xs font-bold text-slate-600 block mb-1">Titre de l'événement</label>
            <input v-model="eventForm.title" required class="input" placeholder="Ex: Examen Génie Logiciel" />
          </div>

          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="text-xs font-bold text-slate-600 block mb-1">Type</label>
              <select v-model="eventForm.type" class="input">
                <option value="course">📘 Cours</option>
                <option value="assignment">🟩 Devoir</option>
                <option value="exam">🟥 Examen</option>
                <option value="defense">🟨 Soutenance</option>
                <option value="meeting">🟪 Réunion</option>
                <option value="holiday" :disabled="auth.user?.role !== 'admin'">⬛ Vacances (Admin uniquement)</option>
              </select>
            </div>
            <div>
              <label class="text-xs font-bold text-slate-600 block mb-1">Lieu / Salle</label>
              <input v-model="eventForm.location" class="input" placeholder="Ex: Salle B12 / En ligne" />
            </div>
          </div>

          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="text-xs font-bold text-slate-600 block mb-1">Filière concernée</label>
              <select v-model="eventForm.filiere" class="input">
                <option value="">Tous (Événement global)</option>
                <option value="Informatique">Informatique</option>
                <option value="Réseaux">Réseaux</option>
                <option value="Génie logiciel">Génie logiciel</option>
                <option value="Sécurité">Sécurité</option>
              </select>
            </div>
            <div>
              <label class="text-xs font-bold text-slate-600 block mb-1">Niveau concerné</label>
              <select v-model="eventForm.niveau" class="input">
                <option value="">Tous</option>
                <option value="L1">Licence 1 (L1)</option>
                <option value="L2">Licence 2 (L2)</option>
                <option value="L3">Licence 3 (L3)</option>
                <option value="Master">Master</option>
              </select>
            </div>
          </div>

          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="text-xs font-bold text-slate-600 block mb-1">Date de début</label>
              <input type="date" v-model="eventForm.start_date" required class="input" />
            </div>
            <div>
              <label class="text-xs font-bold text-slate-600 block mb-1">Date de fin (optionnel)</label>
              <input type="date" v-model="eventForm.end_date" class="input" />
            </div>
          </div>

          <div class="grid grid-cols-2 gap-4">
            <div>
              <label class="text-xs font-bold text-slate-600 block mb-1">Heure de début</label>
              <input type="time" v-model="eventForm.start_time" class="input" />
            </div>
            <div>
              <label class="text-xs font-bold text-slate-600 block mb-1">Heure de fin</label>
              <input type="time" v-model="eventForm.end_time" class="input" />
            </div>
          </div>

          <div>
            <label class="text-xs font-bold text-slate-600 block mb-1">Lien de visioconférence (optionnel)</label>
            <input type="url" v-model="eventForm.meeting_link" class="input" placeholder="Ex: https://meet.jit.si/votre-salle" />
          </div>

          <div>
            <label class="text-xs font-bold text-slate-600 block mb-1">Description</label>
            <textarea v-model="eventForm.description" rows="3" class="input" placeholder="Détails importants à l'attention des étudiants..."></textarea>
          </div>

          <footer class="pt-4 border-t border-slate-100 flex items-center justify-end gap-3">
            <button type="button" @click="showEditModal = false" class="px-4 py-2 border border-slate-200 hover:bg-slate-50 text-slate-700 rounded-xl text-xs font-bold transition">
              Annuler
            </button>
            <button type="submit" class="px-4 py-2 bg-primary-700 hover:bg-primary-800 text-white rounded-xl text-xs font-bold transition shadow-md shadow-primary-700/10">
              Enregistrer
            </button>
          </footer>
        </form>
      </div>
    </div>
  </div>
</template>

<style>
/* Style FullCalendar personnalisé */
.fc .fc-toolbar-title {
  font-size: 1.1rem !important;
  font-weight: 700;
  color: #0f172a;
}
.fc .fc-button-primary {
  background-color: #f1f5f9 !important;
  border-color: #e2e8f0 !important;
  color: #334155 !important;
  font-size: 0.75rem !important;
  font-weight: 700 !important;
  text-transform: capitalize !important;
  border-radius: 0.75rem !important;
  padding: 0.4rem 0.8rem !important;
}
.fc .fc-button-primary:hover {
  background-color: #e2e8f0 !important;
  color: #0f172a !important;
}
.fc .fc-button-active {
  background-color: #0f172a !important;
  color: #ffffff !important;
}
.fc .fc-today-button {
  background-color: #e0f2fe !important;
  border-color: #bae6fd !important;
  color: #0369a1 !important;
}
.fc th {
  font-size: 0.7rem !important;
  font-weight: 700 !important;
  text-transform: uppercase !important;
  color: #64748b !important;
  padding: 0.5rem 0 !important;
}
.fc-daygrid-event {
  border-radius: 0.375rem !important;
  padding: 0.1rem 0.25rem !important;
  font-size: 0.7rem !important;
  font-weight: 600 !important;
  box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
}
</style>
