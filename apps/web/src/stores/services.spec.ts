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
import { useServicesStore } from './services'

describe('useServicesStore — toast wiring', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    successMock.mockClear()
    errorMock.mockClear()
    vi.mocked(apiClient.get).mockResolvedValue({ data: { data: [] } } as any)
  })

  // create — success
  it('fires success toast on create', async () => {
    vi.mocked(apiClient.post).mockResolvedValue({ data: { id: 1 } } as any)
    const store = useServicesStore()
    await store.create({ name: 'Service A', price: '20.00' } as any)
    expect(successMock).toHaveBeenCalledWith('Service created')
    expect(errorMock).not.toHaveBeenCalled()
  })

  // create — failure
  it('fires error toast and rethrows on create failure', async () => {
    vi.mocked(apiClient.post).mockRejectedValue(new Error('boom'))
    const store = useServicesStore()
    await expect(store.create({ name: 'Service A', price: '20.00' } as any)).rejects.toThrow('boom')
    expect(errorMock).toHaveBeenCalledWith('Failed to create service')
    expect(successMock).not.toHaveBeenCalled()
  })

  // update — success
  it('fires success toast on update', async () => {
    vi.mocked(apiClient.patch).mockResolvedValue({ data: { id: 1 } } as any)
    const store = useServicesStore()
    await store.update(1, { name: 'Service B' } as any)
    expect(successMock).toHaveBeenCalledWith('Service updated')
    expect(errorMock).not.toHaveBeenCalled()
  })

  // update — failure
  it('fires error toast and rethrows on update failure', async () => {
    vi.mocked(apiClient.patch).mockRejectedValue(new Error('boom'))
    const store = useServicesStore()
    await expect(store.update(1, { name: 'Service B' } as any)).rejects.toThrow('boom')
    expect(errorMock).toHaveBeenCalledWith('Failed to update service')
    expect(successMock).not.toHaveBeenCalled()
  })

  // remove — success
  it('fires success toast on remove', async () => {
    vi.mocked(apiClient.delete).mockResolvedValue({} as any)
    const store = useServicesStore()
    await store.remove(1)
    expect(successMock).toHaveBeenCalledWith('Service deleted')
    expect(errorMock).not.toHaveBeenCalled()
  })

  // remove — failure
  it('fires error toast and rethrows on remove failure', async () => {
    vi.mocked(apiClient.delete).mockRejectedValue(new Error('boom'))
    const store = useServicesStore()
    await expect(store.remove(1)).rejects.toThrow('boom')
    expect(errorMock).toHaveBeenCalledWith('Failed to delete service')
    expect(successMock).not.toHaveBeenCalled()
  })
})
