import api from '@/services/api'

export const getCensusReport = (params = {}) =>
  api.get('/admin/reports/census', { params }).then((res) => res.data.data)

// Returns a Blob (CSV) for download
export const exportCensusReport = (params = {}) =>
  api.get('/admin/reports/census/export', { params, responseType: 'blob' }).then((res) => res.data)