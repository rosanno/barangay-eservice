<script setup>
import { ref, computed, watch, onBeforeUnmount } from 'vue'
import { getAccountPhoto } from '@/api/userAccountApi'

const props = defineProps({
  userId: { type: Number, required: true },
  name: { type: String, default: '' },
  hasPhoto: { type: Boolean, default: false },
})

const url = ref('')
let request = 0

const initials = computed(() =>
  props.name.split(' ').filter(Boolean).slice(0, 2).map((w) => w[0]).join('').toUpperCase()
)

function clear() {
  if (url.value) URL.revokeObjectURL(url.value)
  url.value = ''
}

watch(
  () => [props.userId, props.hasPhoto],
  async () => {
    const current = ++request
    clear()
    if (!props.hasPhoto) return
    try {
      const blob = await getAccountPhoto(props.userId)
      if (blob && current === request) url.value = URL.createObjectURL(blob)
    } catch {
      // Keep the initials.
    }
  },
  { immediate: true }
)

onBeforeUnmount(() => {
  request++
  clear()
})
</script>

<template>
  <span class="user-avatar" aria-hidden="true">
    <img v-if="url" :src="url" alt="" @error="clear" />
    <template v-else>{{ initials }}</template>
  </span>
</template>

<style scoped>
.user-avatar { width: 34px; height: 34px; flex-shrink: 0; border-radius: 50%; overflow: hidden; display: flex; align-items: center; justify-content: center; background: #0f1e3d; color: #f5a623; font-size: 12px; font-weight: 600; }
.user-avatar img { width: 100%; height: 100%; object-fit: cover; }
</style>