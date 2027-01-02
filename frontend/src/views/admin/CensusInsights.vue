<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { Bar } from 'vue-chartjs'
import { Chart as ChartJS, Tooltip, BarElement, CategoryScale, LinearScale } from 'chart.js'
import { getCensusInsights, generateCensusInsights } from '@/api/censusInsights'

ChartJS.register(Tooltip, BarElement, CategoryScale, LinearScale)
ChartJS.defaults.font.size = 11
ChartJS.defaults.color = '#888'
ChartJS.defaults.font.family = getComputedStyle(document.body).fontFamily || ChartJS.defaults.font.family

const scope = ref('verified')
const stats = ref(null)
const report = ref(null)
const loading = ref(false)
const generating = ref(false)
const error = ref('')

const scopes = [
  { title: 'Verified households', value: 'verified' },
  { title: 'All households', value: 'all' },
]
const groups = ['0-5', '6-12', '13-17', '18-30', '31-45', '46-59', '60+', 'unknown']

const cards = computed(() => {
  const t = stats.value?.totals
  return t
    ? [
        ['Population', t.population],
        ['Households', t.households],
        ['Average household size', t.average_household_size],
        ['Senior citizens', t.seniors],
        ['Dependents per 100 aged 18–59', t.dependency_ratio ?? '—'],
      ]
    : []
})
const ageChart = computed(() => ({
  labels: Object.keys(stats.value?.age_groups ?? {}),
  datasets: [{ data: Object.values(stats.value?.age_groups ?? {}), backgroundColor: '#0B1F4B', borderRadius: 6 }],
}))
const chartOptions = {
  responsive: true,
  maintainAspectRatio: false,
  scales: { x: { grid: { display: false } }, y: { beginAtZero: true, ticks: { precision: 0 } } },
}
const sections = computed(() => [
  ['Demographic trends', report.value?.insights.trends],
  ['Household conditions', report.value?.insights.household_conditions],
  ['Data gaps to fix', report.value?.insights.data_gaps],
])

async function load() {
  const requested = scope.value
  loading.value = true
  error.value = ''
  stats.value = null
  report.value = null
  try {
    const data = await getCensusInsights(requested)
    if (requested !== scope.value) return
    stats.value = data.stats
    report.value = data.report
  } catch (e) {
    error.value = e.response?.data?.message ?? 'Could not load census data. Refresh to try again.'
  } finally {
    loading.value = false
  }
}

async function generate() {
  const requested = scope.value
  generating.value = true
  error.value = ''
  try {
    const data = await generateCensusInsights(requested)
    if (requested === scope.value) report.value = data
  } catch (e) {
    error.value = e.response?.data?.message ?? 'Could not generate insights. Try again.'
  } finally {
    generating.value = false
  }
}

watch(scope, load)
onMounted(load)
</script>

