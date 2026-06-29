import axios from 'axios'

// ADR-005 — silent-probe carve-out via custom config field.
// Extend the axios config type so TS understands `silent`.
import 'axios'
declare module 'axios' {
  export interface AxiosRequestConfig {
    silent?: boolean
  }
}

const client = axios.create({
  baseURL: '',
  withCredentials: true,
  headers: {
    'X-Requested-With': 'XMLHttpRequest',
    Accept: 'application/json',
  },
})

// Response interceptor: 401 → redirect to /login, UNLESS the call was
// flagged silent (the router-guard's fetchUser probe on public routes).
client.interceptors.response.use(
  (response) => response,
  async (error) => {
    const status = error?.response?.status
    const isSilent = error?.config?.silent === true

    if (status === 401 && !isSilent) {
      // Dynamic imports to avoid circular dependency with router/stores
      const { default: router } = await import('@/router')
      const { useAuthStore } = await import('@/stores/auth')
      const auth = useAuthStore()
      auth.user = null
      if (router.currentRoute.value.name !== 'login') {
        await router.push({ name: 'login' })
      }
    }

    return Promise.reject(error)
  },
)

// ADR-007 — export ONLY the configured client. Never re-export raw axios.
export default client
