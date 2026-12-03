// src/api/userAccountApi.js
import api from '@/services/api'

export const getAccountMeta = () => api.get('/admin/users/meta').then((res) => res.data.data)
export const getAccounts = (params = {}) => api.get('/admin/users', { params }).then((res) => res.data.data)
export const createAccount = (payload) => api.post('/admin/users', payload).then((res) => res.data) // { data, temporary_password }
export const updateAccount = (id, payload) => api.put(`/admin/users/${id}`, payload).then((res) => res.data.data)

// Existing AdminUserController endpoints
export const updateAccountStatus = (id, status) => api.patch(`/admin/users/${id}/status`, { status }).then((res) => res.data)
export const resetAccountPassword = (id) => api.post(`/admin/users/${id}/reset-password`).then((res) => res.data)
export const deleteAccount = (id) => api.delete(`/admin/users/${id}`).then((res) => res.data)