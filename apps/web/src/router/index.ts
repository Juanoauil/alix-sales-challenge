import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

declare module 'vue-router' {
  interface RouteMeta {
    requiresAuth?: boolean
  }
}

const routes = [
  {
    path: '/',
    redirect: '/dashboard',
  },
  {
    path: '/login',
    name: 'login',
    component: () => import('@/views/LoginView.vue'),
    meta: { requiresAuth: false },
  },
  {
    path: '/dashboard',
    name: 'dashboard',
    component: () => import('@/views/DashboardView.vue'),
    meta: { requiresAuth: true },
  },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
})

// ADR-008 — fetchUser-once caching. Guard runs on EVERY navigation;
// fetchUser only runs when user state is null.
router.beforeEach(async (to) => {
  const auth = useAuthStore()

  if (auth.user === null) {
    // Silent probe — fetchUser swallows 401 internally.
    await auth.fetchUser()
  }

  const requiresAuth = to.meta.requiresAuth !== false

  if (requiresAuth && auth.user === null) {
    return { name: 'login' }
  }

  if (to.name === 'login' && auth.user !== null) {
    return { name: 'dashboard' }
  }

  // undefined → allow navigation
})

export default router
