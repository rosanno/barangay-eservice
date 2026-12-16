<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/store/auth'
import { getSurvey, saveSurvey, submitSurvey } from '@/api/householdSurveyApi'
import { useSurveyOptions, surveyStatusMeta } from '@/composables/useSurveyOptions'
import SurveyMemberDialog from '@/components/staff/SurveyMemberDialog.vue'
import SurveySummary from '@/components/staff/SurveySummary.vue'
import SurveyVerification from '@/components/staff/SurveyVerification.vue'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { options, load: loadOptions, label } = useSurveyOptions()

const id = route.params.id
const backTo = route.meta.backTo ?? '/staff/household-surveys' // admin route sets its own
const survey = ref(null) // server copy (status, notes, etc.)
const form = ref(null)   // editable copy
const step = ref(1)
const loading = ref(true)
const saving = ref(false)
const savedAt = ref(null)
const submitting = ref(false)
const submitErrors = ref([])
const toast = ref({ show: false, text: '', color: 'success' })

const memberDialog = ref(false)
const editingKey = ref(null)
const isVerifier = computed(() => auth.can('census.surveys.verify'))
const editable = computed(() =>
  survey.value && ['draft', 'needs_revision'].includes(survey.value.status) && survey.value.enumerator_id === auth.user?.id)

const steps = [
  { title: 'Household', value: 1 }, { title: 'Family members', value: 2 },
  { title: 'Demographics', value: 3 }, { title: 'Additional info', value: 4 }, { title: 'Review', value: 5 },
]

const yesNoItems = [{ title: 'Yes', value: true }, { title: 'No', value: false }]

const SECTION_FIELDS = [
  'household_number', 'head_name', 'address', 'purok', 'housing_type', 'ownership_status',
  'housing_condition', 'water_source', 'has_electricity', 'sanitation', 'extra_answers',
]

function hydrate(s) {
  survey.value = s
  form.value = {
    ...Object.fromEntries(SECTION_FIELDS.map((k) => [k, s[k] ?? (k === 'extra_answers' ? {} : null)])),
    members: s.members.map((m) => ({ ...m })),
  }
  step.value = s.current_step || 1
}

onMounted(async () => {
  try {
    await loadOptions()
    hydrate(await getSurvey(id))
  } catch (e) {
    toast.value = { show: true, text: e.response?.data?.message || 'Could not load survey.', color: 'error' }
  } finally {
    loading.value = false
  }
})

/* ---------- autosave ---------- */
let timer = null
let dirty = false
let ready = false

watch(form, () => {
  if (!ready || !editable.value) return
  dirty = true
  clearTimeout(timer)
  timer = setTimeout(flush, 1500)
}, { deep: true })
watch(loading, (v) => { if (!v) setTimeout(() => (ready = true), 0) })
watch(step, () => { if (ready && editable.value) { dirty = true; flush() } })

async function flush() {
  clearTimeout(timer)
  if (!dirty || !editable.value) return
  if (saving.value) { timer = setTimeout(flush, 500); return } // retry once the in-flight save ends
  dirty = false
  saving.value = true
  try {
    await saveSurvey(id, { ...form.value, current_step: step.value })
    savedAt.value = new Date()
  } catch (e) {
    dirty = true
    toast.value = { show: true, text: e.response?.data?.message || 'Autosave failed. Your changes are kept on this page.', color: 'error' }
  } finally {
    saving.value = false
  }
}
onBeforeUnmount(() => { if (dirty) flush() })

/* ---------- members ---------- */
const hasHead = computed(() => form.value?.members.some((m) => m.relationship === 'head' && m.client_key !== editingKey.value))
const editingMember = computed(() => form.value?.members.find((m) => m.client_key === editingKey.value) ?? null)
const memberName = (m) => `${m.first_name} ${m.last_name}`.trim() || 'New member'

