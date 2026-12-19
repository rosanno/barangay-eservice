// src/router/staff-routes.js — household survey pages (enumerators and verifiers)
const SURVEY = ['census.surveys.collect', 'census.surveys.verify'] // any one of these

export const staffRoutes = [
  {
    path: '/staff',
    component: () => import('@/layouts/StaffLayout.vue'),
    meta: { requiresAuth: true, permissions: SURVEY, title: 'Staff' },
    redirect: '/staff/household-surveys',
    children: [
      {
        path: 'household-surveys',
        name: 'staff-household-surveys',
        component: () => import('@/views/staff/HouseholdSurveyList.vue'),
        meta: { title: 'Household Surveys' },
      },
      {
        path: 'household-surveys/:id(\\d+)',
        name: 'staff-household-survey',
        component: () => import('@/views/staff/HouseholdSurveyForm.vue'),
        meta: { title: 'Household Survey' },
      },
    ],
  },
]