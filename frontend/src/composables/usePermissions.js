// src/composables/usePermissions.js
// In a component:  const { can } = usePermissions()   →   <v-btn v-if="can('documents.approve')">Approve</v-btn>
import { useAuthStore } from '@/store/auth'

export function usePermissions() {
  const auth = useAuthStore()
  return { can: (...permissions) => auth.can(...permissions) }
}