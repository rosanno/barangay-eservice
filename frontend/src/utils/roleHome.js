// Everyone except residents works in the back office (every staff-type role has dashboard access).
export const homeFor = (user) => (user?.role && user.role !== 'resident' ? '/admin/dashboard' : '/dashboard')

// Where to go right after login. A saved `?redirect=` is only followed when it belongs to the
// user's own area, so an admin who was bounced from /dashboard never lands on the resident page.
export function landingFor(user, redirect) {
  const home = homeFor(user)
  if (typeof redirect !== 'string' || !redirect.startsWith('/') || redirect.startsWith('//')) return home

  const backOffice = user?.role && user.role !== 'resident'
  const inBackOfficeArea = redirect.startsWith('/admin') || redirect.startsWith('/staff')
  return backOffice === inBackOfficeArea ? redirect : home
}