function addMember() { editingKey.value = null; memberDialog.value = true }
function editMember(m) { editingKey.value = m.client_key; memberDialog.value = true }
function removeMember(m) {
  if (confirm(`Remove ${memberName(m)} from this household?`)) {
    form.value.members = form.value.members.filter((x) => x.client_key !== m.client_key)
  }
}
function onMemberSave(m) {
  const i = form.value.members.findIndex((x) => x.client_key === m.client_key)
  i >= 0 ? (form.value.members[i] = m) : form.value.members.push(m)
}

/* ---------- submit ---------- */
const stepFor = (key) => {
  if (/^members\.\d+\.(civil_status|education|employment_status|occupation)/.test(key)) return 3
  if (key.startsWith('members')) return 2
  if (['housing_condition', 'water_source', 'has_electricity', 'sanitation'].includes(key)) return 4
  return 1
}

async function submit() {
  submitErrors.value = []
  submitting.value = true
  try {
    clearTimeout(timer)
    while (saving.value) await new Promise((r) => setTimeout(r, 100)) // let any in-flight autosave finish
    dirty = true
    await flush() // then save the latest state before validating on the server
    if (dirty) throw { response: { data: { message: 'Could not save your latest changes. Please try again.' } } }
    await submitSurvey(id)
    toast.value = { show: true, text: 'Survey submitted for verification.', color: 'success' }
    setTimeout(() => router.push(backTo), 800)
  } catch (e) {
    const errs = e.response?.data?.errors
    submitErrors.value = errs
      ? Object.entries(errs).map(([key, msgs]) => ({ key, text: msgs[0], step: stepFor(key) }))
      : [{ key: 'x', text: e.response?.data?.message || 'Submit failed.', step: 5 }]
  } finally {
    submitting.value = false
  }
}

const savedLabel = computed(() =>
  saving.value ? 'Saving…' : savedAt.value ? `Saved ${savedAt.value.toLocaleTimeString()}` : 'Changes save automatically')
</script>

