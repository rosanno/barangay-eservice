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

router.beforeEach(async (to) => {
  const auth = useAuthStore()

  // Signed-in users skip the login/register pages
  if (to.meta.guestOnly && auth.isAuthenticated) {
    return homeFor(auth.user)
  }

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return { path: '/login', query: { redirect: to.fullPath } }
  }

  // A session saved before permissions existed has none cached — fetch them once.
  if (auth.isAuthenticated && auth.user && !auth.user.permissions) {
    try {
      await auth.loadPermissions()
    } catch {
      return '/login'
    }
  }

  // Any matched route that declares `permissions` needs ANY one of them.
  // (Child routes can be stricter than their parent: /admin is open to all staff roles, /admin/users is not.)
  const blocked = to.matched.some((r) => r.meta.permissions && !auth.can(...r.meta.permissions))
  if (blocked) {
    const home = homeFor(auth.user)
    return to.path === home ? false : home // never redirect to where we already are
  }
})

const app = createApp(App)

app.use(createPinia())
app.use(router)
app.use(i18n)
app.use(vuetify)

app.mount('#app')