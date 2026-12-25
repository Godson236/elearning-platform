import { defineStore } from 'pinia'
import api from '../services/api'

export const useAuthStore = defineStore('auth', {
  state: () => ({
    user: JSON.parse(localStorage.getItem('user') || 'null'),
    token: localStorage.getItem('token') || null,
  }),

  getters: {
    isAuthenticated: (state) => !!state.token,
    isFormateur: (state) => state.user?.role === 'formateur',
    isAdmin: (state) => state.user?.role === 'admin',
    isApprenant: (state) => state.user?.role === 'apprenant',
    isPending: (state) => state.user?.status === 'pending',
    isRejected: (state) => state.user?.status === 'rejected',
    isApproved: (state) => !!state.user && (!state.user.status || state.user.status === 'approved'),
    canManageCourses: (state) => ['formateur', 'admin'].includes(state.user?.role),
  },

  actions: {
    async login(credentials) {
      const { data } = await api.post('/login', credentials)
      this.setSession(data)
      return data
    },

    async register(payload) {
      const { data } = await api.post('/register', payload)
      this.setSession(data)
      return data
    },

    async logout() {
      try {
        await api.post('/logout')
      } catch (e) {
        // ignore network errors on logout
      }
      this.clearSession()
    },

    async fetchMe() {
      const { data } = await api.get('/me')
      this.user = data
      localStorage.setItem('user', JSON.stringify(data))
      return data
    },

    setSession(data) {
      this.user = data.user
      this.token = data.token
      localStorage.setItem('token', data.token)
      localStorage.setItem('user', JSON.stringify(data.user))
    },

    clearSession() {
      this.user = null
      this.token = null
      localStorage.removeItem('token')
      localStorage.removeItem('user')
    },
  },
})