<template>
  <div class="insights">
    <p class="sub">AI census and demographic insights</p>

    <div class="filter-row">
      <v-select
        v-model="scope"
        :items="scopes"
        :disabled="generating"
        label="Records"
        density="compact"
        variant="outlined"
        hide-details
        class="filter-input"
        style="max-width: 240px"
        :menu-props="{ contentClass: 'filter-select-menu' }"
      />
      <v-btn color="#0B1F4B" class="generate" :loading="generating" :disabled="loading || !stats?.totals.population" @click="generate">
        Generate insights
      </v-btn>
    </div>

    <v-alert v-if="error" type="error" variant="tonal" class="mb-4">{{ error }}</v-alert>
    <div v-if="loading" class="loading"><v-progress-circular indeterminate color="#C9A227" /></div>

    <template v-if="stats">
      <v-row class="mb-2">
        <v-col v-for="[label, value] in cards" :key="label" cols="6" md>
          <div class="stat"><span>{{ label }}</span><strong>{{ value?.toLocaleString() }}</strong></div>
        </v-col>
      </v-row>

      <v-row>
        <v-col cols="12">
          <div class="card"><h3>Population by age group</h3>
            <div class="chart"><Bar :data="ageChart" :options="chartOptions" /></div></div>
        </v-col>
        <v-col cols="12">
          <div class="card"><h3>Population by purok and age</h3>
            <v-table density="compact" class="table">
              <thead>
                <tr>
                  <th>Purok</th>
                  <th>Households</th>
                  <th>4Ps</th>
                  <th>Population</th>
                  <th v-for="g in groups" :key="g">{{ g }}</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(p, name) in stats.puroks" :key="name">
                  <td>{{ name }}</td>
                  <td>{{ p.households }}</td>
                  <td>{{ p.four_ps }}</td>
                  <td>{{ p.population }}</td>
                  <td v-for="g in groups" :key="g">{{ p.ages[g] }}</td>
                </tr>
              </tbody>
            </v-table>
          </div>
        </v-col>
      </v-row>
    </template>

    <template v-if="report">
      <v-row class="mt-1">
        <v-col cols="12">
          <div class="card"><h3>Planning insights</h3>
            <p class="body">{{ report.insights.summary }}</p>
            <p class="caption">
              AI-generated by Gemini on {{ new Date(report.generated_at).toLocaleString('en-PH') }}, from the figures as of
              that time. Check before acting on them.
            </p>
          </div>
        </v-col>

        <template v-for="[title, items] in sections" :key="title">
          <v-col v-if="items?.length" cols="12" md="4">
            <div class="card"><h3>{{ title }}</h3>
              <div v-for="item in items" :key="item" class="line">{{ item }}</div>
            </div>
          </v-col>
        </template>

        <v-col cols="12">
          <div class="card"><h3>Recommended actions</h3>
            <v-row>
              <v-col v-for="r in report.insights.recommendations" :key="r.title" cols="12" md="6">
                <div class="mini">
                  <span>{{ r.priority }} priority</span>
                  <strong>{{ r.title }}</strong>
                  <p class="body">{{ r.action }}</p>
                  <p class="caption">{{ r.evidence }}</p>
                </div>
              </v-col>
            </v-row>
          </div>
        </v-col>
      </v-row>
    </template>
  </div>
</template>

<style scoped>
.sub { color: #aaa; font-size: 11px; margin: 2px 0 16px; }
.filter-row { display: flex; gap: 12px; flex-wrap: wrap; align-items: center; margin-bottom: 16px; }
.filter-input :deep(.v-field__input),
.filter-input :deep(input),
.filter-input :deep(.v-select__selection-text),
.filter-input :deep(.v-label) { font-size: 12.5px; }
.filter-input :deep(.v-field__input) { min-height: 36px; }
.generate { font-size: 12px; text-transform: none; }
.loading { display: flex; justify-content: center; padding: 48px; }
.card { background: #fff; border-radius: 16px; padding: 20px; box-shadow: 0 1px 3px rgba(11, 31, 75, 0.08); height: 100%; }
.card h3 { color: #1a1a1a; font-size: 13px; font-weight: 600; margin: 0 0 12px; }
.chart { height: 280px; position: relative; }
.stat { background: #0B1F4B; color: #fff; border-radius: 16px; padding: 16px 20px; display: flex; flex-direction: column; gap: 4px; height: 100%; }
.stat span { font-size: 12px; font-weight: 500; color: #E3C565; }
.stat strong { font-size: 26px; font-weight: 600; line-height: 1.1; margin-top: auto; }
.table :deep(th), .table :deep(td) { font-size: 12px !important; color: #666; white-space: nowrap; }
.table :deep(th) { font-weight: 600 !important; color: #1a1a1a; }
.body { color: #666; font-size: 12px; line-height: 1.6; margin: 2px 0 0; }
.caption { color: #999; font-size: 11px; margin: 8px 0 0; }
.line { color: #666; font-size: 12px; line-height: 1.6; padding: 8px 0; border-top: 1px solid #eef0f4; }
.mini { background: #f8f6ee; border-left: 4px solid #C9A227; border-radius: 10px; padding: 12px 16px; height: 100%; }
.mini span { display: block; font-size: 11px; color: #888; text-transform: capitalize; }
.mini strong { font-size: 13px; font-weight: 600; color: #0B1F4B; }
</style>

<style>
.filter-select-menu .v-list-item-title { font-size: 12.5px; }
.filter-select-menu .v-list-item { min-height: 34px; }
</style>