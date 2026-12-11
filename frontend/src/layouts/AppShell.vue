<!--
     One shell for the resident pages. Accounts with back-office access (officials, health workers, admin)
     see them inside their own dashboard layout, next to their office pages. Resident-only accounts get the
     normal resident layout. -->
<script setup>
import { computed } from 'vue'
import { useAuthStore } from '@/store/auth'
import AdminLayout from '@/layouts/AdminLayout.vue'
import ResidentLayout from '@/layouts/ResidentLayout.vue' // ← your existing resident layout (adjust the path/name)

const auth = useAuthStore()
const Layout = computed(() => (auth.can('dashboard.view') ? AdminLayout : ResidentLayout))
</script>

<template>
  <component :is="Layout" />
</template>