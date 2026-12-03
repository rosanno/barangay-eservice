// src/router/admin-routes.js — each page names the permission(s) it needs (any one is enough).
// Who has which permission: backend config/permissions.php
import AdminLayout from '@/layouts/AdminLayout.vue'
import AdminDashboard from '@/views/admin/Dashboard.vue'

const need = (...permissions) => ({ permissions })

export const adminRoutes = [
  {
    path: '/admin',
    component: AdminLayout,
    meta: { requiresAuth: true, ...need('dashboard.view') }, // every back-office role
    children: [
      { path: '', redirect: '/admin/dashboard' },
      { path: 'dashboard', name: 'admin-dashboard', component: AdminDashboard },

      // Residents
      { path: 'residents', name: 'admin-residents', component: () => import('@/views/admin/Residents.vue'), meta: need('residents.view') },
      { path: 'residents/new', name: 'admin-residents-new', component: () => import('@/views/admin/NewResident.vue'), meta: need('residents.create') },

      // Households
      { path: 'households', name: 'admin-households', component: () => import('@/views/admin/Households.vue'), meta: need('households.view') },
      { path: 'households/new', name: 'admin-household-new', component: () => import('@/views/admin/HouseholdForm.vue'), meta: need('households.manage') },
      { path: 'households/:id/edit', name: 'admin-household-edit', component: () => import('@/views/admin/HouseholdForm.vue'), meta: need('households.manage') },
      { path: 'puroks', name: 'admin-puroks', component: () => import('@/views/admin/Puroks.vue'), meta: need('puroks.manage') },

      // Document services
      { path: 'requests', name: 'admin-clearances', component: () => import('@/views/admin/Requests.vue'), meta: need('documents.view') },
      { path: 'requests/new', name: 'admin-clearances-new', component: () => import('@/views/admin/NewClearance.vue'), meta: need('documents.create') },
      { path: 'documents', name: 'admin-documents', component: () => import('@/views/admin/Documents.vue'), meta: need('documents.view') },

      // Appointments
      { path: 'appointments', name: 'admin-appointments', component: () => import('@/views/admin/Appointments.vue'), meta: need('appointments.view') },

      // Reports
      { path: 'reports', redirect: '/admin/reports/requests' }, // keeps old links working
      { path: 'reports/requests', name: 'admin-reports', component: () => import('@/views/admin/Reports.vue'), meta: need('reports.view') },
      { path: 'reports/demographics', name: 'admin-reports-demographics', component: () => import('@/views/admin/DemographicsPage.vue'), meta: need('reports.view') },
      { path: 'reports/households', name: 'admin-reports-households', component: () => import('@/views/admin/HouseholdStatistics.vue'), meta: need('reports.view') },
      { path: 'reports/census', name: 'admin-reports-census', component: () => import('@/views/admin/CensusReports.vue'), meta: need('reports.view') },
      { path: 'reports/appointments', name: 'admin-reports-appointments', component: () => import('@/views/admin/AppointmentReport.vue'), meta: need('reports.view') },

      // Census
      { path: 'census/campaigns', name: 'admin-census-campaigns', component: () => import('@/views/admin/CensusCampaigns.vue'), meta: need('census.campaigns.manage') },
      { path: 'census/verification', name: 'admin-census-verification', component: () => import('@/views/admin/VerificationQueue.vue'), meta: need('census.surveys.verify') },
      {
        path: 'census/verification/:id(\\d+)',
        name: 'admin-census-verification-review',
        component: () => import('@/views/staff/HouseholdSurveyForm.vue'),
        meta: { ...need('census.surveys.verify'), backTo: '/admin/census/verification' },
      },

      // Enable when built (path must match the nav: "assistant")
      // { path: 'assistant', name: 'admin-ai-assistant', component: () => import('@/views/admin/AiAssistant.vue') },

      // System
      { path: 'users', name: 'admin-accounts', component: () => import('@/views/admin/Accounts.vue'), meta: need('users.manage') },
      { path: 'settings', name: 'admin-settings', component: () => import('@/views/admin/Settings.vue'), meta: need('settings.manage') },
    ],
  },
]