<template>
  <v-dialog v-model="dialog" max-width="520">
    <v-card>
      <v-card-title class="d-flex align-center justify-space-between" style="font-size: 14px; font-weight: 600">
        {{ purok ? 'Edit purok' : 'Add purok' }}
        <v-btn icon variant="text" size="small" aria-label="Close" @click="dialog = false">
          <v-icon icon="mdi-close" size="18" />
        </v-btn>
      </v-card-title>

      <v-card-text>
        <div v-for="field in fields" :key="field.key" class="field-block">
          <label class="field-label">{{ field.label }}</label>
          <v-text-field
            v-model="form[field.key]"
            variant="outlined"
            density="compact"
            hide-details="auto"
            class="filter-input"
            :error-messages="errors[field.key]"
          />
        </div>

        <div class="field-block">
          <label class="field-label">Purok leader</label>
          <v-autocomplete
            v-model="form.leader_uuid"
            :items="residents"
            item-title="name"
            item-value="uuid"
            :loading="searching"
            :error-messages="errors.leader_uuid"
            :list-props="{ density: 'compact' }"
            :menu-props="{ contentClass: 'purok-leader-menu', maxHeight: 220 }"
            placeholder="Search resident by name"
            variant="outlined"
            density="compact"
            class="filter-input"
            hide-details="auto"
            clearable
            no-filter
            @update:search="onSearch"
          />
          <div v-if="selectedLeader?.phone" class="leader-contact">
            Contact: {{ selectedLeader.phone }}
          </div>
        </div>

        <v-switch v-model="form.is_active" label="Active" color="#0f1e3d" density="compact" hide-details />
      </v-card-text>

      <v-card-actions class="px-6 pb-4">
        <v-spacer />
        <v-btn variant="text" style="text-transform: none" @click="dialog = false">Cancel</v-btn>
        <v-btn style="background: #0f1e3d; color: #fff; text-transform: none" :loading="saving" @click="save">
          Save
        </v-btn>
      </v-card-actions>
    </v-card>
  </v-dialog>
</template>

<script setup>
import { ref, computed, watch, onBeforeUnmount } from 'vue'
import { createPurok, updatePurok, searchResidents } from '@/api/adminPurok'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  purok: { type: Object, default: null }, // null = create, object = edit
})

const emit = defineEmits(['update:modelValue', 'saved'])

const dialog = computed({
  get: () => props.modelValue,
  set: (value) => emit('update:modelValue', value),
})

const fields = [
  { key: 'name', label: 'Purok name' },
  { key: 'description', label: 'Description / boundaries' },
]

const form = ref(toForm(null))
const errors = ref({})
const saving = ref(false)
const residents = ref([])
const searching = ref(false)
const selectedLeader = computed(() => residents.value.find((r) => r.uuid === form.value.leader_uuid))

let timer
let latest = 0

function toForm(p) {
  return {
    name: p?.name || '',
    description: p?.description || '',
    leader_uuid: p?.leader_uuid || null,
    is_active: p?.is_active ?? true,
  }
}

function onSearch(text) {
  clearTimeout(timer)
  // selecting an item sets the search text to its name, so skip that
  if (text && text === selectedLeader.value?.name) return
  timer = setTimeout(() => loadResidents(text || ''), 300)
}

async function loadResidents(text) {
  const id = ++latest
  searching.value = true
  try {
    const results = await searchResidents(text)
    if (id !== latest) return // ignore stale responses
    const current = selectedLeader.value
    residents.value =
      current && !results.some((r) => r.uuid === current.uuid) ? [current, ...results] : results
  } catch {
    if (id === latest) errors.value = { ...errors.value, leader_uuid: ['Could not load residents'] }
  } finally {
    if (id === latest) searching.value = false
  }
}

// Reset the form every time the dialog opens
watch(
  () => props.modelValue,
  (open) => {
    if (!open) return
    form.value = toForm(props.purok)
    errors.value = {}
    residents.value = props.purok?.leader_uuid
      ? [{ uuid: props.purok.leader_uuid, name: props.purok.leader_name, phone: props.purok.leader_contact }]
      : []
    loadResidents('')
  },
)

async function save() {
  saving.value = true
  errors.value = {}
  try {
    if (props.purok) await updatePurok(props.purok.uuid, form.value)
    else await createPurok(form.value)
    dialog.value = false
    emit('saved')
  } catch (e) {
    errors.value = e.response?.data?.errors || { name: [e.response?.data?.message || 'Failed to save'] }
  } finally {
    saving.value = false
  }
}

onBeforeUnmount(() => clearTimeout(timer))
</script>

<style scoped src="@/styles/DashboardCss.css"></style>

<style scoped>
.filter-input {
  width: 100%;
  max-width: 100%;
}

.filter-input :deep(.v-field__input) {
  font-size: 12.5px;
  height: 36px;
  min-height: 36px;
  padding-top: 0;
  padding-bottom: 0;
  align-items: center;
}

.filter-input :deep(input) {
  font-size: 12.5px;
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

.leader-contact {
  font-size: 11px;
  color: #999;
  margin-top: 4px;
}
</style>

<!-- Not scoped: the dropdown is rendered outside this component -->
<style>
.purok-leader-menu .v-list-item {
  min-height: 32px;
}

.purok-leader-menu .v-list-item-title {
  font-size: 12.5px;
}
</style>