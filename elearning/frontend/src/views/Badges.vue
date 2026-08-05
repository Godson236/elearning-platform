<script setup>
import { ref, onMounted } from 'vue'
import api from '../services/api'
import BadgeCard from '../components/BadgeCard.vue'

const allBadges = ref([])
const myBadges = ref([])
const loading = ref(true)

async function load() {
  loading.value = true
  const [all, mine] = await Promise.all([api.get('/badges'), api.get('/my-badges')])
  allBadges.value = all.data
  myBadges.value = mine.data.map((b) => b.id)
  loading.value = false
}

onMounted(load)
</script>

<template>
  <div class="max-w-5xl mx-auto px-4 py-10">
    <h1 class="text-3xl font-display font-bold text-primary-900 mb-1">Mes badges</h1>
    <p class="text-slate-500 mb-8">Continuez à apprendre pour débloquer tous les badges !</p>

    <div v-if="loading" class="text-slate-400">Chargement...</div>

    <div v-else class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-5">
      <BadgeCard v-for="b in allBadges" :key="b.id" :badge="b" :earned="myBadges.includes(b.id)" />
    </div>
  </div>
</template>
