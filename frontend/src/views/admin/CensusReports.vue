<script setup>
import { ref, computed, watch, nextTick, onMounted } from 'vue'
import { Line } from 'vue-chartjs'
import { useAuthStore } from '@/store/auth'
import { getCensusReport, exportCensusReport } from '@/api/censusReportApi'
import ChartCard from '@/components/admin/census/ChartCard.vue'
import BarChartCard from '@/components/admin/census/BarChartCard.vue'
import { valueAxis } from '@/components/admin/census/chartSetup'

const auth = useAuthStore()
const report = ref(null)
const loading = ref(true)
const exporting = ref(false)
const campaignId = ref(null)
const purok = ref(null)
const toast = ref({ show: false, text: '' })
let syncing = false // stops the server-picked default campaign from triggering a second load

const pipelineMeta = [
  { key: 'approved', label: 'Approved', color: '#16a34a' },
  { key: 'for_verification', label: 'For verification', color: '#2563eb' },
  { key: 'needs_revision', label: 'Returned', color: '#dc2626' },
  { key: 'draft', label: 'In progress', color: '#f59e0b' },
  { key: 'not_started', label: 'Not started', color: '#cbd5e1' },
]

const s = computed(() => report.value?.summary)
const num = (n) => Number(n ?? 0).toLocaleString()
const hasApproved = computed(() => (s.value?.surveyed ?? 0) > 0)
const isAdmin = computed(() => auth.user?.role === 'admin')

const kpis = computed(() => !s.value ? [] : [
  { label: 'Completion', value: `${s.value.completion}%`, sub: `${num(s.value.surveyed)} of ${num(s.value.targets)} households`, icon: 'mdi-progress-check' },
  { label: 'Population surveyed', value: num(s.value.population), sub: `${num(s.value.minors)} minors · ${num(s.value.seniors)} seniors`, icon: 'mdi-account-group-outline' },
  { label: 'Average household size', value: s.value.avg_household_size, sub: 'persons per household', icon: 'mdi-home-group' },
  { label: 'Awaiting verification', value: num(s.value.awaiting_verification), sub: `${num(s.value.returned)} returned for correction`, icon: 'mdi-clipboard-clock-outline', link: isAdmin.value ? '/admin/census/verification' : null },
  { label: 'Registered voters', value: num(s.value.voters), sub: `${num(s.value.pwd)} persons with disability`, icon: 'mdi-vote-outline' },
])

/* ---------- chart data ---------- */
const pipelineItems = computed(() => {
  const p = report.value?.pipeline
  if (!p) return []
  const total = Object.values(p).reduce((a, b) => a + b, 0) || 1
  return pipelineMeta.map((m) => ({
    key: m.key, label: m.label, count: p[m.key], pct: Math.round((p[m.key] * 1000) / total) / 10,
  }))
})
const pipelineColors = pipelineMeta.map((m) => m.color)

const purokLabels = computed(() => report.value?.by_purok.map((p) => p.purok) ?? [])
const purokDatasets = computed(() => [
  { label: 'Households', data: report.value?.by_purok.map((p) => p.targets) ?? [], color: '#cbd5e1' },
  { label: 'Surveyed', data: report.value?.by_purok.map((p) => p.surveyed) ?? [], color: '#f5a623' },
])

const enumLabels = computed(() => report.value?.by_enumerator.map((e) => e.name) ?? [])
const enumDatasets = computed(() => {
  const rows = report.value?.by_enumerator ?? []
  return [
    { label: 'Approved', data: rows.map((e) => e.approved), color: '#16a34a' },
    { label: 'For verification', data: rows.map((e) => e.for_verification), color: '#2563eb' },
    { label: 'Returned', data: rows.map((e) => e.needs_revision), color: '#dc2626' },
    { label: 'Draft', data: rows.map((e) => e.draft), color: '#f59e0b' },
  ]
})

const fmtDate = (d) => new Date(d).toLocaleDateString('en-PH', { month: 'short', day: 'numeric' })
const fmtRange = (c) => c ? `${fmtDate(c.start_date)} – ${fmtDate(c.end_date)}` : ''

