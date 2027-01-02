import api from '@/services/api'

export const getCensusInsights = (scope) =>
  api.get('/admin/census-insights', { params: { scope } }).then((res) => res.data.data)

export const generateCensusInsights = (scope) =>
  api.post('/admin/census-insights', { scope }, { timeout: 70000 }).then((res) => res.data.data)
