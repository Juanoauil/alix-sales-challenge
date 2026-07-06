import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent } from '@testing-library/vue'
import { createPinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import ProductsView from './ProductsView.vue'

// ── Hoisted mocks ──────────────────────────────────────────────────────────────
const { mockList, mockCreate, mockRemove, mockProductsStore } = vi.hoisted(() => {
  const mockList = vi.fn().mockResolvedValue(undefined)
  const mockCreate = vi
    .fn()
    .mockResolvedValue({ id: 11, name: 'Widget X', price: '9.99', stock: 5 })
  const mockRemove = vi.fn().mockResolvedValue(undefined)

  const mockProductsStore = {
    items: [
      { id: 1, name: 'Widget A', description: 'Desc A', price: '19.99', stock: 10 },
      { id: 2, name: 'Gadget B', description: null, price: '0.00', stock: 0 },
    ],
    loading: false,
    error: null as string | null,
    list: mockList,
    create: mockCreate,
    remove: mockRemove,
    update: vi.fn(),
  }

  return { mockList, mockCreate, mockRemove, mockProductsStore }
})

// ── Store mock ─────────────────────────────────────────────────────────────────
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

vi.mock('@/components/entities/ProductForm.vue', () => ({
  default: {
    name: 'ProductForm',
    props: ['mode', 'initialData'],
    emits: ['success'],
    template: '<div data-testid="product-form">ProductForm stub</div>',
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
    routes: [{ path: '/products', name: 'products', component: ProductsView }],
  })

  return render(ProductsView, {
    global: { plugins: [createPinia(), router] },
  })
}

// ── Suite ──────────────────────────────────────────────────────────────────────
describe('ProductsView', () => {
  beforeEach(() => {
    mockList.mockClear()
    mockCreate.mockClear()
    mockRemove.mockClear()
    mockProductsStore.error = null
    mockProductsStore.loading = false
  })

  // §13.2-a — heading and "New Product" button present
  it('renders "Products" heading and "New Product" button', () => {
    renderView()
    expect(screen.getByText('Products')).toBeTruthy()
    expect(screen.getByRole('button', { name: /new product/i })).toBeTruthy()
  })

  // §13.2-b — store.list() called on mount
  it('calls productsStore.list() on mount', () => {
    renderView()
    expect(mockList).toHaveBeenCalledOnce()
  })

  // §13.2-c — "New Product" button opens Sheet
  it('opens the Sheet with "New Product" title when toolbar button is clicked', async () => {
    renderView()
    expect(screen.queryByText('New Product', { selector: 'h2' })).toBeNull()

    await fireEvent.click(screen.getByRole('button', { name: /new product/i }))

    expect(screen.getByText('New Product', { selector: 'h2' })).toBeTruthy()
  })

  // §13.2-d — error banner shown when store.error is set
  it('shows an error banner when productsStore.error is set', () => {
    mockProductsStore.error = 'Failed to load products'
    renderView()
    expect(screen.getByText('Failed to load products')).toBeTruthy()
    expect(screen.getByRole('button', { name: /retry/i })).toBeTruthy()
  })
})
