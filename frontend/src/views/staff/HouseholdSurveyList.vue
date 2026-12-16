<template>
  <div>
    <!-- ─── Header + filters ─────────────────────────────────────── -->
    <div class="d-flex flex-wrap align-center justify-space-between mb-4 ga-3">
      <div>
        <div class="d-flex align-center">
          <v-icon icon="mdi-home-group" size="16" style="color: #f5a623; margin-right: 7px" />
          <span style="font-size: 14px; font-weight: 600; color: #1a1a1a">Household surveys</span>
        </div>
        <p style="font-size: 11px; color: #aaa; margin: 2px 0 0 23px">{{ total }} total</p>
      </div>

      <div class="d-flex flex-wrap ga-2">
        <v-text-field
          v-model="search"
          density="compact"
          variant="outlined"
          placeholder="Search household no., head or address"
          prepend-inner-icon="mdi-magnify"
          hide-details
          class="filter-input"
          style="width: 280px"
        />
        <v-select
          v-model="campaignId"
          :items="campaignItems"
          item-title="title"
          item-value="value"
          density="compact"
          variant="outlined"
          hide-details
          class="filter-input"
          style="width: 190px"
          :menu-props="{ contentClass: 'filter-select-menu' }"
        />
        <v-select
          v-model="purok"
          :items="purokItems"
          item-title="title"
          item-value="value"
          density="compact"
          variant="outlined"
          hide-details
          class="filter-input"
          style="width: 150px"
          :menu-props="{ contentClass: 'filter-select-menu' }"
        />
        <v-select
          v-model="status"
          :items="statusItems"
          item-title="title"
          item-value="value"
          density="compact"
          variant="outlined"
          hide-details
          class="filter-input"
          style="width: 170px"
          :menu-props="{ contentClass: 'filter-select-menu' }"
        />
      </div>
    </div>

    <!-- ─── Table ────────────────────────────────────────────────── -->
    <v-card variant="flat" style="background: #ffffff; border-radius: 10px; box-shadow: none">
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
            <tr v-for="r in rows" :key="r.id" class="table-row">
              <td style="padding: 12px 5px">
                <div style="font-size: 13px; font-weight: 500; color: #1a1a1a">
                  {{ r.survey?.head_name || `Household ${r.household?.household_number ?? ''}` }}
                </div>
                <div style="font-size: 11px; color: #999">
                  #{{ r.household?.household_number }} · {{ r.household?.address }}
                </div>
              </td>
              <td style="font-size: 12px; color: #666; padding: 12px 8px">
                {{ r.household?.purok || '—' }}
              </td>
              <td style="font-size: 12px; color: #666; padding: 12px 8px">
                {{ r.campaign?.name || '—' }}
              </td>
              <td style="font-size: 12px; color: #666; padding: 12px 8px">
                {{ r.survey?.enumerator?.name || '—' }}
              </td>
              <td style="padding: 12px 8px">
                <span
                  class="status-chip"
                  :style="{ background: statusMeta(r.status).bg, color: statusMeta(r.status).fg }"
                >
                  {{ statusMeta(r.status).label }}
                </span>
                <v-icon
                  v-if="r.survey?.revision_count"
                  icon="mdi-history"
                  size="14"
                  style="color: #aaa; margin-left: 6px"
                  title="Returned before"
                />
              </td>

              <!-- Actions -->
              <td class="actions-cell">
                <div class="row-actions">
                  <v-btn
                    v-if="action(r)"
                    size="small"
                    :color="action(r).color"
                    :variant="action(r).variant"
                    :loading="starting === r.id"
                    class="row-btn"
                    @click="open(r)"
                  >
                    {{ action(r).label }}
                  </v-btn>
                </div>
              </td>
            </tr>
          </tbody>
        </v-table>
      </v-card-text>
    </v-card>

    <v-snackbar v-model="toast.show" :color="toast.color" timeout="3000">{{ toast.text }}</v-snackbar>
  </div>
</template>

