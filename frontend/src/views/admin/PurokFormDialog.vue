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
import { ref, computed, watch } from 'vue'
import { createPurok, updatePurok } from '@/api/adminPurok'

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
  { key: 'leader_name', label: 'Purok leader' },
  { key: 'leader_contact', label: 'Leader contact number' },
]

const form = ref(toForm(null))
const errors = ref({})
const saving = ref(false)

function toForm(p) {
  return {
    name: p?.name || '',
    description: p?.description || '',
    leader_name: p?.leader_name || '',
    leader_contact: p?.leader_contact || '',
    is_active: p?.is_active ?? true,
  }
}

// Reset the form every time the dialog opens
watch(
  () => props.modelValue,
  (open) => {
    if (!open) return
    form.value = toForm(props.purok)
    errors.value = {}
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
</script>

<style scoped src="@/styles/DashboardCss.css"></style>

<style scoped>
.filter-input :deep(.v-field__input),
.filter-input :deep(input) {
  font-size: 12.5px;
}

.filter-input :deep(.v-field__input) {
  min-height: 36px;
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
</style>