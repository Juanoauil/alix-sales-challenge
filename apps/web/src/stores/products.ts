import { defineStore } from 'pinia'
import { ref } from 'vue'
import client from '@/api/client'
import type { Product, ProductPayload } from '@/types/product'

// ADR-F1: explicit per-entity store, NOT generic useCrud<T>.
// ADR-F5: no optimistic UI — every mutation re-fetches the list after success.
// ADR-B8: index endpoint returns paginated envelope { data: Product[], meta, links }.
//          Read response.data.data (paginator's own `data` key).
// ADR-B7: single-resource endpoints return bare JSON. Read response.data directly.

export const useProductsStore = defineStore('products', () => {
  const items = ref<Product[]>([])
  const loading = ref(false)
  const error = ref<string | null>(null)

  async function list(): Promise<void> {
    loading.value = true
    error.value = null
    try {
      // per_page=200 loads all demo data (10 rows) in a single page (ADR-B8)
      const response = await client.get<{ data: Product[] }>('/api/products', {
        params: { per_page: 200 },
      })
      items.value = response.data.data
    } catch (e) {
      error.value = 'Failed to load products'
      throw e
    } finally {
      loading.value = false
    }
  }

  async function create(payload: ProductPayload): Promise<Product> {
    const response = await client.post<Product>('/api/products', payload)
    await list() // ADR-F5: re-fetch after success (no optimistic update)
    return response.data
  }

  async function update(id: number, payload: Partial<ProductPayload>): Promise<Product> {
    const response = await client.patch<Product>(`/api/products/${id}`, payload)
    await list() // ADR-F5
    return response.data
  }

  async function remove(id: number): Promise<void> {
    await client.delete(`/api/products/${id}`)
    await list() // ADR-F5
  }

  return { items, loading, error, list, create, update, remove }
})
