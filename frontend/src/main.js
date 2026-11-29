import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { createRouter, createWebHistory } from 'vue-router'

import '@mdi/font/css/materialdesignicons.css'
import vuetify from './plugins/vuetify'
import './assets/styles/auth.css'
import '@/styles/document-request-tokens.css'

import App from './App.vue'
import { homeFor } from '@/utils/roleHome'
import { authRoutes } from './router/auth-routes'
import { adminRoutes } from './router/admin-routes'
import { documentRoutes } from './router/document-routes.js'
import { residentRoutes } from './router/resident-routes.js'
import { publicRoutes } from './router/public-routes.js'
import { staffRoutes } from './router/staff-routes.js'
import { useAuthStore } from '@/store/auth'
import { i18n } from './i18n/index.js'

import './styles/global.css';

const routes = [
  ...authRoutes,
  ...adminRoutes,
  ...residentRoutes,
  ...staffRoutes, 
  ...documentRoutes,
  ...publicRoutes
]

const router = createRouter({
  history: createWebHistory(),
  routes,
})

router.beforeEach((to) => {
  const auth = useAuthStore()

  // Already signed in → send them to their own area
  if (to.meta.guestOnly && auth.isAuthenticated) {
    return homeFor(auth.user)
  }

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return { path: '/login', query: { redirect: to.fullPath } }
  }

  // Every matched route that declares `roles` must allow the user's role
  if (auth.user && to.matched.some((r) => r.meta.roles && !r.meta.roles.includes(auth.user.role))) {
    return homeFor(auth.user)
  }

  // Existing admin-shell rule
  if (to.meta.requiresAdmin && !auth.isAdmin) {
    return homeFor(auth.user)
  }
})

const app = createApp(App)

app.use(createPinia())
app.use(router)
app.use(i18n)
app.use(vuetify)

app.mount('#app')