export const homeFor = (user) =>
  ({ admin: '/admin/dashboard', staff: '/staff' })[user?.role] ?? '/dashboard'