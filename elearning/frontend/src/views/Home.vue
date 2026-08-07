<script setup>
import { useAuthStore } from '../stores/auth'

const auth = useAuthStore()
</script>

<template>
  <div class="min-h-screen bg-slate-50 flex flex-col justify-between">
    <!-- Section d'En-tête Héro Premium -->
    <section class="relative overflow-hidden py-24 px-6 bg-gradient-to-br from-primary-900 via-primary-800 to-primary-700 text-white shadow-xl">
      <!-- Arrière-plan subtilement dégradé -->
      <div class="absolute inset-0 bg-[radial-gradient(circle_at_30%_30%,rgba(201,162,39,0.15),transparent)] pointer-events-none"></div>
      
      <div class="max-w-6xl mx-auto text-center relative z-10">
        <span class="inline-flex items-center gap-2.5 px-4 py-2 rounded-full bg-accent-500/10 text-accent-400 text-xs font-bold uppercase tracking-widest border border-accent-500/20 mb-8 shadow-sm">
          <img src="/logo-isi.png" alt="ISI Logo" class="h-6 w-auto object-contain bg-white rounded p-0.5" />
          Institut Supérieur d'Informatique — ISI-SUPTECH
        </span>
        
        <h1 class="text-4.5xl md:text-6xl font-display font-extrabold leading-tight mb-6 tracking-tight">
          L'Espace Numérique de Travail <br>
          <span class="bg-gradient-to-r from-accent-400 to-yellow-300 bg-clip-text text-transparent">Dédié à la Réussite Académique</span>
        </h1>
        
        <p class="text-base md:text-lg text-slate-300 max-w-3xl mx-auto mb-12 leading-relaxed">
          Un écosystème e-learning institutionnel conçu exclusivement pour les étudiants et enseignants de l'institut. Accédez à vos matières (Algorithmique, Génie Logiciel, Laravel), rejoignez vos cours en visioconférence directe et progressez grâce au suivi pédagogique renforcé.
        </p>

        <div class="flex flex-wrap justify-center gap-4">
          <RouterLink to="/catalogue" class="px-8 py-3.5 bg-accent-500 hover:bg-accent-600 text-slate-950 font-bold rounded-xl shadow-lg transition duration-250">
            📚 Accéder aux Matières
          </RouterLink>
          
          <template v-if="!auth.isAuthenticated">
            <RouterLink to="/login" class="px-8 py-3.5 bg-white/10 hover:bg-white/15 text-white font-bold rounded-xl border border-white/20 transition duration-250">
              Connexion Institutionnelle
            </RouterLink>
          </template>
          <template v-else>
            <RouterLink to="/tableau-de-bord" class="px-8 py-3.5 bg-white/10 hover:bg-white/15 text-white font-bold rounded-xl border border-white/20 transition duration-250">
              Mon Espace Personnel
            </RouterLink>
          </template>
        </div>
      </div>
    </section>

    <!-- Piliers Professionnels de la Plateforme -->
    <section class="py-24 px-6 max-w-7xl mx-auto w-full">
      <div class="text-center mb-16">
        <h2 class="text-3xl font-display font-extrabold text-primary-950 tracking-tight">
          Un Écosystème Connecté & Professionnel
        </h2>
        <p class="text-slate-500 max-w-2xl mx-auto mt-3 text-sm leading-relaxed">
          Une réponse moderne aux exigences académiques de l'institut, alliant suivi dynamique, remédiation automatique et cours en temps réel.
        </p>
      </div>

      <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-8">
        <!-- 1. Visioconférence intégrée -->
        <div class="card bg-white border border-slate-100 p-8 rounded-2xl shadow-xs hover:shadow-md hover:border-slate-200 transition duration-300">
          <div class="w-12 h-12 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center text-xl font-bold mb-6">
            🎥
          </div>
          <h3 class="text-base font-bold text-slate-900 mb-2">Visioconférence Intégrée (Jitsi Meet)</h3>
          <p class="text-slate-500 text-xs leading-relaxed">
            Les formateurs planifient et lancent les cours en direct en un clic. L'étudiant reçoit une notification immédiate pour rejoindre la classe virtuelle directement dans son navigateur, sans nécessiter de comptes externes.
          </p>
        </div>

        <!-- 2. Calendrier académique -->
        <div class="card bg-white border border-slate-100 p-8 rounded-2xl shadow-xs hover:shadow-md hover:border-slate-200 transition duration-300">
          <div class="w-12 h-12 rounded-xl bg-purple-50 text-purple-600 flex items-center justify-center text-xl font-bold mb-6">
            📅
          </div>
          <h3 class="text-base font-bold text-slate-900 mb-2">Agenda Académique Dynamique</h3>
          <p class="text-slate-500 text-xs leading-relaxed">
            Un calendrier connecté (style Google Agenda) qui synchronise automatiquement les dates limites de devoirs, les examens et les cours. Les étudiants voient uniquement les événements liés à leur filière (Génie logiciel, Réseaux, Sécurité) et niveau (L1, L2, L3).
          </p>
        </div>

        <!-- 3. Remédiation & Soutien -->
        <div class="card bg-white border border-slate-100 p-8 rounded-2xl shadow-xs hover:shadow-md hover:border-slate-200 transition duration-300">
          <div class="w-12 h-12 rounded-xl bg-rose-50 text-rose-600 flex items-center justify-center text-xl font-bold mb-6">
            📈
          </div>
          <h3 class="text-base font-bold text-slate-900 mb-2">Détection des Difficultés</h3>
          <p class="text-slate-500 text-xs leading-relaxed">
            Dès qu'un étudiant passe sous les 50% de moyenne aux quiz, le système le marque « A surveiller ». Un espace de remédiation s'active alors automatiquement pour lui débloquer des exercices corrigés (PDF), vidéos et quiz d'entraînement.
          </p>
        </div>

        <!-- 4. Dialogue Pédagogique -->
        <div class="card bg-white border border-slate-100 p-8 rounded-2xl shadow-xs hover:shadow-md hover:border-slate-200 transition duration-300">
          <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center text-xl font-bold mb-6">
            📩
          </div>
          <h3 class="text-base font-bold text-slate-900 mb-2">Discussion & Rétroaction</h3>
          <p class="text-slate-500 text-xs leading-relaxed">
            Les formateurs peuvent envoyer des alertes ou planifier des séances de rattrapage individuelles. Les apprenants y répondent directement sur leur tableau de bord, instaurant un dialogue d'apprentissage efficace.
          </p>
        </div>

        <!-- 5. Gamification et Assiduité -->
        <div class="card bg-white border border-slate-100 p-8 rounded-2xl shadow-xs hover:shadow-md hover:border-slate-200 transition duration-300">
          <div class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center text-xl font-bold mb-6">
            🏆
          </div>
          <h3 class="text-base font-bold text-slate-900 mb-2">Progression Ludifiée</h3>
          <p class="text-slate-500 text-xs leading-relaxed">
            L'assiduité est valorisée ! Gagnez des points d'expérience en terminant vos leçons et quiz de cours. Consultez les classements académiques de l'institut et débloquez des badges officiels de réussite.
          </p>
        </div>

        <!-- 6. Certificats Sécurisés -->
        <div class="card bg-white border border-slate-100 p-8 rounded-2xl shadow-xs hover:shadow-md hover:border-slate-200 transition duration-300">
          <div class="w-12 h-12 rounded-xl bg-slate-100 text-slate-700 flex items-center justify-center text-xl font-bold mb-6">
            🎓
          </div>
          <h3 class="text-base font-bold text-slate-900 mb-2">Certifications Officielles PDF</h3>
          <p class="text-slate-500 text-xs leading-relaxed">
            Lorsqu'un étudiant valide à 100% l'ensemble des modules d'une matière, un certificat officiel avec numéro d'enregistrement unique est généré et téléchargeable pour consolider son portfolio professionnel.
          </p>
        </div>
      </div>
    </section>

    <!-- Architecture Technologique Robuste -->
    <section class="bg-primary-900 text-white py-20 px-6 border-t border-primary-800/40">
      <div class="max-w-5xl mx-auto">
        <h3 class="text-center text-xs font-bold uppercase tracking-wider text-accent-400 mb-12">Spécifications Techniques de l'Architecture</h3>
        
        <div class="grid sm:grid-cols-2 md:grid-cols-4 gap-8 text-center">
          <div>
            <p class="text-3xl font-extrabold text-white mb-2">Sanctum</p>
            <p class="text-[10px] text-slate-400 uppercase font-bold tracking-wider">Authentification Sécurisée</p>
          </div>
          <div>
            <p class="text-3xl font-extrabold text-white mb-2">Vite + Vue 3</p>
            <p class="text-[10px] text-slate-400 uppercase font-bold tracking-wider">Interface Réactive</p>
          </div>
          <div>
            <p class="text-3xl font-extrabold text-white mb-2">Jitsi API</p>
            <p class="text-[10px] text-slate-400 uppercase font-bold tracking-wider">Visioconférence Privée</p>
          </div>
          <div>
            <p class="text-3xl font-extrabold text-white mb-2">Laravel 11</p>
            <p class="text-[10px] text-slate-400 uppercase font-bold tracking-wider">Restauration & API REST</p>
          </div>
        </div>
      </div>
    </section>

    <!-- Footer Officiel -->
    <footer class="bg-slate-950 text-slate-400 py-16 px-6 border-t border-slate-900 text-center text-xs">
      <div class="max-w-6xl mx-auto space-y-4">
        <p class="font-display text-white text-base font-extrabold tracking-tight">🎓 ISI-SUPTECH E-Learning</p>
        <p class="text-slate-500">Projet de fin d'études — Département Génie Informatique, ISI-SUPTECH Dakar</p>
        <p class="text-slate-600 text-[10px]">&copy; 2026 Axel Peboro YANDOBA. Tous droits réservés.</p>
      </div>
    </footer>
  </div>
</template>
