// src/router/admin-routes.js — each page names the permission(s) it needs (any one is enough).
// Who has which permission: backend config/permissions.php
// Served as /admin/... for admins and /staff/... for staff (see ./portal.js)
import AdminLayout from '@/layouts/AdminLayout.vue'
import AdminDashboard from '@/views/admin/Dashboard.vue'

// page('Title', 'permission.a', 'permission.b') -> { title, permissions }
const page = (title, ...permissions) => ({ title, permissions })

export const adminRoutes = [
  {
    path: '/:portal(admin|staff)',
    component: AdminLayout,
    meta: { requiresAuth: true, ...page('Admin', 'dashboard.view') }, // every back-office role
    children: [
      { path: '', redirect: (to) => `/${to.params.portal}/dashboard` },
      { path: 'dashboard', name: 'admin-dashboard', component: AdminDashboard, meta: { title: 'Dashboard' } },

      // Residents
      { path: 'residents', name: 'admin-residents', component: () => import('@/views/admin/Residents.vue'), meta: page('Residents', 'residents.view') },
      { path: 'residents/new', name: 'admin-residents-new', component: () => import('@/views/admin/NewResident.vue'), meta: page('New Resident', 'residents.create') },

      // Households
      { path: 'households', name: 'admin-households', component: () => import('@/views/admin/Households.vue'), meta: page('Households', 'households.view') },
      { path: 'households/new', name: 'admin-household-new', component: () => import('@/views/admin/HouseholdForm.vue'), meta: page('New Household', 'households.manage') },
      { path: 'households/:id/edit', name: 'admin-household-edit', component: () => import('@/views/admin/HouseholdForm.vue'), meta: page('Edit Household', 'households.manage') },
      { path: 'puroks', name: 'admin-puroks', component: () => import('@/views/admin/Puroks.vue'), meta: page('Puroks', 'puroks.manage') },

      // Document services
      { path: 'requests', name: 'admin-clearances', component: () => import('@/views/admin/Requests.vue'), meta: page('Document Requests', 'documents.view') },
      { path: 'requests/new', name: 'admin-clearances-new', component: () => import('@/views/admin/NewClearance.vue'), meta: page('New Request', 'documents.create') },
      { path: 'documents', name: 'admin-documents', component: () => import('@/views/admin/Documents.vue'), meta: page('Documents', 'documents.view') },

      // Appointments
      { path: 'appointments', name: 'admin-appointments', component: () => import('@/views/admin/Appointments.vue'), meta: page('Appointments', 'appointments.view') },

      // Reports
      { path: 'reports', redirect: (to) => `/${to.params.portal}/reports/requests` }, // keeps old links working
      { path: 'reports/requests', name: 'admin-reports', component: () => import('@/views/admin/Reports.vue'), meta: page('Request Reports', 'reports.view') },
      { path: 'reports/demographics', name: 'admin-reports-demographics', component: () => import('@/views/admin/DemographicsPage.vue'), meta: page('Demographics Report', 'reports.view') },
      { path: 'reports/households', name: 'admin-reports-households', component: () => import('@/views/admin/HouseholdStatistics.vue'), meta: page('Household Statistics', 'reports.view') },
      { path: 'reports/census', name: 'admin-reports-census', component: () => import('@/views/admin/CensusReports.vue'), meta: page('Census Reports', 'reports.view') },
      { path: 'reports/census-insights', name: 'admin-reports-census-insights', component: () => import('@/views/admin/CensusInsights.vue'), meta: page('AI Census Insights', 'reports.view') },
      { path: 'reports/appointments', name: 'admin-reports-appointments', component: () => import('@/views/admin/AppointmentReport.vue'), meta: page('Appointment Report', 'reports.view') },

      // Census
      { path: 'census/campaigns', name: 'admin-census-campaigns', component: () => import('@/views/admin/CensusCampaigns.vue'), meta: page('Census Campaigns', 'census.campaigns.manage') },
      { path: 'census/verification', name: 'admin-census-verification', component: () => import('@/views/admin/VerificationQueue.vue'), meta: page('Verification Queue', 'census.surveys.verify') },
      {
        path: 'census/verification/:id(\\d+)',
        name: 'admin-census-verification-review',
        component: () => import('@/views/staff/HouseholdSurveyForm.vue'),
        meta: { ...page('Review Survey', 'census.surveys.verify'), backTo: '/admin/census/verification' },
      },

      // Household surveys (enumerators and verifiers)
      {
        path: 'household-surveys',
        name: 'staff-household-surveys',
        component: () => import('@/views/staff/HouseholdSurveyList.vue'),
        meta: page('Household Surveys', 'census.surveys.collect', 'census.surveys.verify'),
      },
      {
        path: 'household-surveys/:id(\\d+)',
        name: 'staff-household-survey',
        component: () => import('@/views/staff/HouseholdSurveyForm.vue'),
        meta: page('Household Survey', 'census.surveys.collect', 'census.surveys.verify'),
      },

      // Enable when built (path must match the nav: "assistant")
      // { path: 'assistant', name: 'admin-ai-assistant', component: () => import('@/views/admin/AiAssistant.vue'), meta: { title: 'AI Assistant' } },

      // System
      { path: 'users', name: 'admin-accounts', component: () => import('@/views/admin/Accounts.vue'), meta: page('User Accounts', 'users.manage') },
      { path: 'settings', name: 'admin-settings', component: () => import('@/views/admin/Settings.vue'), meta: page('Settings', 'settings.manage') },

      // Admin Profile — no extra permission; inherits dashboard.view from the parent
      { path: 'profile', name: 'admin-profile', component: () => import('@/views/admin/AdminProfile.vue'), meta: { title: 'My Profile' } },
    ],
  },
]