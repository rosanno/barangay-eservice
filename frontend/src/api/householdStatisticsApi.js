import api from '@/services/api'

export const getHouseholdStatistics = (params = {}) =>
  api.get('/admin/reports/households', { params }).then((res) => res.data.data)

// Returns a Blob (CSV) for download
export const exportHouseholdStatistics = (params = {}) =>
  api.get('/admin/reports/households/export', { params, responseType: 'blob' }).then((res) => res.data)