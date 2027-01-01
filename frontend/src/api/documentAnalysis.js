import api from '@/services/api' 

export const getAnalyses = async (requestId) =>
  (await api.get(`/admin/document-requests/${requestId}/analyses`)).data.data

export const analyzeAttachment = async (requestId, attachmentId) =>
  (await api.post(`/admin/document-requests/${requestId}/attachments/${attachmentId}/analyze`)).data.data

export const markReviewed = async (analysisId) =>
  (await api.patch(`/admin/analyses/${analysisId}/review`)).data.data