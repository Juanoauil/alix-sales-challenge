<script setup lang="ts">
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { Button } from '@/components/ui/button'

const router = useRouter()
const auth = useAuthStore()

async function handleLogout(): Promise<void> {
  await auth.logout()
  router.push({ name: 'login' })
}
</script>

<template>
  <main class="min-h-screen p-lg">
    <header class="flex items-center justify-between mb-lg">
      <h1 class="text-display-lg">Dashboard</h1>
      <Button @click="handleLogout">Log out</Button>
    </header>

    <p v-if="auth.user" class="text-body-md">
      Welcome, {{ auth.user.name }}
    </p>
  </main>
</template>
