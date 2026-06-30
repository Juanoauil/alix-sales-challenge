import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'

// Mock the composable BEFORE the store import resolves it.
const successMock = vi.fn()
const errorMock = vi.fn()
vi.mock('@/composables/useToast', () => ({
  useToast: () => ({ success: successMock, error: errorMock }),
}))

// Mock the API client.
vi.mock('@/api/client', () => ({
  default: { get: vi.fn(), post: vi.fn(), patch: vi.fn(), delete: vi.fn() },
}))

import apiClient from '@/api/client'
import { useSalesStore } from './sales'

describe('useSalesStore — toast wiring', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    successMock.mockClear()
    errorMock.mockClear()
    vi.mocked(apiClient.get).mockResolvedValue({ data: { data: [] } } as any)
  })

  // create — success
  it('fires success toast on create', async () => {
    vi.mocked(apiClient.post).mockResolvedValue({ data: { id: 1 } } as any)
    const store = useSalesStore()
    await store.create({ client_id: 1, sale_date: '2026-06-30', items: [] } as any)
    expect(successMock).toHaveBeenCalledWith('Sale created')
    expect(errorMock).not.toHaveBeenCalled()
  })

  // create — failure (422 propagation — throw e preserved per ADR-4)
  it('fires error toast and rethrows on create failure', async () => {
    vi.mocked(apiClient.post).mockRejectedValue(new Error('boom'))
    const store = useSalesStore()
    await expect(
      store.create({ client_id: 1, sale_date: '2026-06-30', items: [] } as any),
    ).rejects.toThrow('boom')
    expect(errorMock).toHaveBeenCalledWith('Failed to create sale')
    expect(successMock).not.toHaveBeenCalled()
  })
})
