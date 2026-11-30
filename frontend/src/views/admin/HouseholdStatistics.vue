<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { getHouseholdStatistics, exportHouseholdStatistics } from '@/api/householdStatisticsApi'
import ChartCard from '@/components/admin/census/ChartCard.vue'
import BarChartCard from '@/components/admin/census/BarChartCard.vue'

const report = ref(null)
const loading = ref(true)
const exporting = ref(false)
const purok = ref(null)
const toast = ref({ show: false, text: '' })

const s = computed(() => report.value?.summary)
const num = (n) => Number(n ?? 0).toLocaleString()

const kpis = computed(() => {
  if (!s.value) return []
  const growth = s.value.growth_pct
  const cov = report.value.census_coverage
  return [
    { label: 'Total households', value: num(s.value.total), sub: `${num(s.value.puroks)} puroks`, icon: 'mdi-home-group' },
    {
      label: 'New this month', value: num(s.value.new_this_month), icon: 'mdi-home-plus-outline',
      sub: growth === null ? 'No data for last month' : `${growth > 0 ? '+' : ''}${growth}% vs last month`,
      trend: growth === null ? null : growth >= 0 ? 'up' : 'down',
    },
    report.value.has_sizes
      ? { label: 'Average household size', value: s.value.avg_size, sub: `${num(s.value.members)} registered members`, icon: 'mdi-account-multiple-outline' }
      : { label: 'Average household size', value: '—', sub: 'Link residents to households to enable', icon: 'mdi-account-multiple-outline' },
    report.value.has_sizes
      ? { label: 'Without members', value: num(s.value.without_members), sub: 'households with no residents', icon: 'mdi-home-alert-outline' }
      : { label: 'Without members', value: '—', sub: 'Needs resident links', icon: 'mdi-home-alert-outline' },
    { label: 'Census coverage', value: cov ? `${cov.pct}%` : '—', sub: cov ? `${num(cov.surveyed)} surveyed · ${cov.campaign}` : 'No census campaign yet', icon: 'mdi-clipboard-check-outline' },
  ]
})

const purokItems = computed(() =>
  (report.value?.by_purok ?? []).map((p) => ({ key: p.purok, label: p.purok, count: p.households, pct: p.share })))

const regLabels = computed(() => report.value?.registrations.map((r) => r.label) ?? [])
const regDatasets = computed(() => [
  { label: 'New households', data: report.value?.registrations.map((r) => r.count) ?? [], color: '#0f1e3d' },
])

async function load() {
  loading.value = true
  try {
    report.value = await getHouseholdStatistics({ purok: purok.value || undefined })
  } catch {
    toast.value = { show: true, text: 'Failed to load household statistics.' }
  } finally {
    loading.value = false
  }
}

watch(purok, load)
onMounted(load)

