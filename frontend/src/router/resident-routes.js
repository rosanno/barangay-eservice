// AppShell shows these pages inside the resident layout for resident-only accounts, and inside the
// office dashboard for officials / health workers / admins who are also residents.
import AppShell from '@/layouts/AppShell.vue'
import ResidentDashboard from '@/views/resident/Dashboard.vue'

export const residentRoutes = [
  {
    path: '/',
    component: AppShell,
    meta: { requiresAuth: true, permissions: ['resident.services'] },
    children: [
      { path: '', redirect: '/dashboard' },
      {
        path: 'dashboard',
        name: 'dashboard',
        component: ResidentDashboard,
        meta: { title: 'Dashboard', subtitle: 'Overview of barangay e-services' },
      },
      {
        path: 'documents/request',
        name: 'documents-request',
        component: () => import('@/pages/documents/RequestDocumentPage.vue'),
        meta: { title: 'Request a document', subtitle: 'Submit a new document request' },
      },
      {
        path: 'appointments',
        name: 'appointments',
        component: () => import('@/views/resident/BookAppointment.vue'),
        meta: { title: 'Appointments', subtitle: 'Book and manage your appointments' },
      },
      // Add as you build them out:
      { path: 'my-requests', name: 'my-requests', component: () => import('@/views/resident/MyRequests.vue'), meta: { title: 'My requests', subtitle: 'My requests history' } },
      { path: 'my-requests/:id', name: 'document-request-detail', component: () => import('@/views/resident/RequestDetail.vue'), meta: { title: 'Request details', subtitle: 'Track your document requests' } },
      { path: 'documents/track', name: 'documents-track', component: () => import('@/views/resident/TrackRequest.vue'), meta: { title: 'Track a request', subtitle: 'Track your document requests' } },
      { path: 'profile', name: 'profile', component: () => import('@/views/resident/Profile.vue'), meta: { title: 'Profile', subtitle: 'View and update your profile' } },
      { path: 'settings', name: 'settings', component: () => import('@/views/resident/ResidentSettings.vue'), meta: { title: 'Settings', subtitle: 'Manage your preferences' } },
      { path: 'my-household', name: 'my-household', component: () => import('@/views/resident/MyHousehold.vue'), meta: { title: 'My Household', subtitle: 'Manage your household information' } },
    ],
  },
]