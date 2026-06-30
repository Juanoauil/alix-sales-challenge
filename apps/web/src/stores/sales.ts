import { defineStore } from 'pinia'
import { ref } from 'vue'
import apiClient from '@/api/client'
import type { Sale, SalePayload, SaleListParams } from '@/types/sale'

/**
 * useSalesStore — composition-style Pinia store for the Sales entity.
 *
 * ADR-9: NO update, NO remove — sales are append-only.
 * ADR-11: list() accepts filter params forwarded to the server (server-side filtering).
 * ADR-F5: re-fetch after create (no optimistic UI).
 */
export const useSalesStore = defineStore('sales', () => {
  const items = ref<Sale[]>([])
  const current = ref<Sale | null>(null)
  const loading = ref(false)
  const error = ref<string | null>(null)

  /**
   * Fetch paginated/filtered sales from GET /api/sales.
   * ADR-11: params are forwarded as query strings for server-side filtering.
   */
  async function list(params: SaleListParams = {}): Promise<void> {
    loading.value = true
    error.value = null
    try {
      const response = await apiClient.get<{ data: Sale[] }>('/api/sales', {
        params: { per_page: 50, ...params },
      })
      items.value = response.data.data
    } catch (e) {
      error.value = 'Failed to load sales'
      throw e
    } finally {
      loading.value = false
    }
  }

  /**
   * Fetch a single sale with full line items from GET /api/sales/{id}.
   * Populates current ref. Used by SaleDetailDialog.
   */
  async function fetch(id: number): Promise<Sale> {
    loading.value = true
    try {
      const response = await apiClient.get<Sale>(`/api/sales/${id}`)
      current.value = response.data
      return response.data
    } finally {
      loading.value = false
    }
  }

  /**
   * Create a new sale via POST /api/sales.
   * Re-fetches the list after success (ADR-F5).
   * Does NOT catch — let the caller (SaleForm) handle 422 errors with setErrors().
   */
  async function create(payload: SalePayload): Promise<Sale> {
    const response = await apiClient.post<Sale>('/api/sales', payload)
    await list() // ADR-F5: re-fetch after mutation
    return response.data
  }

  // NO update() — ADR-9 (append-only)
  // NO remove() — ADR-9 (append-only)

  return { items, current, loading, error, list, fetch, create }
})
