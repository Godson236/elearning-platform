<script setup>
import { ref, onMounted } from 'vue'
import api from '../services/api'

const certs = ref([])
const loading = ref(true)
const downloading = ref(null)

async function load() {
  loading.value = true
  const { data } = await api.get('/my-certificates')
  certs.value = data
  loading.value = false
}

async function download(cert) {
  downloading.value = cert.id
  const { data } = await api.get(`/courses/${cert.course_id}/certificate`)
  window.open(data.download_url, '_blank')
  downloading.value = null
}

onMounted(load)
</script>

<template>
  <div class="max-w-4xl mx-auto px-4 py-10">
    <h1 class="text-3xl font-display font-bold text-primary-900 mb-1">Mes certificats</h1>
    <p class="text-slate-500 mb-8">Téléchargez vos certificats officiels de réussite.</p>

    <div v-if="loading" class="text-slate-400">Chargement...</div>

    <div v-else-if="certs.length === 0" class="card text-center py-12 text-slate-500">
      Terminez un cours à 100% pour obtenir votre premier certificat 🎓
    </div>

    <div v-else class="space-y-4">
      <div v-for="c in certs" :key="c.id" class="card flex items-center justify-between">
        <div>
          <p class="font-semibold text-primary-900">{{ c.course.title }}</p>
          <p class="text-xs text-slate-400">N° {{ c.certificate_number }} · délivré le {{ new Date(c.issued_at).toLocaleDateString('fr-FR') }}</p>
        </div>
        <button @click="download(c)" :disabled="downloading === c.id" class="btn btn-primary">
          {{ downloading === c.id ? 'Génération...' : '📄 Télécharger' }}
        </button>
      </div>
    </div>
  </div>
</template>
