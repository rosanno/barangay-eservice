<!-- src/views/admin/Accounts.vue -->
<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { useAuthStore } from '@/store/auth'
import {
  getAccountMeta, getAccounts, createAccount, updateAccount,
  updateAccountStatus, resetAccountPassword, deleteAccount,
} from '@/api/userAccountApi'

const auth = useAuthStore()
const tab = ref('accounts')
const meta = ref({ roles: [], permissions: [] })
const rows = ref([])
const total = ref(0)
const loading = ref(false)
const search = ref('')
const roleFilter = ref(null)
const toast = ref({ show: false, text: '', color: 'success' })
const notify = (text, color = 'success') => (toast.value = { show: true, text, color })

/* ---------- lookups ---------- */
const roleByKey = computed(() => Object.fromEntries(meta.value.roles.map((r) => [r.key, r])))
const permByKey = computed(() => Object.fromEntries(meta.value.permissions.map((p) => [p.key, p])))
const grantable = computed(() => meta.value.permissions.filter((p) => p.grantable))
const isAdmin = computed(() => auth.user?.role === 'admin')

// Only a system administrator may hand out the administrator role
const roleItems = computed(() =>
  meta.value.roles.filter((r) => isAdmin.value || r.key !== 'admin').map((r) => ({ title: r.label, value: r.key, props: { subtitle: r.group } })))

const groupColor = { 'System': 'error', 'Barangay officials': 'primary', 'Health workers': 'success', 'Office': 'secondary' }

/* ---------- list ---------- */
async function load() {
  loading.value = true
  try {
    const res = await getAccounts({ search: search.value || undefined, role: roleFilter.value || undefined, per_page: 100 })
    rows.value = res.data
    total.value = res.total
  } catch {
    notify('Failed to load accounts.', 'error')
  } finally {
    loading.value = false
  }
}
let t
watch(search, () => { clearTimeout(t); t = setTimeout(load, 300) })
watch(roleFilter, load)
onMounted(async () => {
  meta.value = await getAccountMeta().catch(() => meta.value)
  load()
})

/* ---------- create / edit ---------- */
const dialog = ref(false)
const editing = ref(null)
const saving = ref(false)
const form = ref({})
const errors = ref({})
const formError = ref('')

const blank = () => ({ name: '', email: '', role: null, password: '', extra_permissions: [] })

function openCreate() { editing.value = null; form.value = blank(); errors.value = {}; formError.value = ''; dialog.value = true }
function openEdit(u) {
  editing.value = u
  form.value = { name: u.name, email: u.email, role: u.role, password: '', extra_permissions: [...u.extra_permissions] }
  errors.value = {}; formError.value = ''; dialog.value = true
}

const selectedRole = computed(() => roleByKey.value[form.value.role])
// Authorizations the role doesn't already include
const extraChoices = computed(() => grantable.value.filter((p) => !selectedRole.value?.permissions.includes(p.key)))

watch(() => form.value.role, () => {
  // drop extras the new role already covers
  form.value.extra_permissions = form.value.extra_permissions.filter((k) => !selectedRole.value?.permissions.includes(k))
})

const created = ref(null) // { name, password }
const copyPassword = () => navigator.clipboard?.writeText(created.value.password).then(() => notify('Copied.'))

async function save() {
  saving.value = true; errors.value = {}; formError.value = ''
  try {
    if (editing.value) {
      await updateAccount(editing.value.id, form.value)
      notify('Account updated.')
    } else {
      const res = await createAccount(form.value)
      notify('Account created.')
      if (res.temporary_password) created.value = { name: res.data.name, password: res.temporary_password }
    }
    dialog.value = false
    load()
  } catch (e) {
    errors.value = e.response?.data?.errors || {}
    formError.value = e.response?.data?.message || 'Could not save the account.'
  } finally {
    saving.value = false
  }
}

/* ---------- row actions ---------- */
const isActive = (u) => !['inactive', 'suspended', 'disabled', 'deactivated'].includes(String(u.status ?? '').toLowerCase())

async function toggleStatus(u) {
  try {
    await updateAccountStatus(u.id, isActive(u) ? 'inactive' : 'active')
    notify(isActive(u) ? 'Account deactivated.' : 'Account activated.')
    load()
  } catch (e) { notify(e.response?.data?.message || 'Could not change status.', 'error') }
}

async function resetPassword(u) {
  if (!confirm(`Reset the password for ${u.name}?`)) return
  try {
    const res = await resetAccountPassword(u.id)
    const pw = res?.temporary_password ?? res?.data?.temporary_password ?? res?.password
    pw ? (created.value = { name: u.name, password: pw }) : notify('Password reset.')
  } catch (e) { notify(e.response?.data?.message || 'Could not reset the password.', 'error') }
}