<template>
  <div style="max-width: 1000px; margin: 0 auto">
    <v-progress-linear v-if="loading" indeterminate color="#0f1e3d" />

    <template v-else-if="survey && form && options">
      <!-- ─── Header ───────────────────────────────────────────────── -->
      <div class="d-flex align-center mb-4 ga-3">
        <v-btn icon="mdi-arrow-left" variant="text" size="small" @click="router.push(backTo)" />
        <div>
          <div class="d-flex align-center">
            <v-icon icon="mdi-home-group" size="16" style="color: #f5a623; margin-right: 7px" />
            <span style="font-size: 14px; font-weight: 600; color: #1a1a1a">
              Household {{ survey.household_number || '' }} — {{ survey.campaign?.name }}
            </span>
            <span
              class="status-chip ml-3"
              :style="{ background: surveyStatusMeta[survey.status].bg, color: surveyStatusMeta[survey.status].fg }"
            >
              {{ surveyStatusMeta[survey.status].label }}
            </span>
          </div>
        </div>
        <v-spacer />
        <span v-if="editable" class="d-flex align-center" style="font-size: 11px; color: #aaa">
          <v-icon
            :icon="saving ? 'mdi-loading' : 'mdi-cloud-check-outline'"
            size="14"
            :class="{ 'mdi-spin': saving }"
            style="margin-right: 5px"
          />
          {{ savedLabel }}
        </span>
      </div>

      <v-alert
        v-if="survey.status === 'needs_revision' && survey.verification_notes"
        type="warning" variant="tonal" density="compact" class="mb-4" style="font-size: 12.5px"
        title="Returned for correction"
      >{{ survey.verification_notes }}</v-alert>
      <v-alert
        v-if="survey.status === 'approved'"
        type="success" variant="tonal" density="compact" class="mb-4" style="font-size: 12.5px"
      >
        Approved by {{ survey.verifier?.name }}.<span v-if="survey.verification_notes"> Notes: {{ survey.verification_notes }}</span>
      </v-alert>

      <!-- ─── Read-only mode ───────────────────────────────────────── -->
      <template v-if="!editable">
        <v-card variant="flat" class="surface-card">
          <v-card-text class="px-5 pt-5 pb-5"><SurveySummary :survey="survey" /></v-card-text>
        </v-card>
        <SurveyVerification
          v-if="isVerifier && survey.status === 'for_verification'"
          :survey="survey"
          @done="router.push(backTo)"
        />
      </template>

      <!-- ─── Edit mode ────────────────────────────────────────────── -->
      <v-stepper v-else v-model="step" :items="steps" hide-actions flat class="surface-card survey-stepper">
        <!-- A -->
        <template #item.1>
          <h3 class="section-title">Section A – Household information</h3>
          <v-row dense>
            <v-col cols="12" sm="4">
              <div class="field-block">
                <label class="field-label">Household number</label>
                <v-text-field v-model="form.household_number" variant="outlined" density="compact" hide-details class="filter-input" />
              </div>
            </v-col>
            <v-col cols="12" sm="8">
              <div class="field-block">
                <label class="field-label">Household head (full name)</label>
                <v-text-field v-model="form.head_name" variant="outlined" density="compact" hide-details class="filter-input" />
              </div>
            </v-col>
            <v-col cols="12" sm="8">
              <div class="field-block">
                <label class="field-label">Complete address</label>
                <v-text-field v-model="form.address" variant="outlined" density="compact" hide-details class="filter-input" />
              </div>
            </v-col>
            <v-col cols="12" sm="4">
              <div class="field-block">
                <label class="field-label">Purok / Sitio</label>
                <v-select v-model="form.purok" :items="options.puroks" variant="outlined" density="compact" hide-details class="filter-input" />
              </div>
            </v-col>
            <v-col cols="12" sm="6">
              <div class="field-block">
                <label class="field-label">Housing type</label>
                <v-select v-model="form.housing_type" :items="options.housing_type" variant="outlined" density="compact" hide-details class="filter-input" />
              </div>
            </v-col>
            <v-col cols="12" sm="6">
              <div class="field-block">
                <label class="field-label">Ownership status</label>
                <v-select v-model="form.ownership_status" :items="options.ownership_status" variant="outlined" density="compact" hide-details class="filter-input" />
              </div>
            </v-col>
          </v-row>
        </template>

        <!-- B -->
        <template #item.2>
          <div class="d-flex align-center mb-4">
            <h3 class="section-title mb-0">Section B – Family members</h3>
            <v-spacer />
            <v-btn
              style="background: #0f1e3d; color: #fff; text-transform: none"
              size="small"
              prepend-icon="mdi-plus"
              @click="addMember"
            >
              Add member
            </v-btn>
          </div>

          <p v-if="!form.members.length" style="font-size: 13px; color: #999; padding: 32px 20px; text-align: center">
            No members yet. Start by adding the household head.
          </p>

          <div v-else>
            <div v-for="m in form.members" :key="m.client_key" class="member-row">
              <div style="min-width: 0">
                <div class="d-flex align-center ga-2">
                  <span style="font-size: 13px; font-weight: 500; color: #1a1a1a">{{ memberName(m) }}</span>
                  <span v-if="m.is_new_resident" class="status-chip" style="background: #e8f0fe; color: #1a5fd8">New resident</span>
                  <span v-else-if="m.resident_id" class="status-chip" style="background: #f0f0f0; color: #666">Linked</span>
                </div>
                <div style="font-size: 11px; color: #999">
                  {{ label('relationship', m.relationship) }} · {{ label('sex', m.sex) }} · {{ m.birthdate || '—' }}
                </div>
              </div>
              <div class="d-flex align-center">
                <v-btn icon="mdi-pencil-outline" size="small" variant="text" @click="editMember(m)" />
                <v-btn icon="mdi-delete-outline" size="small" variant="text" color="error" @click="removeMember(m)" />
              </div>
            </div>
          </div>
        </template>

        <!-- C -->
        <template #item.3>
          <h3 class="section-title">Section C – Demographic information</h3>
          <p v-if="!form.members.length" style="font-size: 13px; color: #999">
            Add family members in Section B first.
          </p>
          <v-expansion-panels v-else variant="accordion" multiple class="member-panels">
            <v-expansion-panel v-for="m in form.members" :key="m.client_key">
              <v-expansion-panel-title>
                <span style="font-size: 13px; font-weight: 500; color: #1a1a1a">{{ memberName(m) }}</span>
                <span style="font-size: 11px; color: #999; margin-left: 8px">· {{ label('relationship', m.relationship) }}</span>
              </v-expansion-panel-title>
              <v-expansion-panel-text>
                <v-row dense class="pt-2">
                  <v-col cols="12" sm="4">
                    <div class="field-block">
                      <label class="field-label">Civil status</label>
                      <v-select v-model="m.civil_status" :items="options.civil_status" variant="outlined" density="compact" hide-details class="filter-input" />
                    </div>
                  </v-col>
                  <v-col cols="12" sm="4">
                    <div class="field-block">
                      <label class="field-label">Educational attainment</label>
                      <v-select v-model="m.education" :items="options.education" variant="outlined" density="compact" hide-details class="filter-input" />
                    </div>
                  </v-col>
                  <v-col cols="12" sm="4">
                    <div class="field-block">
                      <label class="field-label">Employment status</label>
                      <v-select v-model="m.employment_status" :items="options.employment_status" variant="outlined" density="compact" hide-details class="filter-input" />
                    </div>
                  </v-col>
                  <v-col cols="12" sm="6">
                    <div class="field-block">
                      <label class="field-label">Occupation</label>
                      <v-text-field
                        v-model="m.occupation"
                        :disabled="['unemployed','student','retired','homemaker'].includes(m.employment_status)"
                        variant="outlined" density="compact" hide-details class="filter-input"
                      />
                    </div>
                  </v-col>
                  <v-col cols="12" sm="6">
                    <div class="field-block">
                      <label class="field-label">Contact number (optional)</label>
                      <v-text-field v-model="m.contact_number" variant="outlined" density="compact" hide-details class="filter-input" />
                    </div>
                  </v-col>
                  <v-col cols="6">
                    <v-checkbox v-model="m.is_pwd" label="Person with disability" hide-details density="compact" class="filter-input" />
                  </v-col>
                  <v-col cols="6">
                    <v-checkbox v-model="m.is_registered_voter" label="Registered voter" hide-details density="compact" class="filter-input" />
                  </v-col>
                </v-row>
              </v-expansion-panel-text>
            </v-expansion-panel>
          </v-expansion-panels>
        </template>

        <!-- D -->
        <template #item.4>
          <h3 class="section-title">Section D – Additional information</h3>
          <v-row dense>
            <v-col cols="12" sm="6">
              <div class="field-block">
                <label class="field-label">Housing condition</label>
                <v-select v-model="form.housing_condition" :items="options.housing_condition" variant="outlined" density="compact" hide-details class="filter-input" />
              </div>
            </v-col>
            <v-col cols="12" sm="6">
              <div class="field-block">
                <label class="field-label">Water source</label>
                <v-select v-model="form.water_source" :items="options.water_source" variant="outlined" density="compact" hide-details class="filter-input" />
              </div>
            </v-col>
            <v-col cols="12" sm="6">
              <div class="field-block">
                <label class="field-label">Sanitation facility</label>
                <v-select v-model="form.sanitation" :items="options.sanitation" variant="outlined" density="compact" hide-details class="filter-input" />
              </div>
            </v-col>
            <v-col cols="12" sm="6">
              <div class="field-block">
                <label class="field-label">Electricity available?</label>
                <v-select v-model="form.has_electricity" :items="yesNoItems" variant="outlined" density="compact" hide-details class="filter-input" />
              </div>
            </v-col>
            <v-col v-for="q in options.extra_questions" :key="q.key" cols="12" :sm="q.type === 'text' ? 12 : 6">
              <div class="field-block">
                <label class="field-label">{{ q.label }}</label>
                <v-select
                  v-if="q.type === 'yesno'"
                  v-model="form.extra_answers[q.key]"
                  :items="yesNoItems"
                  variant="outlined" density="compact" hide-details class="filter-input"
                />
                <v-textarea
                  v-else
                  v-model="form.extra_answers[q.key]"
                  rows="2" auto-grow
                  variant="outlined" density="compact" hide-details class="filter-input"
                />
              </div>
            </v-col>
          </v-row>
        </template>

        <!-- Review -->
        <template #item.5>
          <h3 class="section-title">Review answers</h3>
          <v-alert
            v-if="submitErrors.length"
            type="error" variant="tonal" density="compact" class="mb-4" style="font-size: 12.5px"
            title="Please fix the following before submitting"
          >
            <div v-for="e in submitErrors" :key="e.key + e.text">
              <a href="#" @click.prevent="step = e.step">{{ e.text }}</a>
            </div>
          </v-alert>
          <SurveySummary :survey="{ ...survey, ...form }" />
        </template>

        <div class="d-flex px-5 py-4 stepper-footer">
          <v-btn v-if="step > 1" variant="text" style="text-transform: none" @click="step--">Back</v-btn>
          <v-spacer />
          <v-btn
            v-if="step < 5"
            variant="flat"
            style="background: #0f1e3d; color: #fff; text-transform: none"
            @click="step++"
          >
            Next
          </v-btn>
          <v-btn
            v-else
            color="#C9A227"
            variant="flat"
            style="text-transform: none"
            :loading="submitting"
            @click="submit"
          >
            Submit for verification
          </v-btn>
        </div>
      </v-stepper>

      <SurveyMemberDialog
        v-model="memberDialog"
        :member="editingMember"
        :options="options"
        :has-head="hasHead"
        :default-relationship="form.members.length ? null : 'head'"
        @save="onMemberSave"
      />
    </template>

    <v-snackbar v-model="toast.show" :color="toast.color" timeout="3000">{{ toast.text }}</v-snackbar>
  </div>
