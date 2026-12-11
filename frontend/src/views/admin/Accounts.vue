<!-- src/views/admin/Accounts.vue -->
<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { useAuthStore } from '@/store/auth'
import {
  getAccountMeta, getAccounts, createAccount, updateAccount, lookupResidents,
  updateAccountStatus, resetAccountPassword, deleteAccount,
} from '@/api/userAccountApi'

const auth = useAuthStore()
const tab = ref('accounts')
const meta = ref({ roles: [], permissions: [], resident_link_required: false })
const rows = ref([])
const total = ref(0)
const loading = ref(false)
const search = ref('')
const type = ref('all') // all | backoffice | resident
const roleFilter = ref(null)
const toast = ref({ show: false, text: '', color: 'success' })
const notify = (text, color = 'success') => (toast.value = { show: true, text, color })

/* ---------- lookups ---------- */
const roleByKey = computed(() => Object.fromEntries(meta.value.roles.map((r) => [r.key, r])))
const permByKey = computed(() => Object.fromEntries(meta.value.permissions.map((p) => [p.key, p])))
const grantable = computed(() => meta.value.permissions.filter((p) => p.grantable))
const isAdmin = computed(() => auth.user?.role === 'admin')
const groupColor = { 'System': 'error', 'Barangay officials': 'primary', 'Health workers': 'success', 'Office': 'secondary', 'Resident': 'default' }

// Back-office roles an account can hold. Only a system administrator may hand out the administrator role.
const officeRoleItems = computed(() => meta.value.roles
  .filter((r) => !r.portal && (isAdmin.value || r.key !== 'admin'))
  .map((r) => ({ title: r.label, value: r.key, props: { subtitle: r.group } })))
const filterRoleItems = computed(() => meta.value.roles.map((r) => ({ title: r.label, value: r.key })))

