<script setup>
import { computed } from 'vue'
import { Bar, Doughnut } from 'vue-chartjs'
import { PALETTE, valueAxis, categoryAxis } from './chartSetup'

const props = defineProps({
  title: { type: String, required: true },
  items: { type: Array, default: () => [] },
  type: { type: String, default: 'doughnut' }, // doughnut | bar | hbar
  colors: { type: [Array, Object], default: null }, // doughnut: array by position or object by item.key; bar: [barColour]
  height: { type: Number, default: 260 },
})

const isDoughnut = computed(() => props.type === 'doughnut')
const hasData = computed(() => props.items.some((i) => i.count > 0))

function sliceColor(item, i) {
  const c = props.colors
  if (Array.isArray(c)) return c[i % c.length]
  return c?.[item.key] ?? PALETTE[i % PALETTE.length]
}

const data = computed(() => ({
  labels: props.items.map((i) => i.label),
  datasets: [{
    data: props.items.map((i) => i.count),
    backgroundColor: isDoughnut.value
      ? props.items.map((it, i) => sliceColor(it, i))
      : (Array.isArray(props.colors) ? props.colors[0] : null) ?? '#0f1e3d',
    borderColor: '#fff',
    borderWidth: isDoughnut.value ? 2 : 0,
    borderRadius: isDoughnut.value ? 0 : 6,
    maxBarThickness: 36,
  }],
}))

const tooltip = {
  callbacks: {
    label: (ctx) => {
      const it = props.items[ctx.dataIndex]
      return ` ${it.label}: ${it.count.toLocaleString()} (${it.pct}%)`
    },
  },
}

const options = computed(() => isDoughnut.value
  ? {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '62%',
      plugins: {
        legend: { position: 'bottom', labels: { usePointStyle: true, boxWidth: 8, boxHeight: 8, padding: 14 } },
        tooltip,
      },
    }
  : {
      responsive: true,
      maintainAspectRatio: false,
      indexAxis: props.type === 'hbar' ? 'y' : 'x',
      plugins: { legend: { display: false }, tooltip },
      scales: props.type === 'hbar' ? { x: valueAxis, y: categoryAxis } : { x: categoryAxis, y: valueAxis },
    })
</script>

<template>
  <v-card rounded="xl" elevation="0" border class="pa-5 h-100">
    <div class="text-subtitle-2 font-weight-bold mb-3" style="color:#0f1e3d">{{ title }}</div>
    <div :style="{ height: `${height}px` }" class="d-flex align-center justify-center">
      <div v-if="!hasData" class="text-body-2 text-medium-emphasis">No data yet.</div>
      <Doughnut v-else-if="isDoughnut" :data="data" :options="options" />
      <Bar v-else :data="data" :options="options" />
    </div>
  </v-card>
</template>