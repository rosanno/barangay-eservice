import api from '@/services/api'

export const getProfile = async () => (await api.get('/profile')).data.data
export const updateProfile = async (payload) => (await api.patch('/profile', payload)).data.data
export const changePassword = async (payload) => (await api.put('/profile/password', payload)).data