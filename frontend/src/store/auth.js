import { defineStore } from 'pinia'
import api from '@/services/api'

export const useAuthStore = defineStore('auth', {
  state: () => ({
    user: JSON.parse(localStorage.getItem('auth_user') || 'null'),
    token: localStorage.getItem('auth_token') || null,
  }),

  getters: {
    isAuthenticated: (state) => !!state.token,
    isAdmin: (state) => state.user?.role === 'admin',
    isStaff: (state) => state.user?.role === 'staff',
    // One account, several hats: both can be true for the same person
    isResident: (state) => !!state.user?.permissions?.includes('resident.services'),
    isBackOffice: (state) => state.user?.role === 'admin' || !!state.user?.permissions?.includes('dashboard.view'),

    // Permissions come from the API (config/permissions.php) with the user object.
    // Usage: auth.can('documents.approve')  or  auth.can('census.surveys.collect', 'census.surveys.verify')  → any-of
    can: (state) => (...permissions) =>
      permissions.some((p) => state.user?.permissions?.includes(p)) ||
      (state.user?.role === 'admin' && !state.user?.permissions && !permissions.includes('resident.services')),
  },

  actions: {
    persist(user, token) {
      this.user = user
      this.token = token
      localStorage.setItem('auth_user', JSON.stringify(user))
      localStorage.setItem('auth_token', token)
    },

    // Permissions come from GET /api/me/permissions, so the User model needs no changes
    async loadPermissions() {
      const { data } = await api.get('/me/permissions')
      this.user = { ...this.user, permissions: data.data }
      localStorage.setItem('auth_user', JSON.stringify(this.user))
      return this.user
    },

    async login(credentials) {
      const { data } = await api.post('/login', credentials)
      this.persist(data.user, data.token)
      if (!data.user.permissions) await this.loadPermissions()
      return this.user
    },

    async register(payload) {
      const { data } = await api.post('/register', payload)
      this.persist(data.user, data.token)
      if (!data.user.permissions) await this.loadPermissions()
      return this.user
    },

    async logout() {
      try {
        await api.post('/logout')
      } finally {
        this.user = null
        this.token = null
        localStorage.removeItem('auth_user')
        localStorage.removeItem('auth_token')
      }
    },

    async fetchCurrentUser() {
      const { data } = await api.get('/user')
      this.user = data
      localStorage.setItem('auth_user', JSON.stringify(data))
      if (!data.permissions) await this.loadPermissions()
      return this.user
    },
  },
})