import { ref, readonly } from 'vue'
import { getProfilePhoto } from '@/api/residentProfile'

// Module-level state: every component sees the same photo.
const url = ref('')
let version = 0

function setPhoto(blob) {
  version++
  if (url.value) URL.revokeObjectURL(url.value)
  url.value = blob ? URL.createObjectURL(blob) : ''
}

async function loadPhoto() {
  const started = ++version
  try {
    const blob = await getProfilePhoto()
    // Ignore a slow response if the photo changed in the meantime.
    if (started === version) setPhoto(blob)
  } catch {
    if (started === version) setPhoto(null)
  }
}

export function useProfilePhoto() {
  return { photoUrl: readonly(url), loadPhoto, setPhoto }
}