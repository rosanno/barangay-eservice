import { ref } from 'vue'
import api from '@/services/api'

const barangay = ref(null)

async function loadBarangay() {
  try {
    barangay.value = (await api.get('/my-barangay')).data.data
  } catch {
    barangay.value = null
  }
}

export function useBarangay() {
  return { barangay, loadBarangay }
}