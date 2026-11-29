<script setup>
defineProps({
  title: { type: String, required: true },
  items: { type: Array, default: () => [] },
  color: { type: String, default: '#0f1e3d' },
})
</script>

<template>
  <v-card rounded="xl" elevation="0" border class="pa-5 h-100">
    <div class="text-subtitle-2 font-weight-bold mb-4" style="color:#0f1e3d">{{ title }}</div>

    <div v-if="!items.length" class="text-body-2 text-medium-emphasis">No data yet.</div>

    <div v-for="it in items" :key="it.key" class="mb-3">
      <div class="d-flex justify-space-between text-body-2 mb-1">
        <span>{{ it.label }}</span>
        <span class="text-medium-emphasis">{{ it.count.toLocaleString() }} · {{ it.pct }}%</span>
      </div>
      <div class="bar-track">
        <div class="bar-fill" :style="{ width: `${Math.min(it.pct, 100)}%`, background: color }" />
      </div>
    </div>
  </v-card>
</template>

<style scoped>
.bar-track { height: 8px; background: #eef0f4; border-radius: 99px; overflow: hidden; }
.bar-fill { height: 100%; border-radius: 99px; transition: width 0.4s ease; }
</style>