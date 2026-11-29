// Staff do office work, so they start in the admin shell (their survey link is in the sidebar).
export const homeFor = (user) =>
  ({ admin: '/admin/dashboard', staff: '/admin/dashboard' })[user?.role] ?? '/dashboard'