const timelineData = computed(() => ({
  labels: (report.value?.timeline ?? []).map((d) => fmtDate(d.date)),
  datasets: [{
    label: 'Surveys submitted',
    data: (report.value?.timeline ?? []).map((d) => d.count),
    borderColor: '#0f1e3d',
    backgroundColor: 'rgba(15, 30, 61, 0.08)',
    fill: true,
    tension: 0.35,
    pointRadius: 0,
    pointHoverRadius: 5,
  }],
}))
const timelineOptions = {
  responsive: true,
  maintainAspectRatio: false,
  interaction: { mode: 'index', intersect: false },
  plugins: { legend: { display: false } },
  scales: {
    x: { grid: { display: false }, border: { display: false }, ticks: { maxTicksLimit: 8 } },
    y: valueAxis,
  },
}

const programItems = computed(() => (report.value?.programs ?? []).map((p) => ({ ...p, key: p.label })))

/* ---------- loading / export ---------- */
async function load() {
  loading.value = true
  try {
    const res = await getCensusReport({ campaign_id: campaignId.value || undefined, purok: purok.value || undefined })
    report.value = res
    syncing = true
    campaignId.value = res.campaign?.id ?? null
    await nextTick()
    syncing = false
  } catch {
    toast.value = { show: true, text: 'Failed to load the census report.' }
  } finally {
    loading.value = false
  }
}

watch([campaignId, purok], () => { if (!syncing) load() })
onMounted(load)

async function download() {
  exporting.value = true
  try {
    const blob = await exportCensusReport({ campaign_id: campaignId.value || undefined, purok: purok.value || undefined })
    const url = URL.createObjectURL(blob)
    const a = Object.assign(document.createElement('a'), {
      href: url, download: `census-report-${report.value.campaign.id}.csv`,
    })
    a.click()
    URL.revokeObjectURL(url)
  } catch {
    toast.value = { show: true, text: 'Export failed. Try again.' }
  } finally {
    exporting.value = false
  }
}
</script>

