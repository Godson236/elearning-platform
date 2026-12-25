<script setup>
import { ref, computed, onMounted } from 'vue'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'
import BadgeCard from '../components/BadgeCard.vue'
import ProgressBar from '../components/ProgressBar.vue'

const auth = useAuthStore()
const allBadges = ref([])
const myBadges = ref([])
const loading = ref(true)

const progressMap = computed(() => {
  const map = {}
  for (const item of auth.user?.badges_progress || []) {
    map[item.id] = item
  }
  return map
})

async function load() {
  loading.value = true
  const [all, mine] = await Promise.all([
    api.get('/badges'),
    api.get('/my-badges'),
    auth.fetchMe(),
  ])
  allBadges.value = all.data
  myBadges.value = mine.data.map((b) => b.id)
  loading.value = false
}

onMounted(load)
</script>

<template>
  <div class="max-w-5xl mx-auto px-4 py-10">
    <h1 class="text-3xl font-display font-bold text-primary-900 mb-1">Mes badges & Niveaux</h1>
    <p class="text-slate-500 mb-6">Continuez à apprendre régulièrement pour débloquer tous les badges !</p>

    <div v-if="loading" class="text-slate-400">Chargement...</div>

    <template v-else>
      <!-- Résumé Niveau & Série -->
      <div v-if="auth.user?.level" class="grid sm:grid-cols-3 gap-4 mb-8">
        <div class="card border border-primary-100">
          <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Niveau actuel</p>
          <p class="text-xl font-bold text-primary-900 mt-1">{{ auth.user.level.icon }} {{ auth.user.level.name }}</p>
          <ProgressBar :percent="auth.user.level.progress_percent" class="my-2" />
          <p v-if="!auth.user.level.is_max" class="text-xs text-slate-500">
            Encore <strong>{{ auth.user.level.xp_remaining }} XP</strong> vers {{ auth.user.level.next_level_name }}
          </p>
          <p v-else class="text-xs text-emerald-700 font-semibold">Niveau maximum atteint !</p>
        </div>

        <div class="card border border-amber-100">
          <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Série active</p>
          <p class="text-xl font-bold text-primary-900 mt-1">
            🔥 {{ auth.user.streak_days || 0 }} jour{{ (auth.user.streak_days || 0) > 1 ? 's' : '' }} d'affilée
          </p>
          <p class="text-xs text-slate-500 mt-2">
            Chaque journée active rapproche du badge <strong>Régulier</strong> (5 j).
          </p>
        </div>

        <div class="card border border-emerald-100">
          <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Collection</p>
          <p class="text-xl font-bold text-primary-900 mt-1">🏅 {{ myBadges.length }} / {{ allBadges.length }} débloqués</p>
          <p v-if="auth.user?.next_badge" class="text-xs text-slate-500 mt-2">
            Prochain : <strong>{{ auth.user.next_badge.name }}</strong> ({{ auth.user.next_badge.current }} / {{ auth.user.next_badge.target }} {{ auth.user.next_badge.unit }})
          </p>
        </div>
      </div>

      <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-5">
        <BadgeCard
          v-for="b in allBadges"
          :key="b.id"
          :badge="b"
          :earned="myBadges.includes(b.id)"
          :progress="progressMap[b.id] || null"
        />
      </div>
    </template>
  </div>
</template>
