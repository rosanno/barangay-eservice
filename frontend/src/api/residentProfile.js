import api from '@/services/api'

export function getProfile() {
  return api.get('/profile').then((res) => res.data.data)
}

export function updateProfile(payload) {
  return api.patch('/profile', payload).then((res) => res.data.data)
}

export function changePassword(payload) {
  return api.put('/profile/password', payload).then((res) => res.data.data)
}

// ── Profile photo ────────────────────────────────────────────────────
// The photo is private, so it's fetched as a blob (this sends the auth token).
// A 204 response means no photo has been uploaded.
export function getProfilePhoto() {
  return api
    .get('/profile/photo', { responseType: 'blob' })
    .then((res) => (res.status === 204 ? null : res.data))
}

export function uploadProfilePhoto(blob) {
  const body = new FormData()
  body.append('photo', blob, 'profile.jpg')
  return api.post('/profile/photo', body, {
    headers: { 'Content-Type': 'multipart/form-data' },
  })
}

export function deleteProfilePhoto() {
  return api.delete('/profile/photo')
}