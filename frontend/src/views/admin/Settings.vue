<script setup>
import { ref, computed, onMounted } from 'vue'
import { fetchBarangaySettings, updateBarangaySettings } from '@/api/adminSettings'
import { fetchAdminDocumentTypes, createDocumentType, updateDocumentType } from '@/api/adminDocumentTypes'
import { useBarangay } from '@/composables/useBarangay'

const { loadBarangay } = useBarangay()

const tab = ref('info')
const toast = ref({ show: false, text: '', color: 'success' })
const notify = (text, color = 'success') => (toast.value = { show: true, text, color })

/* ---------- Barangay information ---------- */
const infoLoading = ref(true)
const infoSaving = ref(false)
const infoErrors = ref({})
const infoForm = ref({ name: '', address: '', contact_number: '', email: '', office_hours: '' })

async function loadInfo() {
  infoLoading.value = true
  try {
    const data = await fetchBarangaySettings()
    infoForm.value = {
      name: data.name || '',
      address: data.address || '',
      contact_number: data.contact_number || '',
      email: data.email || '',
      office_hours: data.office_hours || '',
    }
  } catch {
    notify('Failed to load barangay information.', 'error')
  } finally {
    infoLoading.value = false
  }
}

async function saveInfo() {
  infoErrors.value = {}
  infoSaving.value = true
  try {
    await updateBarangaySettings({ ...infoForm.value })
    // Refresh the sidebar and the form with what was saved
    await Promise.all([loadBarangay(), loadInfo()])
    notify('Barangay information updated.')
  } catch (e) {
    infoErrors.value = e.response?.data?.errors || {}
    notify(e.response?.data?.message || 'Could not save changes.', 'error')
  } finally {
    infoSaving.value = false
  }
}

/* ---------- Document types: list ---------- */
const tableColumns = ['Name', 'Code', 'Fee', 'Processing', 'Status', '']
const types = ref([])
const typesLoading = ref(true)
const typeSearch = ref('')

const filteredTypes = computed(() => {
  const term = (typeSearch.value || '').trim().toLowerCase()
  if (!term) return types.value
  return types.value.filter((t) => t.name.toLowerCase().includes(term) || t.code.toLowerCase().includes(term))
})
const emptyText = computed(() => (typeSearch.value ? 'No document types match that search.' : 'No document types yet.'))
const isActive = (t) => t.is_active !== false

async function loadTypes() {
  typesLoading.value = true
  try {
    types.value = await fetchAdminDocumentTypes()
  } catch {
    types.value = []
    notify('Failed to load document types.', 'error')
  } finally {
    typesLoading.value = false
  }
}

/* ---------- Document types: create / edit ---------- */
const dialog = ref(false)
const editing = ref(null)
const saving = ref(false)
const errors = ref({})
const formError = ref('')

const blank = () => ({ code: '', name: '', description: '', fee: 0, processing_days: 1, is_active: true })
const form = ref(blank())
const requirementsText = ref('')

const canSubmit = computed(
  () => form.value.code.trim() && form.value.name.trim() && form.value.fee >= 0 && form.value.processing_days >= 1
)

function openCreate() {
  editing.value = null
  form.value = blank()
  requirementsText.value = ''
  errors.value = {}; formError.value = ''
  dialog.value = true
}
function openEdit(t) {
  editing.value = t
  form.value = {
    code: t.code,
    name: t.name,
    description: t.description || '',
    fee: Number(t.fee),
    processing_days: t.processing_days,
    is_active: isActive(t),
  }
  requirementsText.value = (t.requirements || []).join('\n')
  errors.value = {}; formError.value = ''
  dialog.value = true
}

