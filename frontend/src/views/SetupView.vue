<script setup>
import { ref, reactive, computed, watch, onMounted, onUnmounted } from 'vue'
import { useRouter } from 'vue-router'
import api from '@/services/api'

const router = useRouter()
const form = reactive({
  name: '', municipality: '', province: '', address: '', contact_number: '', email: '',
  admin_name: '', admin_email: '', admin_password: '', admin_password_confirmation: '',
  setup_token: '',
})
const logo = ref(null)
const logoUrl = ref('')
const hasAdmin = ref(true)
const loading = ref(true)
const saving = ref(false)
const showPassword = ref(false)
const step = ref(0)
const errors = ref({})
const message = ref('')

const steps = computed(() => [
  {
    title: 'Your barangay', hint: 'This appears on documents and certificates.',
    fields: [
      ['name', 'Barangay name', 'mdi-home-city-outline', true],
      ['municipality', 'City or municipality', 'mdi-map-marker-outline', true],
      ['province', 'Province', 'mdi-map-outline', true],
    ],
  },
  {
    title: 'Contact details', hint: 'Optional. Residents can use these to reach the hall.',
    fields: [
      ['address', 'Barangay hall address', 'mdi-office-building-marker-outline'],
      ['contact_number', 'Contact number', 'mdi-phone-outline'],
      ['email', 'Barangay email', 'mdi-email-outline'],
    ],
  },
  {
    title: hasAdmin.value ? 'Confirm setup' : 'Administrator account',
    hint: 'Enter the setup token from your server’s .env file.',
    fields: [
      ...(hasAdmin.value ? [] : [
        ['admin_name', 'Full name', 'mdi-account-outline', true],
        ['admin_email', 'Email', 'mdi-at', true],
        ['admin_password', 'Password (at least 8 characters)', 'mdi-lock-outline', true],
        ['admin_password_confirmation', 'Confirm password', 'mdi-lock-check-outline', true],
      ]),
      ['setup_token', 'Setup token', 'mdi-key-outline', true],
    ],
  },
])
const current = computed(() => steps.value[step.value])
const isLast = computed(() => step.value === steps.value.length - 1)
const isSecret = (key) => key.includes('password') || key === 'setup_token'

const file = computed(() => (Array.isArray(logo.value) ? logo.value[0] : logo.value))
watch(file, (f) => {
  URL.revokeObjectURL(logoUrl.value)
  logoUrl.value = f ? URL.createObjectURL(f) : ''
})
onUnmounted(() => URL.revokeObjectURL(logoUrl.value))

onMounted(async () => {
  try {
    hasAdmin.value = (await api.get('/setup')).data.data.has_admin
  } catch {
    message.value = 'Can’t reach the server. Check that Laravel is running, then reload.'
  } finally {
    loading.value = false
  }
})

function next() {
  errors.value = {}
  message.value = ''
  current.value.fields.forEach(([key, label, , required]) => {
    if (required && !form[key].trim()) errors.value[key] = `${label} is required.`
  })
  if (Object.keys(errors.value).length) return
  isLast.value ? submit() : step.value++
}

