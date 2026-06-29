import { defineStore } from 'pinia'
import { ref } from 'vue'
import client from '@/api/client'
import type { User } from '@/types/user'

export const useAuthStore = defineStore('auth', () => {
  const user = ref<User | null>(null)

  async function login(email: string, password: string): Promise<void> {
    // CSRF cookie MUST be fetched before any POST. Section 2.2 critical sequence #1.
    await client.get('/sanctum/csrf-cookie')

    const response = await client.post<User>('/api/login', { email, password })
    user.value = response.data
  }

  async function logout(): Promise<void> {
    await client.post('/api/logout')
    user.value = null
  }

  async function fetchUser(): Promise<void> {
    try {
      // ADR-005 — silent: true tells the interceptor to skip the 401 redirect.
      const response = await client.get<User>('/api/user', { silent: true })
      user.value = response.data
    } catch (error) {
      // ADR-005 — swallow 401 (expected for guests). Rethrow anything else
      // so unexpected errors surface in the console / boundary.
      if ((error as { response?: { status?: number } }).response?.status !== 401) {
        throw error
      }
      // 401 → user stays null. Caller (router guard) decides what to do.
    }
  }

  return { user, login, logout, fetchUser }
})
