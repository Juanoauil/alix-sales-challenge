<script setup lang="ts">
import { RouterView } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import AppSidebar from '@/components/layout/AppSidebar.vue'

const auth = useAuthStore()
</script>

<template>
  <!-- ADR-F8: AppLayout is the parent route component for all authenticated routes.
       AppSidebar + header + main(RouterView) rendered together.
       Sidebar sits OUTSIDE <RouterView /> so it never remounts on route change. -->
  <div class="flex h-screen overflow-hidden bg-background">
    <!-- Sidebar -->
    <AppSidebar />

    <!-- Main content column -->
    <div class="flex flex-col flex-1 min-w-0 overflow-hidden">
      <!-- Top header bar — h-14 with border-b matches sidebar header exactly (both include the 1px border inside the height box). -->
      <header
        class="flex items-center justify-end h-14 px-md border-b border-outline-variant bg-surface-container-lowest shrink-0"
      >
        <!-- User email in header — spec: "header area MUST display user email" -->
        <span v-if="auth.user" class="text-body-sm text-on-surface-variant">
          {{ auth.user.email }}
        </span>
      </header>

      <!-- Page content via RouterView -->
      <main class="flex-1 overflow-auto">
        <RouterView v-slot="{ Component }">
          <Transition name="fade" mode="out-in">
            <component :is="Component" :key="$route.path" />
          </Transition>
        </RouterView>
      </main>
    </div>
  </div>
</template>
