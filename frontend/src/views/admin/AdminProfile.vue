<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { getProfile, updateProfile, changePassword } from '@/api/adminProfile'
import ProfilePhoto from '@/components/ProfilePhoto.vue'

const loading = ref(true)
const loadError = ref('')
const account = ref(null)

const snack = reactive({ open: false, text: '', color: 'success' })
function notify(text, color = 'success') {
  Object.assign(snack, { open: true, text, color })
}

// ── Account details ──────────────────────────────────────────────────
const form = reactive({ name: '', email: '' })
const original = ref('')
const saving = ref(false)
const fieldErrors = ref({})

function fillForm(data) {
  const a = data.account ?? data   // API response, or the account object (from Discard)
  account.value = a
  form.name = a.name ?? ''
  form.email = a.email ?? ''
  original.value = JSON.stringify(form)
}

const dirty = computed(() => JSON.stringify(form) !== original.value)
const canSave = computed(() => dirty.value && form.name.trim() && form.email.trim())

const initials = computed(() =>
  (account.value?.name ?? '')
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((p) => p[0])
    .join('')
    .toUpperCase()
)

async function load() {
  loading.value = true
  loadError.value = ''
  try {
    fillForm(await getProfile())
  } catch (e) {
    loadError.value = e.response?.data?.message ?? 'We could not load your profile. Try again.'
  } finally {
    loading.value = false
  }
}

async function save() {
  saving.value = true
  fieldErrors.value = {}
  try {
    fillForm(await updateProfile({ ...form }))
    notify('Your details were updated.')
  } catch (e) {
    if (e.response?.status === 422 && e.response.data?.errors) {
      fieldErrors.value = e.response.data.errors
    } else {
      notify(e.response?.data?.message ?? 'Could not save your changes.', 'error')
    }
  } finally {
    saving.value = false
  }
}

function resetForm() {
  fillForm(account.value)
  fieldErrors.value = {}
}

// ── Change password ──────────────────────────────────────────────────
const pw = reactive({ current: '', next: '', confirm: '' })
const showPw = ref(false)
const pwSaving = ref(false)
const pwErrors = ref({})

const mismatch = computed(() => pw.confirm && pw.confirm !== pw.next)
const canChangePw = computed(
  () => pw.current && pw.next.length >= 8 && pw.next === pw.confirm && pw.next !== pw.current
)

async function savePassword() {
  pwSaving.value = true
  pwErrors.value = {}
  try {
    await changePassword({
      current_password: pw.current,
      password: pw.next,
      password_confirmation: pw.confirm,
    })
    Object.assign(pw, { current: '', next: '', confirm: '' })
    notify('Password updated. Other devices have been signed out.')
  } catch (e) {
    if (e.response?.status === 422 && e.response.data?.errors) {
      pwErrors.value = e.response.data.errors
    } else {
      notify(e.response?.data?.message ?? 'Could not change your password.', 'error')
    }
  } finally {
    pwSaving.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="page">
    <header class="head">
      <h1>My profile</h1>
      <p class="sub">Your account details and sign-in settings.</p>
    </header>

    <div v-if="loading" class="d-flex justify-center py-12">
      <v-progress-circular indeterminate size="26" color="#0B1F44" />
    </div>

    <div v-else-if="loadError" class="card text-center">
      <p class="hint">{{ loadError }}</p>
      <v-btn variant="outlined" class="text-btn" @click="load">Try again</v-btn>
    </div>

    <template v-else>
      <section class="card identity">
        <ProfilePhoto :initials="initials" @notify="notify" />
        <div>
          <h2>{{ account.name }}</h2>
          <p class="muted">{{ account.email }}</p>
          <span class="role">{{ account.role }}</span>
        </div>
      </section>

      <section class="card">
        <h3>Account details</h3>
        <p class="hint">You sign in with this email address.</p>
        <div class="fields">
          <v-text-field v-model="form.name" label="Full name" variant="outlined" density="comfortable" :error-messages="fieldErrors.name" />
          <v-text-field v-model="form.email" label="Email" type="email" variant="outlined" density="comfortable" :error-messages="fieldErrors.email" />
        </div>
        <div class="actions">
          <v-btn variant="text" class="text-btn" :disabled="!dirty || saving" @click="resetForm">Discard changes</v-btn>
          <v-btn class="primary-btn" :loading="saving" :disabled="!canSave" @click="save">Save changes</v-btn>
        </div>
      </section>

      <section class="card">
        <h3>Change password</h3>
        <p class="hint">After you change it, your other signed-in devices are signed out.</p>
        <div class="fields">
          <v-text-field v-model="pw.current" label="Current password" :type="showPw ? 'text' : 'password'" autocomplete="current-password" variant="outlined" density="comfortable" :error-messages="pwErrors.current_password" />
          <v-text-field v-model="pw.next" label="New password" :type="showPw ? 'text' : 'password'" autocomplete="new-password" hint="At least 8 characters" variant="outlined" density="comfortable" :error-messages="pwErrors.password" />
          <v-text-field v-model="pw.confirm" label="Confirm new password" :type="showPw ? 'text' : 'password'" autocomplete="new-password" variant="outlined" density="comfortable" :error-messages="mismatch ? ['Passwords do not match'] : []" />
        </div>
        <div class="actions actions--between">
          <v-checkbox v-model="showPw" label="Show passwords" density="compact" hide-details />
          <v-btn class="primary-btn" :loading="pwSaving" :disabled="!canChangePw" @click="savePassword">Update password</v-btn>
        </div>
      </section>
    </template>

    <v-snackbar v-model="snack.open" :color="snack.color" timeout="3500">{{ snack.text }}</v-snackbar>
  </div>
</template>

<style scoped src="./styles/AdminProfileCss.css">
</style>