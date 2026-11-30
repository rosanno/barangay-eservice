import AdminLayout from '@/layouts/AdminLayout.vue'
import AdminDashboard from '@/views/admin/Dashboard.vue'

const OFFICE = ['admin', 'staff'] // day-to-day office work
const ADMIN_ONLY = ['admin']

export const adminRoutes = [
  {
    path: '/admin',
    component: AdminLayout,
    meta: { requiresAuth: true, roles: OFFICE }, // whole shell: admin + staff
    children: [
      { path: '', redirect: '/admin/dashboard' },
      { path: 'dashboard', name: 'admin-dashboard', component: AdminDashboard },

      // Residents
      { path: 'residents', name: 'admin-residents', component: () => import('@/views/admin/Residents.vue') },
      { path: 'residents/new', name: 'admin-residents-new', component: () => import('@/views/admin/NewResident.vue') },

      // Households
      { path: 'households', name: 'admin-households', component: () => import('@/views/admin/Households.vue') },
      { path: 'households/new', name: 'admin-household-new', component: () => import('@/views/admin/HouseholdForm.vue') },
      { path: 'households/:id/edit', name: 'admin-household-edit', component: () => import('@/views/admin/HouseholdForm.vue') },

      // Document services
      { path: 'requests', name: 'admin-clearances', component: () => import('@/views/admin/Requests.vue') },
      { path: 'requests/new', name: 'admin-clearances-new', component: () => import('@/views/admin/NewClearance.vue') },
      { path: 'documents', name: 'admin-documents', component: () => import('@/views/admin/Documents.vue') },

      // Appointments
      { path: 'appointments', name: 'admin-appointments', component: () => import('@/views/admin/Appointments.vue') },

      // Reports
      { path: 'reports', redirect: '/admin/reports/requests' }, // keeps old links working
      { path: 'reports/requests', name: 'admin-reports', component: () => import('@/views/admin/Reports.vue') },
      { path: 'reports/demographics', name: 'admin-reports-demographics', component: () => import('@/views/admin/DemographicsPage.vue') },
      { path: 'reports/households', name: 'admin-reports-households', component: () => import('@/views/admin/HouseholdStatistics.vue') },
      { path: 'reports/census', name: 'admin-reports-census', component: () => import('@/views/admin/CensusReports.vue') },
      { path: 'reports/appointments', name: 'admin-reports-appointments', component: () => import('@/views/admin/AppointmentReport.vue') },

      // Enable when built (path must match the nav: "assistant")
      // { path: 'assistant', name: 'admin-ai-assistant', component: () => import('@/views/admin/AiAssistant.vue') },

      // ── Admin only ───────────────────────────────────────────────
      { path: 'users', name: 'admin-staffadmins', component: () => import('@/views/admin/Staffadmins.vue'), meta: { roles: ADMIN_ONLY } },
      { path: 'settings', name: 'admin-settings', component: () => import('@/views/admin/Settings.vue'), meta: { roles: ADMIN_ONLY } },
      { path: 'puroks', name: 'admin-puroks', component: () => import('@/views/admin/Puroks.vue'), meta: { roles: ADMIN_ONLY } },
      { path: 'census/campaigns', name: 'admin-census-campaigns', component: () => import('@/views/admin/CensusCampaigns.vue'), meta: { roles: ADMIN_ONLY } },
      {
        path: 'census/verification',
        name: 'admin-census-verification',
        component: () => import('@/views/admin/VerificationQueue.vue'),
        meta: { roles: ADMIN_ONLY },
      },
      {
        path: 'census/verification/:id(\\d+)',
        name: 'admin-census-verification-review',
        component: () => import('@/views/staff/HouseholdSurveyForm.vue'),
        meta: { roles: ADMIN_ONLY, backTo: '/admin/census/verification' },
      },
    ],
  },
]