<script setup>
import { ref, computed, unref, watch, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/store/auth'
import { getSurveyTargets, startSurvey } from '@/api/householdSurveyApi'
import { useSurveyOptions, surveyStatusMeta } from '@/composables/useSurveyOptions'

const router = useRouter()
const auth = useAuthStore()
const { options, load: loadOptions } = useSurveyOptions()

const tableColumns = ['Household', 'Purok', 'Campaign', 'Enumerator', 'Status', '']

const rows = ref([])
const total = ref(0)
const loading = ref(true)
const search = ref('')
const campaignId = ref('all')
const purok = ref('all')
const status = ref('all')
const starting = ref(null)
const toast = ref({ show: false, text: '', color: 'error' })

// "All ..." first, like the status filter on Census Campaigns
const campaignItems = computed(() => [
  { title: 'All campaigns', value: 'all' },
  ...(unref(options)?.campaigns ?? []).map((c) => ({ title: c.name, value: c.id })),
])
const purokItems = computed(() => [
  { title: 'All puroks', value: 'all' },
  ...(unref(options)?.puroks ?? []).map((p) => (typeof p === 'object' ? p : { title: p, value: p })),
])
const statusItems = [
  { title: 'All statuses', value: 'all' },
  ...Object.entries(surveyStatusMeta).map(([value, m]) => ({ title: m.label, value })),
]

const isVerifier = () => auth.can('census.surveys.verify')
const hasFilters = computed(() =>
  !!search.value || campaignId.value !== 'all' || purok.value !== 'all' || status.value !== 'all')
const emptyText = computed(() => (hasFilters.value
  ? 'No households match these filters.'
  : 'No households to survey yet.'))

function statusMeta(s) {
  return surveyStatusMeta[s] || { label: s, bg: '#f0f0f0', fg: '#666' }
}

const notify = (text, color = 'error') => (toast.value = { show: true, text, color })

async function load() {
  loading.value = true
  try {
    const res = await getSurveyTargets({
      search: search.value || undefined,
      campaign_id: campaignId.value === 'all' ? undefined : campaignId.value,
      purok: purok.value === 'all' ? undefined : purok.value,
      status: status.value === 'all' ? undefined : status.value,
      per_page: 50,
    })
    rows.value = res.data
    total.value = res.total
  } catch {
    rows.value = []
    notify('Failed to load households.')
  } finally {
    loading.value = false
  }
}

let t
watch(search, () => { clearTimeout(t); t = setTimeout(load, 300) })
watch([campaignId, purok, status], load)
onMounted(() => { loadOptions(); load() })

// What button does each row get?
function action(r) {
  const s = r.survey
  const mine = s && s.enumerator_id === auth.user?.id
  if (!s) return r.campaign?.status === 'active' ? { label: 'Start Survey', color: '#0f1e3d', variant: 'flat' } : null
  if (mine && s.status === 'draft') return { label: 'Continue', color: '#0f1e3d', variant: 'flat' }
  if (mine && s.status === 'needs_revision') return { label: 'Revise', color: '#b91c1c', variant: 'flat' }
  if (isVerifier() && s.status === 'for_verification') return { label: 'Review', color: '#0f1e3d', variant: 'flat' }
  if (mine || isVerifier()) return { label: 'View', color: '#0f1e3d', variant: 'outlined' }
  return null
}

async function open(r) {
  try {
    if (!r.survey) {
      starting.value = r.id
      const s = await startSurvey(r.id)
      return router.push(`/staff/household-surveys/${s.id}`)
    }
    router.push(`/staff/household-surveys/${r.survey.id}`)
  } catch (e) {
    notify(e.response?.data?.message || 'Could not open survey.')
  } finally {
    starting.value = null
  }
}
</script>

<style scoped>
/* ── Filters ── */
.filter-input :deep(.v-field__input),
.filter-input :deep(input),
.filter-input :deep(.v-select__selection-text),
.filter-input :deep(.v-field__prepend-inner .v-icon) {
  font-size: 12.5px;
}

.filter-input :deep(.v-field__input) {
  min-height: 36px;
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
  width: 120px;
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

/* ── Status chip ── */
.status-chip {
  display: inline-block;
  font-size: 11px;
  font-weight: 500;
  padding: 3px 10px;
  border-radius: 999px;
  white-space: nowrap;
}

/* ── Actions ── */
.actions-cell {
  padding: 8px 5px;
  width: 120px;
}

.row-actions {
  display: flex;
  align-items: center;
  justify-content: flex-end;
}

.row-btn {
  height: 30px;
  font-size: 12px;
  font-weight: 500;
  letter-spacing: 0;
  text-transform: none;
  border-radius: 8px;
}
</style>