async function remove(u) {
  if (!confirm(`Delete the account for ${u.name}? This cannot be undone.`)) return
  try {
    await deleteAccount(u.id)
    notify('Account deleted.')
    load()
  } catch (e) { notify(e.response?.data?.message || 'Could not delete the account.', 'error') }
}

/* ---------- access matrix ---------- */
const matrixGroups = computed(() => {
  const groups = {}
  meta.value.permissions.forEach((p) => (groups[p.group] ??= []).push(p))
  return Object.entries(groups)
})
const hasPerm = (role, key) => role.permissions.includes(key)
</script>

<template>
  <div>
    <v-tabs v-model="tab" color="#0f1e3d" class="mb-4">
      <v-tab value="accounts">Accounts</v-tab>
      <v-tab value="matrix">Roles &amp; access</v-tab>
    </v-tabs>

    <!-- ───────────── Accounts ───────────── -->
    <template v-if="tab === 'accounts'">
      <div class="d-flex align-center flex-wrap ga-3 mb-4">
        <v-text-field v-model="search" placeholder="Search name or email..." prepend-inner-icon="mdi-magnify"
          variant="outlined" density="compact" hide-details bg-color="white" style="max-width:320px" />
        <v-select v-model="roleFilter" :items="roleItems" label="All roles" clearable variant="outlined"
          density="compact" hide-details bg-color="white" style="max-width:240px" />
        <div class="text-body-2 text-medium-emphasis">{{ total }} accounts</div>
        <v-spacer />
        <v-btn color="#0f1e3d" prepend-icon="mdi-account-plus-outline" @click="openCreate">New account</v-btn>
      </div>

      <v-card rounded="xl" elevation="0" border>
        <v-table>
          <thead>
            <tr><th>Name</th><th>Role</th><th>Extra authorizations</th><th>Status</th><th class="text-right">Actions</th></tr>
          </thead>
          <tbody>
            <tr v-if="loading"><td colspan="5" class="text-center pa-8"><v-progress-circular indeterminate size="28" /></td></tr>
            <tr v-else-if="!rows.length"><td colspan="5" class="text-center pa-8 text-medium-emphasis">No accounts found.</td></tr>
            <tr v-for="u in rows" v-else :key="u.id">
              <td>
                <div class="font-weight-medium">{{ u.name }}<span v-if="u.id === auth.user?.id" class="text-caption text-medium-emphasis"> (you)</span></div>
                <div class="text-caption text-medium-emphasis">{{ u.email }}</div>
              </td>
              <td><v-chip size="small" :color="groupColor[u.role_group] || 'default'" variant="tonal">{{ u.role_label }}</v-chip></td>
              <td>
                <template v-if="u.extra_permissions.length">
                  <v-chip v-for="k in u.extra_permissions" :key="k" size="x-small" class="mr-1 mb-1">{{ permByKey[k]?.label || k }}</v-chip>
                </template>
                <span v-else class="text-medium-emphasis">—</span>
              </td>
              <td>
                <v-chip size="small" :color="isActive(u) ? 'success' : 'grey'" variant="tonal">{{ isActive(u) ? 'Active' : 'Inactive' }}</v-chip>
              </td>
              <td class="text-right">
                <v-menu>
                  <template #activator="{ props }"><v-btn v-bind="props" icon="mdi-dots-vertical" size="small" variant="text" /></template>
                  <v-list density="compact">
                    <v-list-item prepend-icon="mdi-pencil-outline" title="Edit" @click="openEdit(u)" />
                    <v-list-item prepend-icon="mdi-lock-reset" title="Reset password" @click="resetPassword(u)" />
                    <template v-if="u.id !== auth.user?.id">
                      <v-list-item :prepend-icon="isActive(u) ? 'mdi-account-off-outline' : 'mdi-account-check-outline'"
                        :title="isActive(u) ? 'Deactivate' : 'Activate'" @click="toggleStatus(u)" />
                      <v-list-item prepend-icon="mdi-delete-outline" title="Delete" base-color="error" @click="remove(u)" />
                    </template>
                  </v-list>
                </v-menu>
              </td>
            </tr>
          </tbody>
        </v-table>
      </v-card>
    </template>

    <!-- ───────────── Roles & access matrix ───────────── -->
    <v-card v-else rounded="xl" elevation="0" border class="pa-2">
      <div class="matrix-wrap">
        <v-table density="compact" class="matrix">
          <thead>
            <tr>
              <th class="sticky-col">Feature</th>
              <th v-for="r in meta.roles" :key="r.key" class="text-center" style="min-width:96px">
                <div class="text-caption font-weight-bold">{{ r.label.replace(/ \(.*\)/, '') }}</div>
                <div class="text-caption text-medium-emphasis">{{ r.group }}</div>
              </th>
            </tr>
          </thead>
          <tbody>
            <template v-for="[group, perms] in matrixGroups" :key="group">
              <tr class="group-row"><td :colspan="meta.roles.length + 1">{{ group }}</td></tr>
              <tr v-for="p in perms" :key="p.key">
                <td class="sticky-col">{{ p.label }}<v-icon v-if="p.grantable" size="12" class="ml-1" title="Can be granted to an individual account">mdi-key-outline</v-icon></td>
                <td v-for="r in meta.roles" :key="r.key" class="text-center">
                  <v-icon v-if="hasPerm(r, p.key)" size="18" color="success">mdi-check-circle</v-icon>
                  <span v-else class="text-disabled">—</span>
                </td>
              </tr>
            </template>
          </tbody>
        </v-table>
      </div>
      <div class="text-caption text-medium-emphasis pa-4">
        <v-icon size="12">mdi-key-outline</v-icon> Marked features can also be granted to a single account ("if authorized") when you create or edit it.
        The access shown here is set in the backend <code>config/permissions.php</code>.
      </div>
    </v-card>

    <!-- ───────────── Create / edit dialog ───────────── -->
    <v-dialog v-model="dialog" max-width="620" persistent>
      <v-card rounded="xl">
        <v-card-title class="pt-5 px-6 font-weight-bold">{{ editing ? 'Edit account' : 'New account' }}</v-card-title>
        <v-card-text class="px-6">
          <v-alert v-if="formError" type="error" variant="tonal" density="compact" class="mb-4">{{ formError }}</v-alert>

          <v-row dense>
            <v-col cols="12" sm="6"><v-text-field v-model="form.name" label="Full name" variant="outlined" density="comfortable" :error-messages="errors.name" /></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.email" type="email" label="Email" variant="outlined" density="comfortable" :error-messages="errors.email" /></v-col>
            <v-col cols="12">
              <v-select v-model="form.role" :items="roleItems" label="Role" variant="outlined" density="comfortable"
                :disabled="editing?.id === auth.user?.id" :hint="editing?.id === auth.user?.id ? 'You cannot change your own role.' : ''"
                persistent-hint :error-messages="errors.role" />
            </v-col>
          </v-row>

          <v-expand-transition>
            <div v-if="selectedRole" class="role-box pa-4 mb-4">
              <div class="text-body-2 mb-2">{{ selectedRole.description }}</div>
              <v-chip v-for="k in selectedRole.permissions" :key="k" size="x-small" class="mr-1 mb-1" variant="tonal">{{ permByKey[k]?.label || k }}</v-chip>
            </div>
          </v-expand-transition>

          <div v-if="selectedRole && selectedRole.key !== 'admin' && extraChoices.length" class="mb-2">
            <div class="text-subtitle-2 mb-1">Additional authorizations <span class="text-caption text-medium-emphasis">(optional — "if authorized")</span></div>
            <v-checkbox v-for="p in extraChoices" :key="p.key" v-model="form.extra_permissions" :value="p.key"
              :label="p.label" hide-details density="compact" />
          </div>

          <v-text-field v-if="!editing" v-model="form.password" type="text" label="Temporary password (optional)"
            hint="Leave blank to generate one automatically." persistent-hint variant="outlined" density="comfortable"
            class="mt-4" :error-messages="errors.password" />
        </v-card-text>
        <v-card-actions class="px-6 pb-5">
          <v-spacer />
          <v-btn variant="text" @click="dialog = false">Cancel</v-btn>
          <v-btn color="#0f1e3d" variant="flat" :loading="saving" @click="save">{{ editing ? 'Save changes' : 'Create account' }}</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Temporary password (shown once) -->
    <v-dialog :model-value="!!created" max-width="460" persistent>
      <v-card v-if="created" rounded="xl" class="pa-2">
        <v-card-title class="font-weight-bold">Temporary password</v-card-title>
        <v-card-text>
          <p class="mb-3">Give this password to <strong>{{ created.name }}</strong>. It is shown only once.</p>
          <v-text-field :model-value="created.password" readonly variant="outlined" density="comfortable" hide-details
            append-inner-icon="mdi-content-copy" @click:append-inner="copyPassword" />
        </v-card-text>
        <v-card-actions><v-spacer /><v-btn color="#0f1e3d" variant="flat" @click="created = null">Done</v-btn></v-card-actions>
      </v-card>
    </v-dialog>

    <v-snackbar v-model="toast.show" :color="toast.color" timeout="3000">{{ toast.text }}</v-snackbar>
  </div>
</template>

<style scoped>
.role-box { background: #f6f7fa; border-radius: 12px; }
.matrix-wrap { overflow-x: auto; }
.group-row td { background: #f4f2ed; font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: #0f1e3d; }
.sticky-col { position: sticky; left: 0; background: #fff; min-width: 230px; z-index: 1; }
.group-row .sticky-col { background: #f4f2ed; }
</style>