async function download() {
  exporting.value = true
  try {
    const blob = await exportHouseholdStatistics({ purok: purok.value || undefined })
    const url = URL.createObjectURL(blob)
    Object.assign(document.createElement('a'), { href: url, download: 'household-statistics.csv' }).click()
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
      <v-select v-model="purok" :items="report?.puroks" label="All puroks" clearable variant="outlined"
        density="compact" hide-details bg-color="white" style="max-width:200px" />
      <v-spacer />
      <v-btn color="#0f1e3d" variant="flat" prepend-icon="mdi-download" :loading="exporting"
        :disabled="!report?.summary?.total" @click="download">Export CSV</v-btn>
    </div>

    <v-progress-linear v-if="loading" indeterminate color="#f5a623" class="mb-4" />

    <v-card v-else-if="!report?.summary?.total" rounded="xl" elevation="0" border class="pa-10 text-center">
      <v-icon size="40" color="grey">mdi-home-search-outline</v-icon>
      <div class="text-subtitle-1 font-weight-medium mt-3">No households found</div>
      <div class="text-body-2 text-medium-emphasis">
        {{ purok ? 'There are no households in this purok.' : 'Registered households will appear here.' }}
      </div>
    </v-card>

    <template v-else>
      <!-- KPIs -->
      <v-row dense class="mb-2">
        <v-col v-for="k in kpis" :key="k.label" cols="12" sm="6" md="4" lg>
          <v-card rounded="xl" elevation="0" border class="pa-4 h-100">
            <div class="d-flex align-center justify-space-between mb-2">
              <span class="text-caption text-medium-emphasis">{{ k.label }}</span>
              <v-icon size="18" color="#f5a623">{{ k.icon }}</v-icon>
            </div>
            <div class="text-h5 font-weight-bold" style="color:#0f1e3d">{{ k.value }}</div>
            <div class="text-caption" :class="k.trend === 'up' ? 'text-success' : k.trend === 'down' ? 'text-error' : 'text-medium-emphasis'">
              {{ k.sub }}
            </div>
          </v-card>
        </v-col>
      </v-row>

      <v-row>
        <v-col cols="12" md="8"><ChartCard title="Households by purok" :items="purokItems" type="bar" /></v-col>
        <v-col cols="12" md="4"><ChartCard title="Household status" :items="report.by_status" /></v-col>

        <v-col cols="12" md="8">
          <BarChartCard title="New households registered — last 12 months" :labels="regLabels" :datasets="regDatasets" />
        </v-col>
        <v-col cols="12" md="4">
          <ChartCard v-if="report.has_sizes" title="Household size" :items="report.size_distribution" type="bar" :colors="['#f5a623']" />
          <v-card v-else rounded="xl" elevation="0" border class="pa-5 h-100">
            <div class="text-subtitle-2 font-weight-bold mb-3" style="color:#0f1e3d">Household size</div>
            <div class="text-body-2 text-medium-emphasis">
              Household size needs residents to be linked to their household (a <code>household_id</code> on residents).
            </div>
          </v-card>
        </v-col>

        <!-- Purok table -->
        <v-col cols="12" :md="report.has_sizes ? 8 : 12">
          <v-card rounded="xl" elevation="0" border class="pa-5 h-100">
            <div class="text-subtitle-2 font-weight-bold mb-3" style="color:#0f1e3d">Breakdown by purok</div>
            <v-table density="comfortable">
              <thead>
                <tr>
                  <th>Purok</th><th class="text-right">Households</th><th style="min-width:140px">Share</th>
                  <template v-if="report.has_sizes"><th class="text-right">Members</th><th class="text-right">Avg. size</th></template>
                </tr>
              </thead>
              <tbody>
                <tr v-for="p in report.by_purok" :key="p.purok">
                  <td class="font-weight-medium">{{ p.purok }}</td>
                  <td class="text-right">{{ num(p.households) }}</td>
                  <td>
                    <v-progress-linear :model-value="p.share" color="#f5a623" height="8" rounded />
                    <span class="text-caption text-medium-emphasis">{{ p.share }}%</span>
                  </td>
                  <template v-if="report.has_sizes">
                    <td class="text-right">{{ num(p.members) }}</td>
                    <td class="text-right">{{ p.avg_size }}</td>
                  </template>
                </tr>
              </tbody>
            </v-table>
          </v-card>
        </v-col>

        <!-- Largest households -->
        <v-col v-if="report.has_sizes" cols="12" md="4">
          <v-card rounded="xl" elevation="0" border class="pa-5 h-100">
            <div class="text-subtitle-2 font-weight-bold mb-3" style="color:#0f1e3d">Largest households</div>
            <v-list density="compact" class="pa-0">
              <v-list-item v-for="h in report.largest" :key="h.household_number" class="px-0">
                <v-list-item-title class="font-weight-medium">#{{ h.household_number }}</v-list-item-title>
                <v-list-item-subtitle>{{ h.purok || 'Unassigned' }}</v-list-item-subtitle>
                <template #append><v-chip size="small">{{ h.members }} members</v-chip></template>
              </v-list-item>
            </v-list>
          </v-card>
        </v-col>
      </v-row>
    </template>

    <v-snackbar v-model="toast.show" color="error" timeout="3000">{{ toast.text }}</v-snackbar>
  </div>
</template>