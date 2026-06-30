import { defineStore } from 'pinia'
import { ref } from 'vue'
import client from '@/api/client'
import type { Service, ServicePayload } from '@/types/service'

// ADR-F1: explicit per-entity store, NOT generic useCrud<T>.
// ADR-F5: no optimistic UI — every mutation re-fetches the list after success.
// ADR-B8: index endpoint returns paginated envelope { data: Service[], meta, links }.
//          Read response.data.data (paginator's own `data` key).
// ADR-B7: single-resource endpoints return bare JSON. Read response.data directly.
// ADR-B9: index eager-loads requiredProduct (ServiceController::index uses with('requiredProduct')).

export const useServicesStore = defineStore('services', () => {
  const items = ref<Service[]>([])
  const loading = ref(false)
  const error = ref<string | null>(null)

  async function list(): Promise<void> {
    loading.value = true
    error.value = null
    try {
      // per_page=200 loads all demo data (10 rows) in a single page (ADR-B8)
      const response = await client.get<{ data: Service[] }>('/api/services', {
        params: { per_page: 200 },
      })
      items.value = response.data.data
    } catch (e) {
      error.value = 'Failed to load services'
      throw e
    } finally {
      loading.value = false
    }
  }

  async function create(payload: ServicePayload): Promise<Service> {
    const response = await client.post<Service>('/api/services', payload)
    await list() // ADR-F5: re-fetch after success (no optimistic update)
    return response.data
  }

  async function update(id: number, payload: Partial<ServicePayload>): Promise<Service> {
    const response = await client.patch<Service>(`/api/services/${id}`, payload)
    await list() // ADR-F5
    return response.data
  }

  async function remove(id: number): Promise<void> {
    await client.delete(`/api/services/${id}`)
    await list() // ADR-F5
  }

  return { items, loading, error, list, create, update, remove }
})
