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

// ADR-008 — fetchUser-once caching. Guard runs on EVERY navigation:
//   • protected route + user null  → always probe (backend is the truth)
//   • /login + user null            → probe ONLY if the optimistic session hint
//                                     (sessionStorage flag set on login success)
//                                     says we might be authenticated. No hint →
//                                     no probe → no 401 noise on cold start.
// If the hint lies ("yes" but cookie is dead), fetchUser receives 401 and clears
// the flag itself, so we land on /login without flashing /dashboard.
router.beforeEach(async (to) => {
  const auth = useAuthStore()

  const goingToLogin = to.name === 'login'
  const shouldProbe =
    auth.user === null && (!goingToLogin || auth.hasSessionHint())

  if (shouldProbe) {
    await auth.fetchUser()
  }

  // Children inherit parent meta; check matched records so /dashboard (child of requiresAuth parent)
  // is correctly treated as protected even though it has no explicit meta.requiresAuth.
  const routeRequiresAuth = to.matched.every((record) => record.meta.requiresAuth !== false)

  if (routeRequiresAuth && auth.user === null) {
    return { name: 'login' }
  }

  if (goingToLogin && auth.user !== null) {
    return { name: 'dashboard' }
  }

  // undefined → allow navigation
})

export default router
