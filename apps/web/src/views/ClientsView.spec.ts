import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent } from '@testing-library/vue'
import { createPinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import ClientsView from './ClientsView.vue'

// ── Hoisted mocks (vi.hoisted runs before imports are evaluated) ──────────────
const { mockList, mockCreate, mockRemove, mockClientsStore } = vi.hoisted(() => {
  const mockList = vi.fn().mockResolvedValue(undefined)
  const mockCreate = vi.fn().mockResolvedValue({ id: 3, name: 'New Corp' })
  const mockRemove = vi.fn().mockResolvedValue(undefined)

  const mockClientsStore = {
    items: [
      { id: 1, name: 'Acme Corp', email: 'acme@example.com', phone: null },
      { id: 2, name: 'Beta LLC', email: null, phone: '+1 555 0001' },
    ],
    loading: false,
    error: null as string | null,
    list: mockList,
    create: mockCreate,
    remove: mockRemove,
    update: vi.fn(),
  }

  return { mockList, mockCreate, mockRemove, mockClientsStore }
})

// ── Store mock ─────────────────────────────────────────────────────────────────
vi.mock('@/stores/clients', () => ({
  useClientsStore: () => mockClientsStore,
}))

// ── Stub shadcn-vue UI components ─────────────────────────────────────────────
// reka-ui is a transitive dep of shadcn-vue and is NOT hoisted to node_modules
// top-level in the Docker container — Vite cannot resolve it in test mode.
// Solution: stub every @/components/ui/* import so the chain never reaches reka-ui.

vi.mock('@/components/ui/button', () => ({
  Button: {
    name: 'Button',
    props: ['variant', 'disabled'],
    template: '<button v-bind="$attrs" @click="$emit(\'click\')"><slot /></button>',
  },
}))

// Sheet: controlled by :open prop — only render content when open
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

// Dialog: same conditional-render pattern as Sheet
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

// ClientForm: stub so we don't drag vee-validate/zod dep tree into this test
vi.mock('@/components/entities/ClientForm.vue', () => ({
  default: {
    name: 'ClientForm',
    props: ['mode', 'initialData'],
    emits: ['success'],
    template: '<div data-testid="client-form">ClientForm stub</div>',
  },
}))

// AG Grid: stub to avoid canvas/DOM quirks in jsdom
vi.mock('ag-grid-vue3', () => ({
  AgGridVue: {
    name: 'AgGridVue',
    props: ['rowData', 'columnDefs', 'defaultColDef', 'loading'],
    template: '<div data-testid="ag-grid-stub"></div>',
  },
}))

// Axios client — prevent real HTTP calls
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
    routes: [{ path: '/clients', name: 'clients', component: ClientsView }],
  })

  return render(ClientsView, {
    global: { plugins: [createPinia(), router] },
  })
}

// ── Suite ──────────────────────────────────────────────────────────────────────
describe('ClientsView', () => {
  beforeEach(() => {
    mockList.mockClear()
    mockCreate.mockClear()
    mockRemove.mockClear()
    mockClientsStore.error = null
    mockClientsStore.loading = false
  })

  // §13.1-a — heading and "New Client" button present
  it('renders "Clients" heading and "New Client" button', () => {
    renderView()
    expect(screen.getByText('Clients')).toBeTruthy()
    expect(screen.getByRole('button', { name: /new client/i })).toBeTruthy()
  })

  // §13.1-b — store.list() is called on mount
  it('calls clientsStore.list() on mount', () => {
    renderView()
    expect(mockList).toHaveBeenCalledOnce()
  })

  // §13.1-c — "New Client" button opens the Sheet
  it('opens the Sheet with "New Client" title when toolbar button is clicked', async () => {
    renderView()
    // Sheet is closed initially — SheetTitle stub (<h2>) should not be visible
    expect(screen.queryByText('New Client', { selector: 'h2' })).toBeNull()

    await fireEvent.click(screen.getByRole('button', { name: /new client/i }))

    // After click: sheet open = true → stub renders SheetTitle as <h2>
    expect(screen.getByText('New Client', { selector: 'h2' })).toBeTruthy()
  })

  // §13.1-d — error banner shown when store.error is set
  it('shows an error banner when clientsStore.error is set', () => {
    mockClientsStore.error = 'Failed to load clients'
    renderView()
    expect(screen.getByText('Failed to load clients')).toBeTruthy()
    expect(screen.getByRole('button', { name: /retry/i })).toBeTruthy()
  })
})
