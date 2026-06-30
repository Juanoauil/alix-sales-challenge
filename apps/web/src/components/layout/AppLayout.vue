<script setup lang="ts">
import { ref } from 'vue'
import { RouterView } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import AppSidebar from '@/components/layout/AppSidebar.vue'

const auth = useAuthStore()
const sidebar = ref<InstanceType<typeof AppSidebar> | null>(null)

function toggleSidebar() {
  sidebar.value?.toggle()
}
</script>

<template>
  <!-- ADR-F8: AppLayout is the parent route component for all authenticated routes.
       AppSidebar + header + main(RouterView) rendered together.
       Sidebar sits OUTSIDE <RouterView /> so it never remounts on route change. -->
  <div class="flex h-screen overflow-hidden bg-background">
    <!-- Sidebar -->
    <AppSidebar ref="sidebar" />

    <!-- Main content column -->
    <div class="flex flex-col flex-1 min-w-0 overflow-hidden">
      <!-- Top header bar -->
      <header class="flex items-center h-14 px-md border-b border-outline-variant bg-surface-container-lowest shrink-0 gap-sm">
        <!-- Hamburger/toggle (mirrors sidebar chevron) -->
        <button
          @click="toggleSidebar"
          class="h-8 w-8 flex items-center justify-center rounded-md text-on-surface-variant hover:bg-surface-container-high focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary transition-colors"
          aria-label="Toggle sidebar"
        >
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
          </svg>
        </button>

        <div class="flex-1" />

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