</template>

<style scoped>
.surface-card {
  background: #ffffff;
  border-radius: 10px;
  box-shadow: none;
}

.survey-stepper :deep(.v-stepper-header) {
  box-shadow: none;
  border-bottom: 1px solid #f0ede3;
}

.survey-stepper :deep(.v-stepper-item__title) {
  font-size: 12px;
}

.survey-stepper :deep(.v-stepper-window) {
  margin: 0;
}

.survey-stepper :deep(.v-stepper-window-item) {
  padding: 20px;
}

.stepper-footer {
  border-top: 1px solid #f0ede3;
}

.section-title {
  font-size: 13px;
  font-weight: 600;
  color: #1a1a1a;
  margin-bottom: 16px;
}

.status-chip {
  display: inline-block;
  font-size: 11px;
  font-weight: 500;
  padding: 3px 10px;
  border-radius: 999px;
  white-space: nowrap;
}

.member-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 12px 8px;
  border-bottom: 1px solid #f7f5f0;
}

.member-row:last-child {
  border-bottom: none;
}

.member-panels :deep(.v-expansion-panel) {
  border-bottom: 1px solid #f7f5f0;
  box-shadow: none;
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

.filter-input :deep(.v-field__input),
.filter-input :deep(input),
.filter-input :deep(textarea),
.filter-input :deep(.v-select__selection-text),
.filter-input :deep(.v-label),
.filter-input :deep(.v-field__prepend-inner .v-icon) {
  font-size: 12.5px;
}

.filter-input :deep(.v-field__input) {
  min-height: 36px;
}
</style>