<template>
  <div>
    <!-- Toolbar -->
    <div class="d-flex align-center flex-wrap ga-3 mb-5">
      <v-select v-model="campaignId" :items="report?.campaigns" item-title="name" item-value="id"
        label="Campaign" variant="outlined" density="compact" hide-details bg-color="white" style="max-width:300px"
        :disabled="!report?.campaigns?.length" />
      <v-select v-model="purok" :items="report?.puroks" label="All puroks" clearable variant="outlined"
        density="compact" hide-details bg-color="white" style="max-width:180px" />
      <div v-if="report?.campaign" class="text-body-2 text-medium-emphasis">{{ fmtRange(report.campaign) }}</div>
      <v-spacer />
      <v-btn color="#0f1e3d" variant="flat" prepend-icon="mdi-download" :loading="exporting"
        :disabled="!hasApproved" @click="download">Export CSV</v-btn>
    </div>

    <v-progress-linear v-if="loading" indeterminate color="#f5a623" class="mb-4" />

    <!-- No campaign yet -->
    <v-card v-else-if="!report?.campaign" rounded="xl" elevation="0" border class="pa-10 text-center">
      <v-icon size="40" color="grey">mdi-clipboard-text-off-outline</v-icon>
      <div class="text-subtitle-1 font-weight-medium mt-3">No census campaign to report on yet</div>
      <div class="text-body-2 text-medium-emphasis">Reports appear once a campaign has been activated.</div>
    </v-card>

    <template v-else>
      <!-- KPIs -->
      <v-row dense class="mb-2">
        <v-col v-for="k in kpis" :key="k.label" cols="12" sm="6" md="4" lg>
          <v-card rounded="xl" elevation="0" border class="pa-4 h-100" :to="k.link || undefined">
            <div class="d-flex align-center justify-space-between mb-2">
              <span class="text-caption text-medium-emphasis">{{ k.label }}</span>
              <v-icon size="18" color="#f5a623">{{ k.icon }}</v-icon>
            </div>
            <div class="text-h5 font-weight-bold" style="color:#0f1e3d">{{ k.value }}</div>
            <div class="text-caption text-medium-emphasis">{{ k.sub }}</div>
          </v-card>
        </v-col>
      </v-row>

      <!-- Progress -->
      <v-row class="mb-0">
        <v-col cols="12" md="4">
          <ChartCard title="Survey progress" :items="pipelineItems" :colors="pipelineColors" />
        </v-col>
        <v-col cols="12" md="8">
          <BarChartCard title="Households surveyed by purok" :labels="purokLabels" :datasets="purokDatasets" />
        </v-col>

        <v-col cols="12" md="7">
          <v-card rounded="xl" elevation="0" border class="pa-5 h-100">
            <div class="text-subtitle-2 font-weight-bold mb-3" style="color:#0f1e3d">Progress by purok</div>
            <v-table density="comfortable">
              <thead><tr><th>Purok</th><th class="text-right">Households</th><th class="text-right">Surveyed</th><th style="min-width:140px">Completion</th><th class="text-right">Population</th></tr></thead>
              <tbody>
                <tr v-if="!report.by_purok.length"><td colspan="5" class="text-center text-medium-emphasis pa-4">No households in this campaign.</td></tr>
                <tr v-for="p in report.by_purok" :key="p.purok">
                  <td class="font-weight-medium">{{ p.purok }}</td>
                  <td class="text-right">{{ num(p.targets) }}</td>
                  <td class="text-right">{{ num(p.surveyed) }}</td>
                  <td>
                    <v-progress-linear :model-value="p.completion" color="#f5a623" height="8" rounded />
                    <span class="text-caption text-medium-emphasis">{{ p.completion }}%</span>
                  </td>
                  <td class="text-right">{{ num(p.population) }}</td>
                </tr>
              </tbody>
            </v-table>
          </v-card>
        </v-col>
        <v-col cols="12" md="5">
          <BarChartCard title="Enumerator activity" :labels="enumLabels" :datasets="enumDatasets" stacked horizontal />
        </v-col>

        <v-col cols="12">
          <v-card rounded="xl" elevation="0" border class="pa-5">
            <div class="text-subtitle-2 font-weight-bold mb-3" style="color:#0f1e3d">Surveys submitted — last 30 days</div>
            <div style="height: 220px"><Line :data="timelineData" :options="timelineOptions" /></div>
          </v-card>
        </v-col>
      </v-row>

      <!-- Approved-data sections -->
      <v-alert v-if="!hasApproved" type="info" variant="tonal" class="my-4">
        Demographic and housing figures use <strong>approved</strong> surveys only. They will appear here as soon as surveys are verified.
      </v-alert>

      <template v-else>
        <div class="text-subtitle-1 font-weight-bold mb-3 mt-6" style="color:#0f1e3d">Population profile</div>
        <v-row class="mb-2">
          <v-col cols="12" md="4"><ChartCard title="Sex" :items="report.demographics.sex" /></v-col>
          <v-col cols="12" md="4"><ChartCard title="Age group" :items="report.demographics.age_groups" type="bar" :colors="['#f5a623']" /></v-col>
          <v-col cols="12" md="4"><ChartCard title="Civil status" :items="report.demographics.civil_status" /></v-col>
          <v-col cols="12" md="6"><ChartCard title="Educational attainment" :items="report.demographics.education" type="hbar" /></v-col>
          <v-col cols="12" md="6"><ChartCard title="Employment status" :items="report.demographics.employment" type="hbar" :colors="['#f5a623']" /></v-col>
        </v-row>

        <div class="text-subtitle-1 font-weight-bold mb-3 mt-4" style="color:#0f1e3d">Housing &amp; living conditions</div>
        <v-row>
          <v-col cols="12" md="4"><ChartCard title="Housing type" :items="report.housing.housing_type" /></v-col>
          <v-col cols="12" md="4"><ChartCard title="Ownership status" :items="report.housing.ownership_status" /></v-col>
          <v-col cols="12" md="4"><ChartCard title="Housing condition" :items="report.housing.housing_condition" type="bar" /></v-col>
          <v-col cols="12" md="4"><ChartCard title="Water source" :items="report.housing.water_source" type="hbar" :colors="['#f5a623']" /></v-col>
          <v-col cols="12" md="4"><ChartCard title="Sanitation" :items="report.housing.sanitation" /></v-col>
          <v-col cols="12" md="4"><ChartCard title="Electricity" :items="report.housing.electricity" :colors="{ 1: '#16a34a', 0: '#dc2626' }" /></v-col>
          <v-col cols="12"><ChartCard title="Household programs & special groups" :items="programItems" type="hbar" :height="180" /></v-col>
        </v-row>
      </template>
    </template>

    <v-snackbar v-model="toast.show" color="error" timeout="3000">{{ toast.text }}</v-snackbar>
  </div>
</template>