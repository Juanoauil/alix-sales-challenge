import { createRouter, createWebHistory } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import AppLayout from '@/components/layout/AppLayout.vue'

declare module 'vue-router' {
  interface RouteMeta {
    requiresAuth?: boolean
  }
}

const routes = [
  // Public route — login page renders WITHOUT AppLayout (no sidebar/header chrome)
  {
    path: '/login',
    name: 'login',
    component: () => import('@/views/LoginView.vue'),
    meta: { requiresAuth: false },
  },

  // ADR-F8: AppLayout is the parent route for ALL authenticated routes.
  // meta.requiresAuth on the parent cascades to all children via the guard below.
  {
    path: '/',
    component: AppLayout,
    meta: { requiresAuth: true },
    children: [
      // Redirect bare "/" to /dashboard
      {
        path: '',
        redirect: '/dashboard',
      },
      {
        path: 'dashboard',
        name: 'dashboard',
        component: () => import('@/views/DashboardView.vue'),
      },
      {
        path: 'clients',
        name: 'clients',
        component: () => import('@/views/ClientsView.vue'),
      },
      {
        path: 'products',
        name: 'products',
        component: () => import('@/views/ProductsView.vue'),
      },
      {
        path: 'services',
        name: 'services',
        component: () => import('@/views/ServicesView.vue'),
      },
      {
        path: 'sales',
        name: 'sales',
        component: () => import('@/views/SalesView.vue'),
      },
    ],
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

  // Children inherit parent meta; check matched records so /dashboard (child of requiresAuth parent)
  // is correctly treated as protected even though it has no explicit meta.requiresAuth.
  const routeRequiresAuth = to.matched.every((record) => record.meta.requiresAuth !== false)

  if (routeRequiresAuth && auth.user === null) {
    return { name: 'login' }
  }

  if (to.name === 'login' && auth.user !== null) {
    return { name: 'dashboard' }
  }

  // undefined → allow navigation
})

export default router
