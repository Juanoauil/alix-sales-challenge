import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent } from '@testing-library/vue'
import { createPinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import ServicesView from './ServicesView.vue'

// ── Hoisted mocks ──────────────────────────────────────────────────────────────
const { mockServicesList, mockProductsList, mockServicesStore, mockProductsStore } = vi.hoisted(
  () => {
    const mockServicesList = vi.fn().mockResolvedValue(undefined)
    const mockProductsList = vi.fn().mockResolvedValue(undefined)

    const mockServicesStore = {
      items: [
        {
          id: 1,
          name: 'Premium Support',
          price: '99.99',
          required_product: { id: 1, name: 'Widget A' },
          required_product_id: 1,
        },
        {
          id: 2,
          name: 'Basic Consulting',
          price: '49.99',
          required_product: { id: 2, name: 'Gadget B' },
          required_product_id: 2,
        },
      ],
      loading: false,
      error: null as string | null,
      list: mockServicesList,
      create: vi.fn().mockResolvedValue({}),
      remove: vi.fn().mockResolvedValue(undefined),
      update: vi.fn(),
    }

    const mockProductsStore = {
      // Start with items already loaded — tests the guard (should NOT call list again)
      items: [
        { id: 1, name: 'Widget A', price: '19.99', stock: 10 },
        { id: 2, name: 'Gadget B', price: '5.00', stock: 100 },
      ],
      loading: false,
      error: null as string | null,
      list: mockProductsList,
    }

    return { mockServicesList, mockProductsList, mockServicesStore, mockProductsStore }
  },
)

// ── Store mocks ────────────────────────────────────────────────────────────────
vi.mock('@/stores/services', () => ({
  useServicesStore: () => mockServicesStore,
}))

vi.mock('@/stores/products', () => ({
  useProductsStore: () => mockProductsStore,
}))

// ── Stub shadcn-vue UI components (reka-ui not hoisted in container) ──────────
vi.mock('@/components/ui/button', () => ({
  Button: {
    name: 'Button',
    props: ['variant', 'disabled'],
    template: '<button v-bind="$attrs" @click="$emit(\'click\')"><slot /></button>',
  },
}))

vi.mock('@/components/ui/sheet', () => ({
  Sheet: {
    name: 'Sheet',
    props: ['open'],
    emits: ['update:open'],
    template: '<div v-if="open"><slot /></div>',
  },
  SheetContent: { name: 'SheetContent', template: '<div><slot /></div>' },
  SheetHeader: { name: 'SheetHeader', template: '<div><slot /></div>' },
  SheetTitle: { name: 'SheetTitle', template: '<h2><slot /></h2>' },
}))

vi.mock('@/components/ui/dialog', () => ({
  Dialog: {
    name: 'Dialog',
    props: ['open'],
    emits: ['update:open'],
    template: '<div v-if="open"><slot /></div>',
  },
  DialogContent: { name: 'DialogContent', template: '<div><slot /></div>' },
  DialogHeader: { name: 'DialogHeader', template: '<div><slot /></div>' },
  DialogTitle: { name: 'DialogTitle', template: '<h3><slot /></h3>' },
  DialogDescription: { name: 'DialogDescription', template: '<p><slot /></p>' },
  DialogFooter: { name: 'DialogFooter', template: '<div><slot /></div>' },
}))

vi.mock('@/components/entities/ServiceForm.vue', () => ({
  default: {
    name: 'ServiceForm',
    props: ['mode', 'initialData'],
    emits: ['success'],
    template: '<div data-testid="service-form">ServiceForm stub</div>',
  },
}))

vi.mock('ag-grid-vue3', () => ({
  AgGridVue: {
    name: 'AgGridVue',
    props: ['rowData', 'columnDefs', 'defaultColDef', 'loading'],
    template: '<div data-testid="ag-grid-stub"></div>',
  },
}))

vi.mock('@/api/client', () => ({
  default: {
    get: vi.fn().mockResolvedValue({ data: { data: [] } }),
    post: vi.fn().mockResolvedValue({ data: {} }),
    patch: vi.fn().mockResolvedValue({ data: {} }),
    delete: vi.fn().mockResolvedValue({}),
    interceptors: { response: { use: vi.fn() } },
  },
}))

// ── Test helpers ───────────────────────────────────────────────────────────────
function renderView() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/services', name: 'services', component: ServicesView }],
  })

  return render(ServicesView, {
    global: { plugins: [createPinia(), router] },
  })
}

// ── Suite ──────────────────────────────────────────────────────────────────────
describe('ServicesView', () => {
  beforeEach(() => {
    mockServicesList.mockClear()
    mockProductsList.mockClear()
    mockServicesStore.error = null
    mockServicesStore.loading = false
    // Reset products to "already loaded" state (guard should skip re-fetch)
    mockProductsStore.items = [
      { id: 1, name: 'Widget A', price: '19.99', stock: 10 },
      { id: 2, name: 'Gadget B', price: '5.00', stock: 100 },
    ]
  })

  // §13.3-a — heading and "New Service" button present
  it('renders "Services" heading and "New Service" button', () => {
    renderView()
    expect(screen.getByText('Services')).toBeTruthy()
    expect(screen.getByRole('button', { name: /new service/i })).toBeTruthy()
  })

  // §13.3-b — servicesStore.list() called on mount; productsStore.list() skipped when items present
  it('calls servicesStore.list() on mount but skips productsStore.list() when products already loaded', () => {
    renderView()
    expect(mockServicesList).toHaveBeenCalledOnce()
    // Guard: productsStore.items.length > 0 → list() NOT called again
    expect(mockProductsList).not.toHaveBeenCalled()
  })

  // §13.3-c — productsStore.list() IS called when store is empty (guard triggers)
  it('calls productsStore.list() on mount when products store is empty', () => {
    mockProductsStore.items = []
    renderView()
    expect(mockServicesList).toHaveBeenCalledOnce()
    expect(mockProductsList).toHaveBeenCalledOnce()
  })

  // §13.3-d — "New Service" button opens Sheet
  it('opens the Sheet with "New Service" title when toolbar button is clicked', async () => {
    renderView()
    expect(screen.queryByText('New Service', { selector: 'h2' })).toBeNull()

    await fireEvent.click(screen.getByRole('button', { name: /new service/i }))

    expect(screen.getByText('New Service', { selector: 'h2' })).toBeTruthy()
  })

  // §13.3-e — error banner shown when store.error is set
  it('shows an error banner when servicesStore.error is set', () => {
    mockServicesStore.error = 'Failed to load services'
    renderView()
    expect(screen.getByText('Failed to load services')).toBeTruthy()
    expect(screen.getByRole('button', { name: /retry/i })).toBeTruthy()
  })
})
