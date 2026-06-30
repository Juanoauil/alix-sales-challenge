import { defineStore } from 'pinia'
import { ref } from 'vue'
import apiClient from '@/api/client'
import type { DashboardData, Period } from '@/types/dashboard'

/**
 * useDashboardStore — composition-style Pinia store for the Dashboard surface.
 *
 * ADR-1: single endpoint — fetch(period) is the only action.
 * ADR-7: backend returns a flat envelope; we store it as-is in `current`.
 *
 * NO list/create/update/remove — dashboard is read-only.
 */
export const useDashboardStore = defineStore('dashboard', () => {
  const current = ref<DashboardData | null>(null)
  const loading = ref(false)
  const error   = ref<string | null>(null)

  /**
   * Fetch the dashboard aggregate for the given period.
   * Sets loading during the request; sets error on failure.
   */
  async function fetch(period: Period): Promise<void> {
    loading.value = true
    error.value = null
    try {
      const response = await apiClient.get<DashboardData>('/api/dashboard', {
        params: { period },
      })
      current.value = response.data
    } catch (e) {
      error.value = 'Failed to load dashboard'
      throw e
    } finally {
      loading.value = false
    }
  }

  return { current, loading, error, fetch }
})
