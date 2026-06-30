import { defineStore } from 'pinia'
import { ref } from 'vue'
import client from '@/api/client'
import { useToast } from '@/composables/useToast'
import type { Client, ClientPayload } from '@/types/client'

// ADR-F1: explicit per-entity store, NOT generic useCrud<T>.
// ADR-F5: no optimistic UI — every mutation re-fetches the list after success.
// ADR-B8: index endpoint returns paginated envelope { data: Client[], meta, links }.
//          Read response.data.data (paginator's own `data` key).
// ADR-B7: single-resource endpoints return bare JSON. Read response.data directly.

export const useClientsStore = defineStore('clients', () => {
  const items = ref<Client[]>([])
  const loading = ref(false)
  const error = ref<string | null>(null)
  const toast = useToast() // module-scope inside the factory — OK per ADR-4

  async function list(): Promise<void> {
    loading.value = true
    error.value = null
    try {
      // per_page=200 loads all demo data (12 rows) in a single page (ADR-B8)
      const response = await client.get<{ data: Client[] }>('/api/clients', {
        params: { per_page: 200 },
      })
      items.value = response.data.data
    } catch (e) {
      error.value = 'Failed to load clients'
      throw e
    } finally {
      loading.value = false
    }
  }

  async function create(payload: ClientPayload): Promise<Client> {
    try {
      const response = await client.post<Client>('/api/clients', payload)
      await list() // ADR-F5: re-fetch after success (no optimistic update)
      toast.success('Client created')
      return response.data
    } catch (e) {
      toast.error('Failed to create client')
      throw e
    }
  }

  async function update(id: number, payload: Partial<ClientPayload>): Promise<Client> {
    try {
      const response = await client.patch<Client>(`/api/clients/${id}`, payload)
      await list() // ADR-F5
      toast.success('Client updated')
      return response.data
    } catch (e) {
      toast.error('Failed to update client')
      throw e
    }
  }

  async function remove(id: number): Promise<void> {
    try {
      await client.delete(`/api/clients/${id}`)
      await list() // ADR-F5
      toast.success('Client deleted')
    } catch (e) {
      toast.error('Failed to delete client')
      throw e
    }
  }

  return { items, loading, error, list, create, update, remove }
})
