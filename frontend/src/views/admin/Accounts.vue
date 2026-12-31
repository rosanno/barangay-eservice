<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { useAuthStore } from '@/store/auth'
import {
  getAccountMeta, getAccounts, createAccount, updateAccount, lookupResidents,
  updateAccountStatus, resetAccountPassword, deleteAccount,
} from '@/api/userAccountApi'
import UserAvatar from '@/components/UserAvatar.vue'

const auth = useAuthStore()
const tab = ref('accounts')
const meta = ref({ roles: [], permissions: [], resident_link_required: false })
const rows = ref([])
const total = ref(0)
const loading = ref(true)
const search = ref('')
const type = ref('all') // all | backoffice | resident
const roleFilter = ref('all')
const toast = ref({ show: false, text: '', color: 'success' })
const notify = (text, color = 'success') => (toast.value = { show: true, text, color })

const tableColumns = ['Name', 'Roles', 'Resident profile', 'Extra authorizations', 'Status', '']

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
const filterRoleItems = computed(() => [
  { title: 'All roles', value: 'all' },
  ...meta.value.roles.map((r) => ({ title: r.label, value: r.key })),
])

const hasFilters = computed(() => !!search.value || type.value !== 'all' || roleFilter.value !== 'all')
const emptyText = computed(() => (hasFilters.value ? 'No accounts match these filters.' : 'No accounts yet.'))