async function submit() {
  saving.value = true
  const body = new FormData()
  Object.entries(form).forEach(([k, v]) => v && body.append(k, v))
  if (file.value) body.append('logo', file.value)

  try {
    await api.post('/setup', body)
    router.replace('/login')
  } catch (e) {
    errors.value = e.response?.data?.errors || {}
    message.value = e.response?.data?.message || 'Setup failed. Try again.'
    // go back to the first step that has an error
    const bad = steps.value.findIndex((s, i) =>
      s.fields.some(([k]) => errors.value[k]) || (i === 0 && errors.value.logo))
    if (bad >= 0) step.value = bad
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <main class="setup">
    <aside class="brand">
      <p class="brand-title">Barangay E-Services</p>
      <!-- live preview of the document letterhead -->
      <div class="letterhead" aria-label="Letterhead preview">
        <div class="seal">
          <img v-if="logoUrl" :src="logoUrl" alt="Barangay logo" />
          <v-icon v-else icon="mdi-bank-outline" size="40" />
        </div>
        <p>Republic of the Philippines</p>
        <p>Province of {{ form.province || '…' }}</p>
        <p>{{ form.municipality || 'City or municipality' }}</p>
        <h2>Barangay {{ form.name || '…' }}</h2>
        <small>{{ [form.address, form.contact_number, form.email].filter(Boolean).join(', ') }}</small>
      </div>
      <p class="brand-note">Your letterhead updates as you type.</p>
    </aside>

    <section class="panel">
      <form class="form" @submit.prevent="next" novalidate>
        <div class="progress" :aria-label="`Step ${step + 1} of ${steps.length}`">
          <span v-for="(s, i) in steps" :key="i" :class="{ done: i <= step }" />
        </div>
        <h1>{{ current.title }}</h1>
        <p class="hint">{{ current.hint }}</p>

        <v-alert v-if="message" type="error" variant="tonal" density="compact" class="mb-4">{{ message }}</v-alert>

        <v-text-field v-for="[key, label, icon] in current.fields" :key="key" v-model="form[key]"
          :label="label" :prepend-inner-icon="icon" :error-messages="errors[key]"
          :type="isSecret(key) && !showPassword ? 'password' : 'text'"
          :append-inner-icon="isSecret(key) ? (showPassword ? 'mdi-eye-off' : 'mdi-eye') : undefined"
          @click:append-inner="showPassword = !showPassword"
          variant="outlined" rounded="lg" color="#0b2545" />

        <v-file-input v-if="step === 0" v-model="logo" label="Barangay logo (optional, max 2 MB)"
          accept="image/png,image/jpeg,image/webp" prepend-icon="" prepend-inner-icon="mdi-image-outline"
          :error-messages="errors.logo" variant="outlined" rounded="lg" color="#0b2545" />

        <div class="actions">
          <v-btn v-if="step > 0" variant="text" size="large" :disabled="saving" @click="step--">Back</v-btn>
          <v-spacer />
          <v-btn type="submit" size="large" rounded="lg" color="#0b2545" :loading="saving" :disabled="loading">
            {{ isLast ? 'Finish setup' : 'Continue' }}
          </v-btn>
        </div>
      </form>
    </section>
  </main>
</template>

<style scoped>
.setup { display: grid; grid-template-columns: 5fr 7fr; min-height: 100vh; background: #fff; }
.brand { display: flex; flex-direction: column; justify-content: space-between; gap: 32px; padding: 40px; background: #0b2545; color: #fff; }
.brand-title { font-weight: 600; }
.brand-note { opacity: .75; font-size: .875rem; }
.letterhead { background: #fff; color: #0b2545; border-top: 8px solid #c9a227; border-radius: 4px; padding: 32px 20px; text-align: center; font-family: Georgia, 'Times New Roman', serif; overflow-wrap: anywhere; }
.letterhead h2 { margin: 12px 0 8px; padding-top: 12px; border-top: 2px solid #c9a227; font-size: 1.5rem; }
.seal { display: grid; place-items: center; width: 96px; height: 96px; margin: 0 auto 16px; border: 3px solid #c9a227; border-radius: 50%; overflow: hidden; }
.seal img { width: 100%; height: 100%; object-fit: cover; }
.panel { display: grid; place-items: center; padding: 40px 24px; color: #1d2939; }
.form { width: 100%; max-width: 440px; }
.progress { display: flex; gap: 8px; margin-bottom: 32px; }
.progress span { flex: 1; height: 4px; border-radius: 4px; background: #e4e7ec; transition: background .3s; }
.progress span.done { background: #c9a227; }
h1 { font-size: 1.75rem; color: #0b2545; }
.hint { margin: 4px 0 24px; color: #667085; }
.actions { display: flex; align-items: center; margin-top: 8px; }
@media (max-width: 860px) {
  .setup { grid-template-columns: 1fr; }
  .brand { padding: 24px; gap: 16px; }
  .brand-note { display: none; }
}
</style>