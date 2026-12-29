import { useAuthStore } from '@/store/auth'

// Roles that use /staff. Every other back-office role uses /admin.
const STAFF_ROLES = ['bhw', 'staff'] // add your other staff roles here

export const portalFor = (user) =>
  STAFF_ROLES.includes(user?.role) ? 'staff' : 'admin'

// Treat /staff/x as /admin/x for matching menus, titles and redirects
export const toAdminPath = (path) => path.replace(/^\/staff(?=\/|$)/, '/admin')

// Keeps each user on their own prefix. Register AFTER the auth guard.
export function portalGuard(to) {
  const { portal } = to.params
  const authStore = useAuthStore()
  if (!portal || !authStore.user) return

  const mine = portalFor(authStore.user)
  if (portal !== mine) {
    return {
      path: to.path.replace(/^\/(admin|staff)/, `/${mine}`),
      query: to.query,
      hash: to.hash,
      replace: true,
    }
  }
}