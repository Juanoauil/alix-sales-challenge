<script setup lang="ts">
import { ref, onMounted, onUnmounted } from 'vue'
import { RouterLink, useRoute } from 'vue-router'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { Separator } from '@/components/ui/separator'

// ADR-F7: localStorage persistence for collapse state
const STORAGE_KEY = 'alix:sidebar-collapsed'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

// Initialize from localStorage; default false (expanded).
// Responsive: auto-collapse on < 768px regardless of stored state.
const isNarrow = ref(window.innerWidth < 768)
const storedCollapsed = localStorage.getItem(STORAGE_KEY) === 'true'
const collapsed = ref(isNarrow.value ? true : storedCollapsed)

function handleResize() {
  const narrow = window.innerWidth < 768
  isNarrow.value = narrow
  if (narrow) {
    collapsed.value = true
  }
}

onMounted(() => window.addEventListener('resize', handleResize))
onUnmounted(() => window.removeEventListener('resize', handleResize))

function toggle() {
  collapsed.value = !collapsed.value
  localStorage.setItem(STORAGE_KEY, String(collapsed.value))
}

async function handleLogout(): Promise<void> {
  // Spec: "MUST delegate to useAuthStore().logout()"
  await auth.logout()
  router.push({ name: 'login' })
}

interface NavItem {
  label: string
  to: string
  icon: string
}

const navItems: NavItem[] = [
  {
    label: 'Dashboard',
    to: '/dashboard',
    icon: 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6',
  },
  {
    label: 'Clients',
    to: '/clients',
    icon: 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z',
  },
  {
    label: 'Products',
    to: '/products',
    icon: 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4',
  },
  {
    label: 'Services',
    to: '/services',
    icon: 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 11-6 0 3 3 0 016 0z',
  },
  {
    label: 'Sales',
    to: '/sales',
    icon: 'M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z',
  },
]

function isActive(to: string): boolean {
  return route.path === to || route.path.startsWith(to + '/')
}
</script>

<template>
  <!-- ADR-F8: Sidebar is OUTSIDE <RouterView /> — does not remount on route change -->
  <aside
    class="flex flex-col h-screen bg-surface-container-low border-r border-outline-variant transition-all duration-300 ease-in-out overflow-hidden shrink-0"
    :style="{ width: collapsed ? '64px' : '280px' }"
    aria-label="Main navigation"
  >
    <!-- Brand / toggle header — h-14 with border-b matches AppLayout header exactly (1px border inside the height box, not stacked below). -->
    <div
      class="flex items-center h-14 px-sm shrink-0 border-b border-outline-variant"
      :class="collapsed ? 'justify-center' : 'justify-between px-md'"
    >
      <span v-if="!collapsed" class="text-headline-md text-on-surface font-semibold truncate"
        >Alix</span
      >
      <button
        class="h-8 w-8 flex items-center justify-center rounded-md text-on-surface-variant hover:bg-surface-container-high transition-colors"
        :aria-label="collapsed ? 'Expand sidebar' : 'Collapse sidebar'"
        @click="toggle"
      >
        <!-- Chevron icon — points left when expanded, right when collapsed -->
        <svg
          class="w-4 h-4 transition-transform duration-300"
          :class="{ 'rotate-180': collapsed }"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          viewBox="0 0 24 24"
          aria-hidden="true"
        >
          <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
        </svg>
      </button>
    </div>

    <!-- Nav items -->
    <nav class="flex-1 overflow-y-auto py-sm" aria-label="Primary navigation">
      <ul class="space-y-xs px-xs">
        <li v-for="item in navItems" :key="item.to">
          <RouterLink
            :to="item.to"
            class="flex items-center h-10 rounded-md text-body-md transition-colors group focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
            :class="[
              collapsed ? 'justify-center' : 'gap-sm px-sm',
              isActive(item.to)
                ? 'bg-secondary-container text-on-secondary-container font-semibold'
                : 'text-on-surface-variant hover:bg-surface-container-high hover:text-on-surface',
            ]"
            :title="collapsed ? item.label : undefined"
          >
            <!-- Icon (always visible) -->
            <svg
              class="w-5 h-5 shrink-0"
              fill="none"
              stroke="currentColor"
              stroke-width="1.5"
              viewBox="0 0 24 24"
              aria-hidden="true"
            >
              <path stroke-linecap="round" stroke-linejoin="round" :d="item.icon" />
            </svg>
            <!-- Label (hidden in collapsed state) -->
            <span
              class="truncate transition-all duration-200"
              :class="collapsed ? 'opacity-0 w-0 overflow-hidden' : 'opacity-100'"
            >
              {{ item.label }}
            </span>
          </RouterLink>
        </li>
      </ul>
    </nav>

    <Separator />

    <!-- Footer: user identity + logout -->
    <div class="py-sm px-xs shrink-0">
      <!-- User info (collapsed: just avatar) -->
      <div
        v-if="auth.user"
        class="flex items-center py-xs rounded-md mb-xs"
        :class="collapsed ? 'justify-center' : 'gap-sm px-sm'"
      >
        <!-- Avatar circle with initials -->
        <div
          class="h-7 w-7 rounded-full bg-primary flex items-center justify-center text-on-primary text-body-sm font-semibold shrink-0"
        >
          {{ auth.user.name.charAt(0).toUpperCase() }}
        </div>
        <span v-show="!collapsed" class="text-body-sm text-on-surface-variant truncate">
          {{ auth.user.email }}
        </span>
      </div>

      <!-- Logout button -->
      <button
        class="flex items-center h-9 w-full rounded-md text-body-md text-error hover:bg-error/10 transition-colors"
        :class="collapsed ? 'justify-center' : 'gap-sm px-sm'"
        :title="collapsed ? 'Log out' : undefined"
        @click="handleLogout"
      >
        <!-- Logout icon -->
        <svg
          class="w-5 h-5 shrink-0"
          fill="none"
          stroke="currentColor"
          stroke-width="1.5"
          viewBox="0 0 24 24"
          aria-hidden="true"
        >
          <path
            stroke-linecap="round"
            stroke-linejoin="round"
            d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75"
          />
        </svg>
        <span
          class="transition-all duration-200"
          :class="collapsed ? 'opacity-0 w-0 overflow-hidden' : 'opacity-100'"
        >
          Log out
        </span>
      </button>
    </div>
  </aside>
</template>
