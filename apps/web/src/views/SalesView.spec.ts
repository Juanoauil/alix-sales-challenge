import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent } from '@testing-library/vue'
import { createPinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import SalesView from './SalesView.vue'

// ── Hoisted mocks (vi.hoisted runs before imports are evaluated) ──────────────
const { mockSalesList, mockSalesStore, mockClientsStore } = vi.hoisted(() => {
  const mockSalesList = vi.fn().mockResolvedValue(undefined)
  const mockSalesFetch = vi.fn().mockResolvedValue(null)
  const mockSalesCreate = vi.fn().mockResolvedValue({ id: 1, total: '10.00' })
  const mockClientsList = vi.fn().mockResolvedValue(undefined)

  const mockSalesStore = {
    items: [
      {
        id: 1,
        client_id: 1,
        client: { id: 1, name: 'Acme Corp', email: 'acme@example.com', deleted_at: null },
        sale_date: '2026-06-01',
        daily_sequence: 1,
        total: '25.00',
        created_at: '2026-06-01T00:00:00.000000Z',
        updated_at: '2026-06-01T00:00:00.000000Z',
      },
      {
        id: 2,
        client_id: 2,
        client: { id: 2, name: 'Beta LLC', email: null, deleted_at: null },
        sale_date: '2026-06-02',
        daily_sequence: 1,
        total: '50.00',
        created_at: '2026-06-02T00:00:00.000000Z',
        updated_at: '2026-06-02T00:00:00.000000Z',
      },
    ],
    current: null,
    loading: false,
    error: null as string | null,
    list: mockSalesList,
    fetch: mockSalesFetch,
    create: mockSalesCreate,
  }

  const mockClientsStore = {
    items: [
      { id: 1, name: 'Acme Corp', email: 'acme@example.com', phone: null },
      { id: 2, name: 'Beta LLC', email: null, phone: '+1 555 0001' },
    ],
    loading: false,
    error: null,
    list: mockClientsList,
  }

  return { mockSalesList, mockSalesStore, mockClientsStore }
})

// ── Store mocks ────────────────────────────────────────────────────────────────
vi.mock('@/stores/sales', () => ({
  useSalesStore: () => mockSalesStore,
}))

vi.mock('@/stores/clients', () => ({
  useClientsStore: () => mockClientsStore,
}))

// Stub products and services stores referenced by SaleForm
vi.mock('@/stores/products', () => ({
  useProductsStore: () => ({
    items: [],
    loading: false,
    error: null,
    list: vi.fn().mockResolvedValue(undefined),
  }),
}))

vi.mock('@/stores/services', () => ({
  useServicesStore: () => ({
    items: [],
    loading: false,
    error: null,
    list: vi.fn().mockResolvedValue(undefined),
  }),
}))

// ── Stub shadcn-vue UI components ─────────────────────────────────────────────
// reka-ui is a transitive dep of shadcn-vue — not hoisted in Docker test container.
// Stub every @/components/ui/* import to avoid resolution failures.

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

vi.mock('@/components/ui/input', () => ({
  Input: {
    name: 'Input',
    props: [
      'modelValue',
      'type',
      'placeholder',
      'disabled',
      'min',
      'max',
      'step',
      'class',
      'title',
    ],
    emits: ['update:modelValue'],
    template:
      '<input v-bind="$attrs" :value="modelValue" @input="$emit(\'update:modelValue\', $event.target.value)" />',
  },
}))

vi.mock('@/components/ui/select', () => ({
  Select: {
    name: 'Select',
    props: ['modelValue'],
    emits: ['update:modelValue'],
    template: '<div><slot /></div>',
  },
  SelectTrigger: { name: 'SelectTrigger', template: '<div><slot /></div>' },
  SelectContent: { name: 'SelectContent', template: '<div><slot /></div>' },
  SelectItem: { name: 'SelectItem', props: ['value'], template: '<div><slot /></div>' },
  SelectValue: {
    name: 'SelectValue',
    props: ['placeholder'],
    template: '<span>{{ placeholder }}</span>',
  },
}))

vi.mock('@/components/ui/form', () => ({
  FormItem: { name: 'FormItem', template: '<div><slot /></div>' },
  FormLabel: { name: 'FormLabel', template: '<label><slot /></label>' },
  FormControl: { name: 'FormControl', template: '<div><slot /></div>' },
  FormMessage: { name: 'FormMessage', template: '<p><slot /></p>' },
}))

// Stub SaleForm and SaleDetailDialog — prevent dragging in vee-validate/zod/ag-grid
vi.mock('@/components/entities/SaleForm.vue', () => ({
  default: {
    name: 'SaleForm',
    emits: ['success'],
    template: '<div data-testid="sale-form">SaleForm stub</div>',
  },
}))

vi.mock('@/components/entities/SaleDetailDialog.vue', () => ({
  default: {
    name: 'SaleDetailDialog',
    props: ['saleId'],
    template: '<div data-testid="sale-detail-dialog">SaleDetailDialog stub</div>',
  },
}))

// Stub AG Grid — avoid canvas/DOM quirks in jsdom
vi.mock('ag-grid-vue3', () => ({
  AgGridVue: {
    name: 'AgGridVue',
    props: [
      'rowData',
      'columnDefs',
      'defaultColDef',
      'loading',
      'theme',
      'pagination',
      'paginationPageSize',
      'rowModelType',
    ],
    template: '<div data-testid="ag-grid-stub"></div>',
  },
}))

// Stub axios client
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
    routes: [{ path: '/sales', name: 'sales', component: SalesView }],
  })

  return render(SalesView, {
    global: { plugins: [createPinia(), router] },
  })
}

// ── Suite ──────────────────────────────────────────────────────────────────────
describe('SalesView', () => {
  beforeEach(() => {
    mockSalesList.mockClear()
    mockSalesStore.error = null
    mockSalesStore.loading = false
  })

  // §17.2 — renders heading and New Sale button
  it('renders "Sales" heading and "New Sale" button', () => {
    renderView()
    expect(screen.getByText('Sales')).toBeTruthy()
    expect(screen.getByRole('button', { name: /new sale/i })).toBeTruthy()
  })

  // §17.3 — calls salesStore.list() on mount
  it('calls salesStore.list() on mount', () => {
    renderView()
    expect(mockSalesList).toHaveBeenCalledOnce()
  })

  // §17.4 — clicking "New Sale" opens Sheet (SaleForm rendered)
  it('opens the Sheet with SaleForm when "New Sale" is clicked', async () => {
    renderView()
    // Sheet is closed initially — SaleForm stub not visible
    expect(screen.queryByTestId('sale-form')).toBeNull()

    await fireEvent.click(screen.getByRole('button', { name: /new sale/i }))

    // After click: Sheet open → SaleForm stub rendered
    expect(screen.getByTestId('sale-form')).toBeTruthy()
  })

  // §17.5 — error banner shown when salesStore.error is set
  it('shows an error banner when salesStore.error is set', () => {
    mockSalesStore.error = 'Failed to load sales'
    renderView()
    expect(screen.getByText('Failed to load sales')).toBeTruthy()
    expect(screen.getByRole('button', { name: /retry/i })).toBeTruthy()
  })
})
