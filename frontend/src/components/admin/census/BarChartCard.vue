<script setup>
import { computed } from 'vue'
import { Bar } from 'vue-chartjs'
import { valueAxis, categoryAxis } from './chartSetup'

const props = defineProps({
  title: { type: String, required: true },
  labels: { type: Array, default: () => [] },
  datasets: { type: Array, default: () => [] }, // [{ label, data: number[], color }]
  stacked: Boolean,
  horizontal: Boolean,
  height: { type: Number, default: 260 },
})

const hasData = computed(() => props.datasets.some((d) => d.data.some((n) => n > 0)))

const data = computed(() => ({
  labels: props.labels,
  datasets: props.datasets.map((d) => ({
    label: d.label,
    data: d.data,
    backgroundColor: d.color,
    borderRadius: 6,
    maxBarThickness: 32,
  })),
}))

const options = computed(() => {
  const value = { ...valueAxis, stacked: props.stacked }
  const category = { ...categoryAxis, stacked: props.stacked }
  return {
    responsive: true,
    maintainAspectRatio: false,
    indexAxis: props.horizontal ? 'y' : 'x',
    interaction: { mode: 'index', intersect: false },
    plugins: {
      legend: {
        display: props.datasets.length > 1,
        position: 'bottom',
        labels: { usePointStyle: true, boxWidth: 8, boxHeight: 8, padding: 14 },
      },
    },
    scales: props.horizontal ? { x: value, y: category } : { x: category, y: value },
  }
})
</script>

<template>
  <v-card rounded="xl" elevation="0" border class="pa-5 h-100">
    <div class="text-subtitle-2 font-weight-bold mb-3" style="color:#0f1e3d">{{ title }}</div>
    <div :style="{ height: `${height}px` }" class="d-flex align-center justify-center">
      <div v-if="!hasData" class="text-body-2 text-medium-emphasis">No data yet.</div>
      <Bar v-else :data="data" :options="options" />
    </div>
  </v-card>
</template>