/* ---------- list ---------- */
async function load() {
  loading.value = true
  try {
    const res = await getAccounts({
      type: type.value,
      search: search.value || undefined,
      role: roleFilter.value === 'all' ? undefined : roleFilter.value,
      per_page: 100,
    })
    rows.value = res.data
    total.value = res.total
  } catch {
    rows.value = []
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
    <!-- ─── Header + filters ─────────────────────────────────────── -->
    <div class="d-flex flex-wrap align-center justify-space-between mb-4 ga-3">
      <div>
        <div class="d-flex align-center">
          <v-icon icon="mdi-account-key-outline" size="16" style="color: #f5a623; margin-right: 7px" />
          <span style="font-size: 14px; font-weight: 600; color: #1a1a1a">User accounts</span>
        </div>
        <p style="font-size: 11px; color: #aaa; margin: 2px 0 0 23px">{{ total }} total</p>
      </div>

      <div v-if="tab === 'accounts'" class="d-flex flex-wrap align-center ga-2">
        <v-btn-toggle
          v-model="type"
          mandatory
          divided
          variant="outlined"
          color="#0f1e3d"
          density="compact"
          class="type-toggle"
        >
          <v-btn value="all">All</v-btn>
          <v-btn value="backoffice">Barangay roles</v-btn>
          <v-btn value="resident">Residents only</v-btn>
        </v-btn-toggle>
        <v-text-field
          v-model="search"
          density="compact"
          variant="outlined"
          placeholder="Search name or email"
          prepend-inner-icon="mdi-magnify"
          hide-details
          class="filter-input"
          style="width: 250px"
        />
        <v-select
          v-model="roleFilter"
          :items="filterRoleItems"
          item-title="title"
          item-value="value"
          density="compact"
          variant="outlined"
          hide-details
          class="filter-input"
          style="width: 190px"
          :menu-props="{ contentClass: 'filter-select-menu' }"
        />
        <v-btn
          variant="flat"
          color="#0f1e3d"
          prepend-icon="mdi-account-plus-outline"
          class="new-btn"
          @click="openCreate"
        >
          New account
        </v-btn>
      </div>
    </div>

    <v-tabs v-model="tab" color="#0f1e3d" density="compact" class="page-tabs mb-4">
      <v-tab value="accounts">Accounts</v-tab>
      <v-tab value="matrix">Roles &amp; access</v-tab>
    </v-tabs>

    <!-- ───────────── Accounts ───────────── -->
    <v-card
      v-if="tab === 'accounts'"
      variant="flat"
      style="background: #ffffff; border-radius: 10px; box-shadow: none"
    >
      <v-card-text class="px-5 pt-5 pb-5">
        <div v-if="loading" class="d-flex justify-center py-10">
          <v-progress-circular indeterminate size="24" color="#0f1e3d" />
        </div>

        <p v-else-if="!rows.length" style="font-size: 13px; color: #999; padding: 32px 20px">
          {{ emptyText }}
        </p>

        <v-table v-else density="comfortable">
          <thead>
            <tr>
              <th
                v-for="col in tableColumns"
                :key="col || 'actions'"
                class="table-head"
                :class="{ 'table-head--actions': !col }"
              >
                {{ col }}
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="u in rows" :key="u.id" class="table-row">
              <td style="padding: 12px 5px">
                <div class="d-flex align-center ga-3">
                  <UserAvatar :user-id="u.id" :name="u.name" :has-photo="u.has_photo" />
                  <div>
                    <div style="font-size: 13px; font-weight: 500; color: #1a1a1a">
                      {{ u.name }}<span v-if="u.id === auth.user?.id" style="font-size: 11px; color: #999"> (you)</span>
                    </div>
                    <div style="font-size: 11px; color: #999">{{ u.email }}</div>
                  </div>
                </div>
              </td>
              <td style="padding: 12px 8px">
                <v-chip
                  v-for="r in u.roles"
                  :key="r"
                  size="small"
                  variant="tonal"
                  class="mr-1 my-1 small-chip"
                  :color="groupColor[roleByKey[r]?.group] || 'default'"
                >
                  {{ roleByKey[r]?.label || r }}
                </v-chip>
              </td>
              <td style="font-size: 12px; color: #666; padding: 12px 8px">
                <template v-if="u.resident">
                  {{ u.resident.name }}
                  <span style="font-size: 11px; color: #999">{{ u.resident.number }}</span>
                </template>
                <span v-else>—</span>
              </td>
              <td style="padding: 12px 8px">
                <template v-if="u.extra_permissions.length">
                  <span v-for="k in u.extra_permissions" :key="k" class="info-chip mr-1 my-1">
                    {{ permByKey[k]?.label || k }}
                  </span>
                </template>
                <span v-else style="font-size: 12px; color: #666">—</span>
              </td>
              <td style="padding: 12px 8px">
                <span class="status-chip" :class="isActive(u) ? 'status-chip--active' : 'status-chip--inactive'">
                  {{ isActive(u) ? 'Active' : 'Inactive' }}
                </span>
              </td>

              <!-- Actions -->
              <td class="actions-cell">
                <div class="row-actions">
                  <v-menu location="bottom end" content-class="row-menu">
                    <template #activator="{ props }">
                      <v-btn
                        v-bind="props"
                        icon="mdi-dots-vertical"
                        variant="text"
                        density="comfortable"
                        class="action-btn"
                        aria-label="More actions"
                      />
                    </template>
                    <v-list density="compact">
                      <v-list-item prepend-icon="mdi-pencil-outline" @click="openEdit(u)">
                        <v-list-item-title>Edit roles &amp; profile</v-list-item-title>
                      </v-list-item>
                      <v-list-item prepend-icon="mdi-lock-reset" @click="resetPassword(u)">
                        <v-list-item-title>Reset password</v-list-item-title>
                      </v-list-item>
                      <template v-if="u.id !== auth.user?.id">
                        <v-list-item
                          :prepend-icon="isActive(u) ? 'mdi-account-off-outline' : 'mdi-account-check-outline'"
                          @click="toggleStatus(u)"
                        >
                          <v-list-item-title>
                            {{ isActive(u) ? 'Deactivate' : 'Activate' }}
                          </v-list-item-title>
                        </v-list-item>
                        <v-list-item prepend-icon="mdi-delete-outline" base-color="error" @click="remove(u)">
                          <v-list-item-title>Delete</v-list-item-title>
                        </v-list-item>
                      </template>
                    </v-list>
                  </v-menu>
                </div>
              </td>
            </tr>
          </tbody>
        </v-table>
      </v-card-text>
    </v-card>

    <!-- ───────────── Roles & access matrix ───────────── -->
    <v-card v-else variant="flat" style="background: #ffffff; border-radius: 10px; box-shadow: none">
      <v-card-text class="px-5 pt-5 pb-5">
        <div class="matrix-wrap">
          <v-table density="compact">
            <thead>
              <tr>
                <th class="table-head sticky-col">Feature</th>
                <th v-for="r in meta.roles" :key="r.key" class="table-head text-center" style="min-width: 96px">
                  <div style="font-size: 11px; font-weight: 600; color: #1a1a1a">
                    {{ r.label.replace(/ \(.*\)/, '') }}
                  </div>
                  <div style="font-size: 10.5px; color: #999">{{ r.group }}</div>
                </th>
              </tr>
            </thead>
            <tbody>
              <template v-for="[group, perms] in matrixGroups" :key="group">
                <tr class="group-row"><td :colspan="meta.roles.length + 1">{{ group }}</td></tr>
                <tr v-for="p in perms" :key="p.key" class="table-row">
                  <td class="sticky-col" style="font-size: 12px; color: #1a1a1a">
                    {{ p.label }}
                    <v-icon
                      v-if="p.grantable"
                      icon="mdi-key-outline"
                      size="12"
                      style="color: #f5a623; margin-left: 4px"
                      title="Can be granted to an individual account"
                    />
                  </td>
                  <td v-for="r in meta.roles" :key="r.key" class="text-center">
                    <v-icon v-if="r.permissions.includes(p.key)" size="16" color="#27ae60">mdi-check-circle</v-icon>
                    <span v-else style="color: #ccc">—</span>
                  </td>
                </tr>
              </template>
            </tbody>
          </v-table>
        </div>
        <p style="font-size: 11px; color: #999; margin: 16px 0 0; line-height: 1.5">
          An account can hold several roles at once; it gets everything each role allows.
          <v-icon icon="mdi-key-outline" size="11" style="color: #f5a623" /> marks features that can also be
          granted to a single account ("if authorized"). Role access is set in the backend
          <code>config/permissions.php</code>.
        </p>
      </v-card-text>
    </v-card>

    <!-- ───────────── Create / edit dialog ───────────── -->
    <v-dialog v-model="dialog" max-width="660" persistent scrollable>
      <v-card style="border-radius: 10px">
        <v-card-title style="font-size: 15px; font-weight: 600; padding: 18px 24px 4px">
          {{ editing ? 'Edit account' : 'New account' }}
        </v-card-title>
        <v-card-text class="px-6 pt-3">
          <v-alert
            v-if="formError"
            type="error" variant="tonal" density="compact" class="mb-4" style="font-size: 12.5px"
          >{{ formError }}</v-alert>

          <!-- 1. Person -->
          <p class="section-label">1 · Who is this?</p>

          <v-alert
            v-if="resident"
            type="success" variant="tonal" density="compact" class="mb-3" style="font-size: 12.5px"
            icon="mdi-account-check-outline"
          >
            Linked to resident profile <strong>{{ resident.name }}</strong>
            ({{ resident.number }}<span v-if="resident.purok">, {{ resident.purok }}</span>)
            <template v-if="!(editing && meta.resident_link_required)" #append>
              <v-btn size="x-small" variant="text" style="text-transform: none" @click="resident = null">Unlink</v-btn>
            </template>
          </v-alert>

          <div v-else class="field-block">
            <label class="field-label">Link a resident profile (optional)</label>
            <v-autocomplete
              v-model:search="query"
              :items="found"
              :loading="searching"
              no-filter
              clearable
              return-object
              :item-title="(r) => `${r.name} (${r.number})`"
              :item-props="residentItemProps"
              :no-data-text="query?.length >= 2 && !searching ? 'No resident found' : 'Type at least 2 letters'"
              placeholder="Search resident by name"
              prepend-inner-icon="mdi-account-search"
              variant="outlined"
              density="compact"
              hide-details="auto"
              class="filter-input"
              :error-messages="searchError"
              @update:model-value="pickResident"
            />
            <p class="field-hint">
              If this person already lives in the barangay, link their profile so there is only ever one account for them.
            </p>
          </div>

          <v-alert
            v-if="duplicate"
            type="warning" variant="tonal" density="compact" class="mb-3" style="font-size: 12.5px"
          >
            <strong>{{ duplicate.name }}</strong> already has an account ({{ duplicate.account.email }}).
            Add the new role to that account instead of creating a second one.
            <template #append>
              <v-btn size="small" variant="outlined" style="text-transform: none" @click="editExisting(duplicate.account)">
                Edit that account
              </v-btn>
            </template>
          </v-alert>

          <v-row dense>
            <v-col cols="12" sm="6">
              <div class="field-block">
                <label class="field-label">Full name</label>
                <v-text-field
                  v-model="form.name"
                  variant="outlined" density="compact" hide-details="auto" class="filter-input"
                  :error-messages="errors.name"
                />
              </div>
            </v-col>
            <v-col cols="12" sm="6">
              <div class="field-block">
                <label class="field-label">Email (login)</label>
                <v-text-field
                  v-model="form.email"
                  type="email"
                  variant="outlined" density="compact" hide-details="auto" class="filter-input"
                  :error-messages="errors.email"
                />
              </div>
            </v-col>
          </v-row>

          <!-- 2. Roles -->
          <p class="section-label mt-2">2 · Roles on this one account</p>

          <v-switch
            v-model="form.isResident"
            color="#0f1e3d"
            inset
            hide-details
            density="compact"
            class="compact-check"
            label="Resident — can use resident services (document requests, appointments, request status)"
          />

          <div class="field-block mt-3">
            <label class="field-label">Barangay roles (optional)</label>
            <v-select
              v-model="form.officeRoles"
              :items="officeRoleItems"
              multiple
              chips
              closable-chips
              clearable
              variant="outlined"
              density="compact"
              hide-details="auto"
              class="filter-input"
              :error-messages="errors.roles"
            />
            <p class="field-hint">
              Official, health worker or staff role. Pick more than one if the person holds several.
            </p>
          </div>

          <v-expand-transition>
            <div v-if="effectivePerms.length" class="role-box">
              <div style="font-size: 11px; color: #999; margin-bottom: 8px">This account will be able to:</div>
              <span v-for="k in effectivePerms" :key="k" class="info-chip mr-1 mb-1">
                {{ permByKey[k]?.label || k }}
              </span>
            </div>
          </v-expand-transition>

          <div v-if="extraChoices.length" class="mt-4">
            <p class="section-label" style="margin-bottom: 4px">
              Additional authorizations
              <span style="font-weight: 400; color: #999">(optional — "if authorized")</span>
            </p>
            <v-checkbox
              v-for="p in extraChoices"
              :key="p.key"
              v-model="form.extra_permissions"
              :value="p.key"
              :label="p.label"
              hide-details
              density="compact"
              class="compact-check"
            />
          </div>

          <div v-if="!editing" class="field-block mt-4">
            <label class="field-label">Temporary password (optional)</label>
            <v-text-field
              v-model="form.password"
              type="text"
              variant="outlined" density="compact" hide-details="auto" class="filter-input"
              :error-messages="errors.password"
            />
            <p class="field-hint">Leave blank to generate one automatically.</p>
          </div>
        </v-card-text>

        <v-card-actions class="px-6 pb-4 pt-2">
          <v-spacer />
          <v-btn variant="text" class="dialog-btn" @click="dialog = false">Cancel</v-btn>
          <v-btn color="#0f1e3d" variant="flat" class="dialog-btn" :loading="saving" @click="save">
            {{ editing ? 'Save changes' : 'Create account' }}
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Temporary password (shown once) -->
    <v-dialog :model-value="!!created" max-width="440" persistent>
      <v-card v-if="created" style="border-radius: 10px">
        <v-card-title style="font-size: 15px; font-weight: 600; padding: 18px 24px 4px">
          Temporary password
        </v-card-title>
        <v-card-text class="px-6 pb-2">
          <p style="font-size: 12.5px; color: #666; margin: 0 0 14px; line-height: 1.5">
            Give this password to
            <strong style="color: #1a1a1a; font-weight: 500">{{ created.name }}</strong>.
            It is shown only once.
          </p>
          <div class="field-block" style="margin-bottom: 0">
            <label class="field-label">Password</label>
            <v-text-field
              :model-value="created.password"
              readonly
              variant="outlined"
              density="compact"
              hide-details
              class="filter-input"
              append-inner-icon="mdi-content-copy"
              @click:append-inner="copyPassword"
            />
          </div>
        </v-card-text>
        <v-card-actions class="px-6 pb-4 pt-2">
          <v-spacer />
          <v-btn color="#0f1e3d" variant="flat" class="dialog-btn" @click="created = null">Done</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-snackbar v-model="toast.show" :color="toast.color" timeout="3000">{{ toast.text }}</v-snackbar>
  </div>
</template>

<style scoped>
/* ── Filters / fields ── */
.filter-input :deep(.v-field__input),
.filter-input :deep(input),
.filter-input :deep(.v-select__selection-text),
.filter-input :deep(.v-field__prepend-inner .v-icon) {
  font-size: 12.5px;
}

.filter-input :deep(.v-field__input) {
  min-height: 36px;
}

.field-block {
  margin-bottom: 16px;
}

.field-label {
  display: block;
  font-size: 12px;
  font-weight: 500;
  color: #555;
  margin-bottom: 6px;
}

.field-hint {
  font-size: 11px;
  color: #999;
  margin: 6px 0 0;
  line-height: 1.4;
}

.section-label {
  font-size: 12px;
  font-weight: 600;
  color: #1a1a1a;
  margin: 0 0 10px;
}

.compact-check :deep(.v-label) {
  font-size: 12.5px;
  opacity: 1;
  color: #444;
}

/* ── Buttons ── */
.new-btn {
  height: 36px;
  font-size: 12.5px;
  font-weight: 500;
  letter-spacing: 0;
  text-transform: none;
  border-radius: 8px;
}

.dialog-btn {
  height: 34px;
  font-size: 12.5px;
  font-weight: 500;
  letter-spacing: 0;
  text-transform: none;
  border-radius: 8px;
}

.type-toggle {
  height: 36px;
  border-radius: 8px;
}

.type-toggle :deep(.v-btn) {
  font-size: 12px;
  font-weight: 500;
  letter-spacing: 0;
  text-transform: none;
}

/* ── Tabs ── */
.page-tabs :deep(.v-tab) {
  font-size: 12.5px;
  font-weight: 500;
  letter-spacing: 0;
  text-transform: none;
}

/* ── Table ── */
.table-head {
  font-size: 11px;
  font-weight: 500;
  color: #999;
  border-bottom: 1px solid #f0ede3;
  padding: 0 8px 8px;
  text-transform: none;
  letter-spacing: 0;
  text-align: left;
}

.table-head--actions {
  width: 60px;
}

.table-row td {
  vertical-align: middle;
  border-bottom: 1px solid #f2f2f2;
}

.table-row:last-child td {
  border-bottom: none;
}

.table-row:hover {
  background: #fafbfc;
}

/* ── Chips ── */
.small-chip {
  font-size: 11px;
  font-weight: 500;
}

.status-chip {
  display: inline-block;
  font-size: 11px;
  font-weight: 500;
  padding: 3px 10px;
  border-radius: 999px;
  white-space: nowrap;
}

.status-chip--active {
  background: #e8f5e9;
  color: #27ae60;
}

.status-chip--inactive {
  background: #f1f3f7;
  color: #666;
}

.info-chip {
  display: inline-block;
  font-size: 11px;
  color: #1a1a1a;
  background: #f7f5f0;
  padding: 3px 10px;
  border-radius: 999px;
}

/* ── Row actions ── */
.actions-cell {
  padding: 8px 5px;
  width: 60px;
}

.row-actions {
  display: flex;
  align-items: center;
  justify-content: flex-end;
}

.action-btn {
  width: 28px;
  height: 28px;
  border-radius: 8px;
  color: #8a8f98;
  transition: background 0.15s, color 0.15s;
}

.action-btn :deep(.v-icon) {
  font-size: 16px;
}

.action-btn:hover {
  background: #f1f3f7;
  color: #0f1e3d;
}

/* ── Dialog ── */
.role-box {
  background: #f7f5f0;
  border-radius: 10px;
  padding: 14px 16px;
  margin-top: 12px;
}

/* ── Access matrix ── */
.matrix-wrap {
  overflow-x: auto;
}

.group-row td {
  background: #f7f5f0;
  font-weight: 600;
  font-size: 11px;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: #0f1e3d;
  padding: 8px;
}

.sticky-col {
  position: sticky;
  left: 0;
  background: #fff;
  min-width: 230px;
  z-index: 1;
}

.group-row .sticky-col {
  background: #f7f5f0;
}
</style>

<!-- not scoped: the menu is rendered outside this component -->
<style>
.row-menu .v-list {
  padding: 4px 0;
}
.row-menu .v-list-item.v-list-item {
  min-height: 30px;
  padding: 2px 12px;
}
.row-menu .v-list-item-title {
  font-size: 12px;
}
.row-menu .v-list-item__prepend > .v-icon {
  font-size: 16px;
}
.row-menu .v-list-item__prepend > .v-icon ~ .v-list-item__spacer {
  width: 8px;
}
</style>