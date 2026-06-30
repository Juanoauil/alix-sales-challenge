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
import { useClientsStore } from './clients'

describe('useClientsStore — toast wiring', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    successMock.mockClear()
    errorMock.mockClear()
    // list() re-fetch after mutations resolves to empty array
    vi.mocked(apiClient.get).mockResolvedValue({ data: { data: [] } } as any)
  })

  // create — success
  it('fires success toast on create', async () => {
    vi.mocked(apiClient.post).mockResolvedValue({ data: { id: 1 } } as any)
    const store = useClientsStore()
    await store.create({ name: 'X', email: 'x@y.com' } as any)
    expect(successMock).toHaveBeenCalledWith('Client created')
    expect(errorMock).not.toHaveBeenCalled()
  })

  // create — failure
  it('fires error toast and rethrows on create failure', async () => {
    vi.mocked(apiClient.post).mockRejectedValue(new Error('boom'))
    const store = useClientsStore()
    await expect(store.create({ name: 'X', email: 'x@y.com' } as any)).rejects.toThrow('boom')
    expect(errorMock).toHaveBeenCalledWith('Failed to create client')
    expect(successMock).not.toHaveBeenCalled()
  })

  // update — success
  it('fires success toast on update', async () => {
    vi.mocked(apiClient.patch).mockResolvedValue({ data: { id: 1 } } as any)
    const store = useClientsStore()
    await store.update(1, { name: 'Y' } as any)
    expect(successMock).toHaveBeenCalledWith('Client updated')
    expect(errorMock).not.toHaveBeenCalled()
  })

  // update — failure
  it('fires error toast and rethrows on update failure', async () => {
    vi.mocked(apiClient.patch).mockRejectedValue(new Error('boom'))
    const store = useClientsStore()
    await expect(store.update(1, { name: 'Y' } as any)).rejects.toThrow('boom')
    expect(errorMock).toHaveBeenCalledWith('Failed to update client')
    expect(successMock).not.toHaveBeenCalled()
  })

  // remove — success
  it('fires success toast on remove', async () => {
    vi.mocked(apiClient.delete).mockResolvedValue({} as any)
    const store = useClientsStore()
    await store.remove(1)
    expect(successMock).toHaveBeenCalledWith('Client deleted')
    expect(errorMock).not.toHaveBeenCalled()
  })

  // remove — failure
  it('fires error toast and rethrows on remove failure', async () => {
    vi.mocked(apiClient.delete).mockRejectedValue(new Error('boom'))
    const store = useClientsStore()
    await expect(store.remove(1)).rejects.toThrow('boom')
    expect(errorMock).toHaveBeenCalledWith('Failed to delete client')
    expect(successMock).not.toHaveBeenCalled()
  })
})
