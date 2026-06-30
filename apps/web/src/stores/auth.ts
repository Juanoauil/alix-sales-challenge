import { defineStore } from 'pinia'
import { ref } from 'vue'
import client from '@/api/client'
import type { User } from '@/types/user'

// Optimistic session hint — NOT the source of truth. Sanctum's httpOnly cookie
// is authoritative; this flag only lets the router skip a probe to /api/user
// when we know we have no session (cold start to /login). The flag can drift
// from the cookie's actual state, so any caller that trusts it MUST be ready
// to handle a 401 from the next real request.
const SESSION_FLAG_KEY = 'alix:has-session'

function setSessionFlag(): void {
  try {
    sessionStorage.setItem(SESSION_FLAG_KEY, '1')
  } catch {
    // sessionStorage unavailable (privacy mode, etc.) — silently degrade
  }
}

function clearSessionFlag(): void {
  try {
    sessionStorage.removeItem(SESSION_FLAG_KEY)
  } catch {
    // noop
  }
}

function readSessionFlag(): boolean {
  try {
    return sessionStorage.getItem(SESSION_FLAG_KEY) === '1'
  } catch {
    return false
  }
}

export const useAuthStore = defineStore('auth', () => {
  const user = ref<User | null>(null)

  async function login(email: string, password: string): Promise<void> {
    // CSRF cookie MUST be fetched before any POST. Section 2.2 critical sequence #1.
    await client.get('/sanctum/csrf-cookie')

    const response = await client.post<User>('/api/login', { email, password })
    user.value = response.data
    setSessionFlag()
  }

  async function logout(): Promise<void> {
    await client.post('/api/logout')
    user.value = null
    clearSessionFlag()
  }

  async function fetchUser(): Promise<void> {
    try {
      // ADR-005 — silent: true tells the interceptor to skip the 401 redirect.
      const response = await client.get<User>('/api/user', { silent: true })
      user.value = response.data
      setSessionFlag()
    } catch (error) {
      // ADR-005 — swallow 401 (expected for guests). Rethrow anything else
      // so unexpected errors surface in the console / boundary.
      if ((error as { response?: { status?: number } }).response?.status !== 401) {
        throw error
      }
      // 401 → the optimistic flag (if any) was lying; clean it up so the next
      // visit to /login doesn't trigger another wasted probe.
      clearSessionFlag()
    }
  }

  function hasSessionHint(): boolean {
    return readSessionFlag()
  }

  return { user, login, logout, fetchUser, hasSessionHint }
})