/* ---------- list ---------- */
async function load() {
  loading.value = true
  try {
    const res = await getAccounts({
      type: type.value, search: search.value || undefined, role: roleFilter.value || undefined, per_page: 100,
    })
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
watch([type, roleFilter], load)
onMounted(async () => {
  meta.value = await getAccountMeta().catch(() => meta.value)
  load()
})

/* ---------- create / edit ---------- */
const dialog = ref(false)
const editing = ref(null)
const saving = ref(false)
const errors = ref({})
const formError = ref('')
const resident = ref(null)        // linked resident profile { id, name, number, purok }
const duplicate = ref(null)       // a picked resident who already has an account

const blank = () => ({ name: '', email: '', isResident: true, officeRoles: [], password: '', extra_permissions: [] })
const form = ref(blank())

function openCreate() {
  editing.value = null; form.value = blank(); resident.value = null; duplicate.value = null
  errors.value = {}; formError.value = ''; dialog.value = true
}
function openEdit(u) {
  editing.value = u
  form.value = {
    name: u.name, email: u.email, password: '',
    isResident: u.roles.includes('resident'),
    officeRoles: u.roles.filter((r) => !roleByKey.value[r]?.portal),
    extra_permissions: [...u.extra_permissions],
  }
  resident.value = u.resident; duplicate.value = null
  errors.value = {}; formError.value = ''; dialog.value = true
}

// Everything the chosen roles allow
const effectiveRoles = computed(() => [...(form.value.officeRoles ?? []), ...(form.value.isResident ? ['resident'] : [])])
const effectivePerms = computed(() => [...new Set(effectiveRoles.value.flatMap((r) => roleByKey.value[r]?.permissions ?? []))])
const extraChoices = computed(() => grantable.value.filter((p) => !effectivePerms.value.includes(p.key)))

watch(effectivePerms, (perms) => {
  form.value.extra_permissions = (form.value.extra_permissions ?? []).filter((k) => !perms.includes(k))
})

/* resident profile search */
const found = ref([])
const query = ref('')
const searching = ref(false)
const searchError = ref('')
let st
watch(query, (q) => {
  clearTimeout(st)
  searchError.value = ''
  if (!q || q.length < 2) return (found.value = [])
  st = setTimeout(async () => {
    searching.value = true
    try {
      found.value = await lookupResidents(q)
    } catch (e) {
      found.value = []
      searchError.value = e.response?.data?.message || 'Search failed. Check the server response for /admin/users/lookup.'
    } finally {
      searching.value = false
    }
  }, 300)
})

// Subtitle under each search result (works across Vuetify versions — no slot internals)
const residentItemProps = (r) => ({
  subtitle: r.account ? `Already has an account: ${r.account.email}` : `${r.purok || 'No purok'} · no account yet`,
})

function pickResident(r) {
  if (!r) return
  duplicate.value = null
  // A profile that already has an account: never create a second one
  if (r.account && r.account.id !== editing.value?.id) { duplicate.value = r; return }
  resident.value = { id: r.id, name: r.name, number: r.number, purok: r.purok }
  form.value.isResident = true
  if (!form.value.name) form.value.name = r.name
  query.value = ''
}

async function editExisting(account) {
  dialog.value = false
  const res = await getAccounts({ search: account.email, per_page: 5 })
  const u = res.data.find((x) => x.id === account.id)
  if (u) openEdit(u)
}

const created = ref(null) // { name, password }
const copyPassword = () => navigator.clipboard?.writeText(created.value.password).then(() => notify('Copied.'))

async function save() {
  errors.value = {}; formError.value = ''
  if (!effectiveRoles.value.length && !resident.value) {
    formError.value = 'Choose at least one role: Resident, or a barangay role.'
    return
  }
  saving.value = true
  const payload = {
    name: form.value.name, email: form.value.email, password: form.value.password || undefined,
    roles: effectiveRoles.value, resident_id: resident.value?.id ?? null,
    extra_permissions: form.value.extra_permissions,
  }
  try {
    if (editing.value) {
      await updateAccount(editing.value.id, payload)
      notify('Account updated.')
    } else {
      const res = await createAccount(payload)
      notify('Account created.')
      if (res.temporary_password) created.value = { name: res.data.name, password: res.temporary_password }
    }
    dialog.value = false
    load()
  } catch (e) {
    errors.value = e.response?.data?.errors || {}
    formError.value = e.response?.data?.errors?.resident_id?.[0] || e.response?.data?.message || 'Could not save the account.'
  } finally {
    saving.value = false
  }
}

/* ---------- row actions ---------- */
const isActive = (u) => u.is_active !== false

async function toggleStatus(u) {
  try {
    await updateAccountStatus(u.id, !isActive(u))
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
        <v-btn-toggle v-model="type" mandatory density="comfortable" color="#0f1e3d" divided variant="outlined">
          <v-btn value="all" size="small">All</v-btn>
          <v-btn value="backoffice" size="small">Barangay roles</v-btn>
          <v-btn value="resident" size="small">Residents only</v-btn>
        </v-btn-toggle>
        <v-text-field v-model="search" placeholder="Search name or email..." prepend-inner-icon="mdi-magnify"
          variant="outlined" density="compact" hide-details bg-color="white" style="max-width:280px" />
        <v-select v-model="roleFilter" :items="filterRoleItems" label="Any role" clearable variant="outlined"
          density="compact" hide-details bg-color="white" style="max-width:220px" />
        <div class="text-body-2 text-medium-emphasis">{{ total }} accounts</div>
        <v-spacer />
        <v-btn color="#0f1e3d" prepend-icon="mdi-account-plus-outline" @click="openCreate">New account</v-btn>
      </div>

      <v-card rounded="xl" elevation="0" border>
        <v-table>
          <thead>
            <tr><th>Name</th><th>Roles</th><th>Resident profile</th><th>Extra authorizations</th><th>Status</th><th class="text-right">Actions</th></tr>
          </thead>
          <tbody>
            <tr v-if="loading"><td colspan="6" class="text-center pa-8"><v-progress-circular indeterminate size="28" /></td></tr>
            <tr v-else-if="!rows.length"><td colspan="6" class="text-center pa-8 text-medium-emphasis">No accounts found.</td></tr>
            <tr v-for="u in rows" v-else :key="u.id">
              <td>
                <div class="font-weight-medium">{{ u.name }}<span v-if="u.id === auth.user?.id" class="text-caption text-medium-emphasis"> (you)</span></div>
                <div class="text-caption text-medium-emphasis">{{ u.email }}</div>
              </td>
              <td>
                <v-chip v-for="r in u.roles" :key="r" size="small" class="mr-1 mb-1" variant="tonal"
                  :color="groupColor[roleByKey[r]?.group] || 'default'">{{ roleByKey[r]?.label || r }}</v-chip>
              </td>
              <td>
                <template v-if="u.resident">{{ u.resident.name }} <span class="text-caption text-medium-emphasis">{{ u.resident.number }}</span></template>
                <span v-else class="text-medium-emphasis">—</span>
              </td>
              <td>
                <template v-if="u.extra_permissions.length">
                  <v-chip v-for="k in u.extra_permissions" :key="k" size="x-small" class="mr-1 mb-1">{{ permByKey[k]?.label || k }}</v-chip>
                </template>
                <span v-else class="text-medium-emphasis">—</span>
              </td>
              <td><v-chip size="small" :color="isActive(u) ? 'success' : 'grey'" variant="tonal">{{ isActive(u) ? 'Active' : 'Inactive' }}</v-chip></td>
              <td class="text-right">
                <v-menu>
                  <template #activator="{ props }"><v-btn v-bind="props" icon="mdi-dots-vertical" size="small" variant="text" /></template>
                  <v-list density="compact">
                    <v-list-item prepend-icon="mdi-pencil-outline" title="Edit roles & profile" @click="openEdit(u)" />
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
        <v-table density="compact">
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
                  <v-icon v-if="r.permissions.includes(p.key)" size="18" color="success">mdi-check-circle</v-icon>
                  <span v-else class="text-disabled">—</span>
                </td>
              </tr>
            </template>
          </tbody>
        </v-table>
      </div>
      <div class="text-caption text-medium-emphasis pa-4">
        An account can hold several roles at once; it gets everything each role allows. <v-icon size="12">mdi-key-outline</v-icon> marks features
        that can also be granted to a single account ("if authorized"). Role access is set in the backend <code>config/permissions.php</code>.
      </div>
    </v-card>

    <!-- ───────────── Create / edit dialog ───────────── -->
    <v-dialog v-model="dialog" max-width="660" persistent scrollable>
      <v-card rounded="xl">
        <v-card-title class="pt-5 px-6 font-weight-bold">{{ editing ? 'Edit account' : 'New account' }}</v-card-title>
        <v-card-text class="px-6">
          <v-alert v-if="formError" type="error" variant="tonal" density="compact" class="mb-4">{{ formError }}</v-alert>

          <!-- 1. Person -->
          <div class="text-subtitle-2 mb-2">1 · Who is this?</div>
          <v-alert v-if="resident" type="success" variant="tonal" density="compact" class="mb-3" icon="mdi-account-check-outline">
            Linked to resident profile <strong>{{ resident.name }}</strong> ({{ resident.number }}<span v-if="resident.purok">, {{ resident.purok }}</span>)
            <template v-if="!(editing && meta.resident_link_required)" #append><v-btn size="x-small" variant="text" @click="resident = null">Unlink</v-btn></template>
          </v-alert>
          <v-autocomplete v-else v-model:search="query" :items="found" :loading="searching" no-filter clearable
            :no-data-text="query?.length >= 2 && !searching ? 'No resident found' : 'Type at least 2 letters'"
            return-object :item-title="(r) => `${r.name} (${r.number})`" label="Link a resident profile (optional)"
            hint="If this person already lives in the barangay, link their profile so there is only ever one account for them."
            persistent-hint prepend-inner-icon="mdi-account-search" variant="outlined" density="comfortable"
            :error-messages="searchError" :item-props="residentItemProps" @update:model-value="pickResident">
          </v-autocomplete>

          <v-alert v-if="duplicate" type="warning" variant="tonal" density="compact" class="my-3">
            <strong>{{ duplicate.name }}</strong> already has an account ({{ duplicate.account.email }}). Add the new role to that account instead of creating a second one.
            <template #append><v-btn size="small" variant="outlined" @click="editExisting(duplicate.account)">Edit that account</v-btn></template>
          </v-alert>

          <v-row dense class="mt-2">
            <v-col cols="12" sm="6"><v-text-field v-model="form.name" label="Full name" variant="outlined" density="comfortable" :error-messages="errors.name" /></v-col>
            <v-col cols="12" sm="6"><v-text-field v-model="form.email" type="email" label="Email (login)" variant="outlined" density="comfortable" :error-messages="errors.email" /></v-col>
          </v-row>

          <!-- 2. Roles -->
          <div class="text-subtitle-2 mt-2 mb-2">2 · Roles on this one account</div>
          <v-switch v-model="form.isResident" color="#0f1e3d" inset hide-details density="compact"
            label="Resident — can use resident services (document requests, appointments, request status)" />
          <v-select v-model="form.officeRoles" :items="officeRoleItems" multiple chips closable-chips clearable
            label="Barangay roles (optional)" hint="Official, health worker or staff role. Pick more than one if the person holds several."
            persistent-hint variant="outlined" density="comfortable" class="mt-3" :error-messages="errors.roles" />

          <v-expand-transition>
            <div v-if="effectivePerms.length" class="role-box pa-4 mt-3">
              <div class="text-caption text-medium-emphasis mb-2">This account will be able to:</div>
              <v-chip v-for="k in effectivePerms" :key="k" size="x-small" class="mr-1 mb-1" variant="tonal">{{ permByKey[k]?.label || k }}</v-chip>
            </div>
          </v-expand-transition>

          <div v-if="extraChoices.length" class="mt-4">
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