async function save() {
  errors.value = {}; formError.value = ''
  saving.value = true
  const payload = {
    ...form.value,
    requirements: requirementsText.value.split('\n').map((l) => l.trim()).filter(Boolean),
  }
  try {
    if (editing.value) {
      await updateDocumentType(editing.value.id, payload)
      notify('Document type updated.')
    } else {
      await createDocumentType(payload)
      notify('Document type created.')
    }
    dialog.value = false
    loadTypes()
  } catch (e) {
    errors.value = e.response?.data?.errors || {}
    formError.value =
      e.response?.data?.message ||
      Object.values(e.response?.data?.errors || {})[0]?.[0] ||
      'Could not save this document type.'
  } finally {
    saving.value = false
  }
}

async function toggleStatus(t) {
  try {
    await updateDocumentType(t.id, { ...t, fee: Number(t.fee), is_active: !isActive(t) })
    notify(`${t.name} ${isActive(t) ? 'deactivated' : 'activated'}.`)
    loadTypes()
  } catch (e) {
    notify(e.response?.data?.message || 'Could not update this document type.', 'error')
  }
}

onMounted(() => {
  loadInfo()
  loadTypes()
})
</script>

<template>
  <div>
    <!-- ─── Header + filters ─────────────────────────────────────── -->
    <div class="d-flex flex-wrap align-center justify-space-between mb-4 ga-3">
      <div>
        <div class="d-flex align-center">
          <v-icon icon="mdi-cog-outline" size="16" style="color: #f5a623; margin-right: 7px" />
          <span style="font-size: 14px; font-weight: 600; color: #1a1a1a">Settings</span>
        </div>
        <p style="font-size: 11px; color: #aaa; margin: 2px 0 0 23px">
          {{ tab === 'info' ? 'Barangay profile' : `${types.length} document types` }}
        </p>
      </div>

      <div v-if="tab === 'types'" class="d-flex flex-wrap align-center ga-2">
        <v-text-field
          v-model="typeSearch"
          density="compact"
          variant="outlined"
          placeholder="Search name or code"
          prepend-inner-icon="mdi-magnify"
          hide-details
          clearable
          class="filter-input"
          style="width: 250px"
        />
        <v-btn
          variant="flat"
          color="#0f1e3d"
          prepend-icon="mdi-file-plus-outline"
          class="new-btn"
          @click="openCreate"
        >
          Add document type
        </v-btn>
      </div>
    </div>

    <v-tabs v-model="tab" color="#0f1e3d" density="compact" class="page-tabs mb-4">
      <v-tab value="info">Barangay information</v-tab>
      <v-tab value="types">Document types</v-tab>
    </v-tabs>

    <!-- ───────────── Barangay information ───────────── -->
    <v-card
      v-if="tab === 'info'"
      variant="flat"
      style="background: #ffffff; border-radius: 10px; box-shadow: none; max-width: 600px"
    >
      <v-card-text class="px-5 pt-5 pb-5">
        <div v-if="infoLoading" class="d-flex justify-center py-10">
          <v-progress-circular indeterminate size="24" color="#0f1e3d" />
        </div>

        <template v-else>
          <p class="section-label">Barangay profile</p>

          <div class="field-block">
            <label class="field-label">Barangay name <span class="req">*</span></label>
            <v-text-field
              v-model="infoForm.name"
              variant="outlined" density="compact" hide-details="auto" class="filter-input"
              :error-messages="infoErrors.name"
            />
          </div>
          <div class="field-block">
            <label class="field-label">Address</label>
            <v-text-field
              v-model="infoForm.address"
              variant="outlined" density="compact" hide-details="auto" class="filter-input"
              :error-messages="infoErrors.address"
            />
          </div>

          <v-row dense>
            <v-col cols="12" sm="6">
              <div class="field-block">
                <label class="field-label">Contact number</label>
                <v-text-field
                  v-model="infoForm.contact_number"
                  variant="outlined" density="compact" hide-details="auto" class="filter-input"
                  :error-messages="infoErrors.contact_number"
                />
              </div>
            </v-col>
            <v-col cols="12" sm="6">
              <div class="field-block">
                <label class="field-label">Email</label>
                <v-text-field
                  v-model="infoForm.email"
                  type="email"
                  variant="outlined" density="compact" hide-details="auto" class="filter-input"
                  :error-messages="infoErrors.email"
                />
              </div>
            </v-col>
          </v-row>

          <div class="field-block">
            <label class="field-label">Office hours</label>
            <v-text-field
              v-model="infoForm.office_hours"
              placeholder="e.g. Mon–Fri, 8:00 AM – 5:00 PM"
              variant="outlined" density="compact" hide-details="auto" class="filter-input"
              :error-messages="infoErrors.office_hours"
            />
            <p class="field-hint">Shown to residents on the portal and in appointment confirmations.</p>
          </div>

          <div class="d-flex justify-end mt-2">
            <v-btn
              color="#0f1e3d"
              variant="flat"
              class="dialog-btn"
              :loading="infoSaving"
              :disabled="!infoForm.name.trim()"
              @click="saveInfo"
            >
              Save changes
            </v-btn>
          </div>
        </template>
      </v-card-text>
    </v-card>

    <!-- ───────────── Document types ───────────── -->
    <v-card v-else variant="flat" style="background: #ffffff; border-radius: 10px; box-shadow: none">
      <v-card-text class="px-5 pt-5 pb-5">
        <div v-if="typesLoading" class="d-flex justify-center py-10">
          <v-progress-circular indeterminate size="24" color="#0f1e3d" />
        </div>

        <p v-else-if="!filteredTypes.length" style="font-size: 13px; color: #999; padding: 32px 20px">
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
            <tr v-for="t in filteredTypes" :key="t.id" class="table-row">
              <td style="padding: 12px 5px">
                <div style="font-size: 13px; font-weight: 500; color: #1a1a1a">{{ t.name }}</div>
                <div v-if="t.description" class="desc-line">{{ t.description }}</div>
              </td>
              <td style="padding: 12px 8px">
                <span class="info-chip">{{ t.code }}</span>
              </td>
              <td style="font-size: 12px; color: #666; padding: 12px 8px">
                {{ t.fee > 0 ? `₱${Number(t.fee).toFixed(2)}` : 'No fee' }}
              </td>
              <td style="font-size: 12px; color: #666; padding: 12px 8px">
                {{ t.processing_days }} {{ t.processing_days === 1 ? 'day' : 'days' }}
              </td>
              <td style="padding: 12px 8px">
                <span class="status-chip" :class="isActive(t) ? 'status-chip--active' : 'status-chip--inactive'">
                  {{ isActive(t) ? 'Active' : 'Inactive' }}
                </span>
              </td>

              <!-- Actions -->
              <td class="actions-cell">
                <div class="row-actions">
                  <v-menu>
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
                    <v-list density="compact" class="action-menu">
                      <v-list-item prepend-icon="mdi-pencil-outline" @click="openEdit(t)">
                        <v-list-item-title style="font-size: 13px">Edit</v-list-item-title>
                      </v-list-item>
                      <v-list-item
                        :prepend-icon="isActive(t) ? 'mdi-eye-off-outline' : 'mdi-eye-outline'"
                        @click="toggleStatus(t)"
                      >
                        <v-list-item-title style="font-size: 13px">
                          {{ isActive(t) ? 'Deactivate' : 'Activate' }}
                        </v-list-item-title>
                      </v-list-item>
                    </v-list>
                  </v-menu>
                </div>
              </td>
            </tr>
          </tbody>
        </v-table>
      </v-card-text>
    </v-card>

    <!-- ───────────── Create / edit dialog ───────────── -->
    <v-dialog v-model="dialog" max-width="520" persistent scrollable>
      <v-card style="border-radius: 10px">
        <v-card-title style="font-size: 15px; font-weight: 600; padding: 18px 24px 4px">
          {{ editing ? 'Edit document type' : 'Add document type' }}
        </v-card-title>
        <v-card-text class="px-6 pt-3">
          <v-alert
            v-if="formError"
            type="error" variant="tonal" density="compact" class="mb-4" style="font-size: 12.5px"
          >{{ formError }}</v-alert>

          <p class="section-label">1 · Details</p>

          <v-row dense>
            <v-col cols="12" sm="5">
              <div class="field-block">
                <label class="field-label">Code <span class="req">*</span></label>
                <v-text-field
                  v-model="form.code"
                  placeholder="BARANGAY_CLEARANCE"
                  variant="outlined" density="compact" hide-details="auto" class="filter-input"
                  :error-messages="errors.code"
                />
              </div>
            </v-col>
            <v-col cols="12" sm="7">
              <div class="field-block">
                <label class="field-label">Name <span class="req">*</span></label>
                <v-text-field
                  v-model="form.name"
                  variant="outlined" density="compact" hide-details="auto" class="filter-input"
                  :error-messages="errors.name"
                />
              </div>
            </v-col>
          </v-row>

          <div class="field-block">
            <label class="field-label">Description</label>
            <v-textarea
              v-model="form.description"
              rows="2"
              auto-grow
              variant="outlined" density="compact" hide-details="auto" class="filter-input"
              :error-messages="errors.description"
            />
          </div>

          <p class="section-label mt-2">2 · Fee &amp; processing</p>

          <v-row dense>
            <v-col cols="12" sm="6">
              <div class="field-block">
                <label class="field-label">Fee (₱) <span class="req">*</span></label>
                <v-text-field
                  v-model.number="form.fee"
                  type="number" min="0" step="0.01"
                  variant="outlined" density="compact" hide-details="auto" class="filter-input"
                  :error-messages="errors.fee"
                />
              </div>
            </v-col>
            <v-col cols="12" sm="6">
              <div class="field-block">
                <label class="field-label">Processing days <span class="req">*</span></label>
                <v-text-field
                  v-model.number="form.processing_days"
                  type="number" min="1"
                  variant="outlined" density="compact" hide-details="auto" class="filter-input"
                  :error-messages="errors.processing_days"
                />
              </div>
            </v-col>
          </v-row>

          <div class="field-block">
            <label class="field-label">Requirements</label>
            <v-textarea
              v-model="requirementsText"
              rows="3"
              auto-grow
              placeholder="Valid ID&#10;Proof of residency"
              variant="outlined" density="compact" hide-details="auto" class="filter-input"
              :error-messages="errors.requirements"
            />
            <p class="field-hint">One requirement per line.</p>
          </div>

          <p class="section-label mt-2">3 · Visibility</p>

          <v-switch
            v-model="form.is_active"
            color="#0f1e3d"
            inset
            hide-details
            density="compact"
            class="compact-check"
            label="Active — residents can request this document"
          />
        </v-card-text>

        <v-card-actions class="px-6 pb-4 pt-2">
          <v-spacer />
          <v-btn variant="text" class="dialog-btn" @click="dialog = false">Cancel</v-btn>
          <v-btn
            color="#0f1e3d"
            variant="flat"
            class="dialog-btn"
            :loading="saving"
            :disabled="!canSubmit"
            @click="save"
          >
            {{ editing ? 'Save changes' : 'Create' }}
          </v-btn>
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
.filter-input :deep(textarea),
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

.req {
  color: #c0392b;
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

.desc-line {
  font-size: 11px;
  color: #999;
  max-width: 320px;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* ── Chips ── */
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
  width: 32px;
  height: 32px;
  border-radius: 8px;
  color: #8a8f98;
  transition: background 0.15s, color 0.15s;
}

.action-btn :deep(.v-icon) {
  font-size: 18px;
}

.action-btn:hover {
  background: #f1f3f7;
  color: #0f1e3d;
}

.action-menu :deep(.v-list-item__prepend .v-icon) {
  font-size: 16px;
  opacity: 0.8;
}

.action-menu :deep(.v-list-item__prepend) {
  width: auto;
  margin-inline-end: 10px;
}

/* Vuetify adds a spacer element after the icon; remove it */
.action-menu :deep(.v-list-item__spacer) {
  width: 0;
}
</style>