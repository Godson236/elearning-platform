import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '../stores/auth'

const routes = [
  { path: '/', name: 'home', component: () => import('../views/Home.vue') },
  { path: '/login', name: 'login', component: () => import('../views/Login.vue'), meta: { guestOnly: true } },
  { path: '/register', name: 'register', component: () => import('../views/Register.vue'), meta: { guestOnly: true } },
  { path: '/en-attente', name: 'pending-approval', component: () => import('../views/PendingApproval.vue'), meta: { requiresAuth: true } },
  { path: '/catalogue', name: 'catalogue', component: () => import('../views/CourseCatalog.vue') },
  { path: '/cours/:id', name: 'course-detail', component: () => import('../views/CourseDetail.vue'), props: true },
  { path: '/cours/:id/visioconference', name: 'live-classroom', component: () => import('../views/LiveClassroom.vue'), props: true, meta: { requiresAuth: true } },
  { path: '/lecons/:id', name: 'lesson', component: () => import('../views/LessonView.vue'), props: true, meta: { requiresAuth: true } },
  { path: '/quiz/:id', name: 'quiz', component: () => import('../views/QuizView.vue'), props: true, meta: { requiresAuth: true } },

  { path: '/tableau-de-bord', name: 'student-dashboard', component: () => import('../views/StudentDashboard.vue'), meta: { requiresAuth: true } },
  { path: '/badges', name: 'badges', component: () => import('../views/Badges.vue'), meta: { requiresAuth: true } },
  { path: '/certificats', name: 'certificates', component: () => import('../views/Certificates.vue'), meta: { requiresAuth: true } },
  { path: '/calendrier', name: 'calendar', component: () => import('../views/CalendarView.vue'), meta: { requiresAuth: true } },

  { path: '/formateur', name: 'instructor-dashboard', component: () => import('../views/instructor/InstructorDashboard.vue'), meta: { requiresAuth: true, role: 'formateur' } },
  { path: '/formateur/cours/nouveau', name: 'course-create', component: () => import('../views/instructor/CourseManage.vue'), meta: { requiresAuth: true, role: 'formateur' } },
  { path: '/formateur/cours/:id', name: 'course-manage', component: () => import('../views/instructor/CourseManage.vue'), props: true, meta: { requiresAuth: true, role: 'formateur' } },

  { path: '/admin', name: 'admin-dashboard', component: () => import('../views/AdminDashboard.vue'), meta: { requiresAuth: true, role: 'admin' } },
  { path: '/admin/utilisateurs', name: 'admin-users', component: () => import('../views/AdminUsers.vue'), meta: { requiresAuth: true, role: 'admin' } },


  { path: '/:pathMatch(.*)*', name: 'not-found', component: () => import('../views/NotFound.vue') },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
  scrollBehavior: () => ({ top: 0 }),
})

router.beforeEach((to) => {
  const auth = useAuthStore()

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }

  // Un compte en attente ne peut consulter que la page d'attente et le catalogue public
  if (auth.isAuthenticated && auth.isPending) {
    const allowedForPending = ['pending-approval', 'home', 'catalogue', 'course-detail']
    if (!allowedForPending.includes(to.name)) {
      return { name: 'pending-approval' }
    }
    return true
  }

  // Si le compte est déjà validé, on quitte la page d'attente vers son tableau de bord
  if (auth.isAuthenticated && auth.isApproved && to.name === 'pending-approval') {
    if (auth.user?.role === 'admin') return { name: 'admin-dashboard' }
    if (auth.user?.role === 'formateur') return { name: 'instructor-dashboard' }
    return { name: 'student-dashboard' }
  }

  if (to.meta.guestOnly && auth.isAuthenticated) {
    if (auth.user?.role === 'admin') return { name: 'admin-dashboard' }
    if (auth.user?.role === 'formateur') return { name: 'instructor-dashboard' }
    return { name: 'student-dashboard' }
  }

  if (to.meta.role && auth.user?.role !== to.meta.role && auth.user?.role !== 'admin') {
    return { name: 'catalogue' }
  }

  return true
})

export default router
