<script setup lang="ts">
// §8.4: Dashboard is a placeholder.
// Logout has moved to AppSidebar (ADR-F8 / app-shell spec).
// AG Charts dashboard will be wired in a future change (sales-engine).
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
</script>

<template>
  <div class="p-lg">
    <h1 class="text-headline-lg text-on-surface mb-md">Dashboard</h1>

    <p v-if="auth.user" class="text-body-md text-on-surface-variant">
      Welcome, {{ auth.user.name }}
    </p>

    <p class="text-body-sm text-on-surface-variant mt-sm">
      Clients, Products, and Services are available in the sidebar.
    </p>
  </div>
</template>
