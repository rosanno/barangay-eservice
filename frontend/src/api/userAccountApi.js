// src/api/userAccountApi.js
import api from '@/services/api'

export const getAccountMeta = () => api.get('/admin/users/meta').then((res) => res.data.data)
export const getAccounts = (params = {}) => api.get('/admin/users', { params }).then((res) => res.data.data)
export const createAccount = (payload) => api.post('/admin/users', payload).then((res) => res.data) // { data, temporary_password }
export const updateAccount = (id, payload) => api.put(`/admin/users/${id}`, payload).then((res) => res.data.data)

// Status, password reset and delete
export const updateAccountStatus = (id, isActive) => api.patch(`/admin/users/${id}/status`, { is_active: isActive }).then((res) => res.data)
export const resetAccountPassword = (id) => api.post(`/admin/users/${id}/reset-password`).then((res) => res.data)
export const deleteAccount = (id) => api.delete(`/admin/users/${id}`).then((res) => res.data)

// Find resident profiles (and whether each already has an account) before linking
export const lookupResidents = (q) => api.get('/admin/users/lookup', { params: { q } }).then((res) => res.data.data)

export function getAccountPhoto(id) {
  return api
    .get(`/admin/users/${id}/photo`, { responseType: 'blob' })
    .then((res) => (res.status === 204 ? null : res.data))
}