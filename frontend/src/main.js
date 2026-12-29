import { createApp } from 'vue'
import { createPinia } from 'pinia'
import { createRouter, createWebHistory } from 'vue-router'

import '@mdi/font/css/materialdesignicons.css'
import vuetify from './plugins/vuetify'
import './assets/styles/auth.css'
import '@/styles/document-request-tokens.css'

import App from './App.vue'
import api from '@/services/api' // adjust to your axios instance path
import { homeFor } from '@/utils/roleHome'
import { authRoutes } from './router/auth-routes'
import { adminRoutes } from './router/admin-routes'
import { documentRoutes } from './router/document-routes.js'
import { residentRoutes } from './router/resident-routes.js'
import { publicRoutes } from './router/public-routes.js'
import { staffRoutes } from './router/staff-routes.js'
import { portalGuard, toAdminPath } from './router/portal'
import { useAuthStore } from '@/store/auth'
import { i18n } from './i18n/index.js'

import './styles/global.css';

const routes = [
  // First-run setup
  {
    path: '/setup',
    name: 'setup',
    component: () => import('@/views/SetupView.vue'),
    meta: { title: 'Setup' },
  },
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

// First-run setup guard. Must stay above the auth guard.
let setupRequired = null

router.beforeEach(async (to) => {
  // Ask the server until setup is known to be finished
  if (setupRequired !== false) {
    try {
      setupRequired = (await api.get('/setup')).data.data.required
    } catch {
      return true // server unreachable: carry on normally
    }
  }

  if (setupRequired && to.name !== 'setup') return { name: 'setup' }
  if (!setupRequired && to.name === 'setup') return '/login'
})

let permissionsRefreshed = false

router.beforeEach(async (to) => {
  // The setup page needs no login or permissions
  if (to.name === 'setup') return true

  const auth = useAuthStore()

  // Signed-in users skip the login/register pages
  if (to.meta.guestOnly && auth.isAuthenticated) {
    return homeFor(auth.user)
  }

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return { path: '/login', query: { redirect: to.fullPath } }
  }

  // Load permissions on the first navigation after a page load (and whenever none are cached), so a role
  // change made in User Accounts takes effect on the person's next refresh instead of their next login.
  if (auth.isAuthenticated && auth.user && (!auth.user.permissions || !permissionsRefreshed)) {
    permissionsRefreshed = true
    try {
      await auth.loadPermissions()
    } catch {
      if (!auth.user.permissions) return '/login'
    }
  }

  // 1) Routes that name their permissions (/admin/*, /staff/*): the account needs ANY one of them.
  //    Child routes can be stricter than their parent.
  const lacksPermission = to.matched.some((r) => r.meta.permissions && !auth.can(...r.meta.permissions))

  // 2) Every other signed-in page is RESIDENT territory (My requests, Appointments, ...).
  //    It needs the Resident role, so a staff or admin account only sees it if it was given that role.
  //    A page that is meant for every signed-in account can opt out with  meta: { anyAuth: true }.
  const needsAuth = to.matched.some((r) => r.meta.requiresAuth)
  const named = to.matched.some((r) => r.meta.permissions)
  const anyAuth = to.matched.some((r) => r.meta.anyAuth)
  const lacksResident = needsAuth && !named && !anyAuth && !auth.can('resident.services')

  if (lacksPermission || lacksResident) {
    const home = homeFor(auth.user)
    // never redirect to where we already are, whether /admin or /staff
    return toAdminPath(to.path) === toAdminPath(home) ? false : home
  }
})

// Keeps staff on /staff/* and admins on /admin/*. Must stay below the auth guard.
router.beforeEach(portalGuard)

const APP_NAME = 'Barangay E-Services'

router.afterEach((to) => {
  // Use the deepest matched route that defines a title (child overrides parent)
  const meta = [...to.matched].reverse().find((r) => r.meta.title || r.meta.titleKey)?.meta

  const title = meta?.titleKey
    ? i18n.global.t(meta.titleKey)   // translated title
    : meta?.title                    // plain title

  document.title = title ? `${title} | ${APP_NAME}` : APP_NAME
})

const app = createApp(App)

app.use(createPinia())
app.use(router)
app.use(i18n)
app.use(vuetify)

app.mount('#app')