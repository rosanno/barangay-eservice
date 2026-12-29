<script setup>
import { ref, onMounted, onBeforeUnmount } from 'vue'
import { getProfilePhoto, uploadProfilePhoto, deleteProfilePhoto } from '@/api/residentProfile'

defineProps({ initials: { type: String, default: '' } })
const emit = defineEmits(['notify'])

const url = ref('')
const busy = ref(false)
const input = ref(null)

function show(blob) {
  if (url.value) URL.revokeObjectURL(url.value)
  url.value = blob ? URL.createObjectURL(blob) : ''
}

// Center-crop to a 512px square JPEG. This also drops camera metadata (e.g. GPS).
async function toSquare(file) {
  const img = await createImageBitmap(file, { imageOrientation: 'from-image' })
  const side = Math.min(img.width, img.height)
  const canvas = document.createElement('canvas')
  canvas.width = canvas.height = 512
  const ctx = canvas.getContext('2d')
  ctx.fillStyle = '#fff'
  ctx.fillRect(0, 0, 512, 512)
  ctx.drawImage(img, (img.width - side) / 2, (img.height - side) / 2, side, side, 0, 0, 512, 512)
  img.close()
  return new Promise((resolve, reject) =>
    canvas.toBlob((b) => (b ? resolve(b) : reject(new Error('encode'))), 'image/jpeg', 0.85)
  )
}

async function onPick(e) {
  const file = e.target.files?.[0]
  e.target.value = '' // lets the same file be picked again
  if (!file) return
  if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type)) {
    return emit('notify', 'Choose a JPG, PNG, or WebP image.', 'error')
  }
  if (file.size > 10 * 1024 * 1024) {
    return emit('notify', 'That image is over 10 MB. Choose a smaller one.', 'error')
  }
  busy.value = true
  try {
    const blob = await toSquare(file)
    await uploadProfilePhoto(blob)
    show(blob)
    emit('notify', 'Profile photo updated.')
  } catch (err) {
    emit('notify', err.response?.data?.message ?? 'Could not upload that photo.', 'error')
  } finally {
    busy.value = false
  }
}

async function remove() {
  busy.value = true
  try {
    await deleteProfilePhoto()
    show(null)
    emit('notify', 'Profile photo removed.')
  } catch (err) {
    emit('notify', err.response?.data?.message ?? 'Could not remove your photo.', 'error')
  } finally {
    busy.value = false
  }
}

onMounted(async () => {
  try {
    show(await getProfilePhoto())
  } catch {
    // Keep the initials if the photo can't be loaded.
  }
})
onBeforeUnmount(() => show(null))
</script>

<template>
  <div class="photo">
    <button type="button" class="avatar" :disabled="busy" aria-label="Change profile photo" @click="input.click()">
      <img v-if="url" :src="url" alt="Your profile photo" />
      <span v-else>{{ initials }}</span>
      <span class="badge"><v-icon size="14">mdi-camera</v-icon></span>
      <v-progress-circular v-if="busy" class="spin" indeterminate size="72" width="3" color="#f5a623" />
    </button>
    <button v-if="url" type="button" class="remove" :disabled="busy" @click="remove">
      <v-icon size="13">mdi-trash-can-outline</v-icon>
      Remove
    </button>
    <input ref="input" type="file" accept="image/jpeg,image/png,image/webp" hidden @change="onPick" />
  </div>
</template>

<style scoped>
.photo { display: flex; flex-direction: column; align-items: center; gap: 10px; flex-shrink: 0; }
.avatar { position: relative; width: 72px; height: 72px; border-radius: 50%; background: #0f1e3d; color: #f5a623; font-size: 1.3rem; font-weight: 700; cursor: pointer; }
.avatar:focus-visible { outline: 3px solid #f5a623; outline-offset: 2px; }
.avatar img { width: 100%; height: 100%; border-radius: 50%; object-fit: cover; display: block; }
.badge { position: absolute; right: -2px; bottom: -2px; width: 26px; height: 26px; border-radius: 50%; background: #f5a623; color: #0B1F44; border: 2px solid #fff; display: flex; align-items: center; justify-content: center; }
.spin { position: absolute; inset: 0; }
.remove { display: inline-flex; align-items: center; gap: 4px; padding: 3px 10px; border: 1px solid #E5E7EB; border-radius: 999px; background: #fff; color: #6B7280; font-size: .75rem; font-weight: 600; line-height: 1.4; cursor: pointer; transition: color .15s, background-color .15s, border-color .15s; }
.remove:hover:not(:disabled),
.remove:focus-visible { color: #c0392b; border-color: #f1c4bf; background: #fdf3f2; }
.remove:focus-visible { outline: 2px solid #c0392b; outline-offset: 2px; }
.remove:disabled { opacity: .5; cursor: default; }
</style>