// One account can be a resident AND an official. Where they land depends on what the account may do,
// not on a single role name. Back-office comes first; the resident portal stays one click away.
// Permissions come from /api/me/permissions. Until they load, an admin still counts as back-office,
// but never as a resident — resident access must be an explicit role on the account.
const has = (user, permission) =>
  user?.permissions ? user.permissions.includes(permission) : user?.role === 'admin' && permission !== 'resident.services'

export const isBackOffice = (user) => has(user, 'dashboard.view')
export const isResident = (user) => has(user, 'resident.services')

export const homeFor = (user) => (isBackOffice(user) ? '/admin/dashboard' : '/dashboard')

// Where to go right after login. A saved `?redirect=` is followed only if this account may use that area,
// so someone bounced from /dashboard never lands somewhere they cannot use.
export function landingFor(user, redirect) {
  const home = homeFor(user)
  if (typeof redirect !== 'string' || !redirect.startsWith('/') || redirect.startsWith('//')) return home

  const inBackOffice = redirect.startsWith('/admin') || redirect.startsWith('/staff')
  const allowed = inBackOffice ? isBackOffice(user) || has(user, 'census.surveys.collect') : isResident(user)
  return allowed ? redirect : home
}