import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent } from '@testing-library/vue'
import { createPinia } from 'pinia'
import { createRouter, createMemoryHistory } from 'vue-router'
import DashboardView from './DashboardView.vue'

// ── Hoisted mocks (vi.hoisted runs before imports are evaluated) ──────────────

const { mockFetch, mockDashboardStore } = vi.hoisted(() => {
  const mockFetch = vi.fn().mockResolvedValue(undefined)

  const mockDashboardStore = {
    current: null as null | {
      period: string
      starts_at: string
      ends_at: string
      total_revenue: string
      total_sales: number
      avg_ticket: string
      sales_per_day: unknown[]
      top_products: unknown[]
      top_clients: unknown[]
    },
    loading: false,
    error: null as string | null,
    fetch: mockFetch,
  }

  return { mockFetch, mockDashboardStore }
})

// ── Store mock ─────────────────────────────────────────────────────────────────

vi.mock('@/stores/dashboard', () => ({
  useDashboardStore: () => mockDashboardStore,
}))

// ── Stub AG Charts — avoid canvas/WebGL quirks in jsdom ──────────────────────

vi.mock('ag-charts-vue3', () => ({
  AgCharts: {
    name: 'AgCharts',
    props: ['options'],
    template: '<div data-testid="ag-charts"></div>',
  },
}))

// ── Stub shadcn-vue UI components ─────────────────────────────────────────────

vi.mock('@/components/ui/button', () => ({
  Button: {
    name: 'Button',
    props: ['variant', 'disabled'],
    template: '<button v-bind="$attrs" @click="$emit(\'click\')"><slot /></button>',
  },
}))

// ── Stub KpiCard — prevents dragging in Intl + Tailwind in jsdom ─────────────

vi.mock('@/components/dashboard/KpiCard.vue', () => ({
  default: {
    name: 'KpiCard',
    props: ['label', 'value', 'format'],
    template: '<div data-testid="kpi-card">{{ label }}</div>',
  },
}))

// ── Stub axios client ─────────────────────────────────────────────────────────

vi.mock('@/api/client', () => ({
  default: {
    get: vi.fn().mockResolvedValue({ data: {} }),
    interceptors: { response: { use: vi.fn() } },
  },
}))

// ── Test helpers ──────────────────────────────────────────────────────────────

function renderView() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/dashboard', name: 'dashboard', component: DashboardView }],
  })

  return render(DashboardView, {
    global: { plugins: [createPinia(), router] },
  })
}

const sampleData = {
  period: '30d' as const,
  starts_at: '2026-05-31',
  ends_at: '2026-06-30',
  total_revenue: '600.00',
  total_sales: 3,
  avg_ticket: '200.00',
  sales_per_day: [],
  top_products: [],
  top_clients: [],
}

// ── Suite ──────────────────────────────────────────────────────────────────────

describe('DashboardView', () => {
  beforeEach(() => {
    mockFetch.mockClear()
    mockDashboardStore.current = null
    mockDashboardStore.loading = false
    mockDashboardStore.error = null
  })

  // §10.2 — renders page header and period buttons
  it('renders "Dashboard" heading and period buttons', () => {
    renderView()
    expect(screen.getByText('Dashboard')).toBeTruthy()
    expect(screen.getByRole('button', { name: '7d' })).toBeTruthy()
    expect(screen.getByRole('button', { name: '30d' })).toBeTruthy()
    expect(screen.getByRole('button', { name: '90d' })).toBeTruthy()
  })

  // §10.3 — calls fetch 30d on mount
  it('calls fetch with "30d" on mount', () => {
    renderView()
    expect(mockFetch).toHaveBeenCalledOnce()
    expect(mockFetch).toHaveBeenCalledWith('30d')
  })

  // §10.4 — clicking 7d calls fetch 7d
  it('clicking "7d" calls fetch with "7d"', async () => {
    renderView()
    const btn7d = screen.getByRole('button', { name: '7d' })
    await fireEvent.click(btn7d)
    expect(mockFetch).toHaveBeenCalledWith('7d')
  })

  // §10.5 — renders 3 KPI cards when store has data
  it('renders 3 KPI cards when store has data', () => {
    mockDashboardStore.current = sampleData
    mockDashboardStore.loading = false
    renderView()
    const cards = screen.getAllByTestId('kpi-card')
    expect(cards).toHaveLength(3)
  })

  // §10.6 — shows loading text when loading is true
  it('shows "Loading dashboard…" when loading is true and hides KPI cards', () => {
    mockDashboardStore.loading = true
    mockDashboardStore.current = null
    renderView()
    expect(screen.getByText('Loading dashboard…')).toBeTruthy()
    expect(screen.queryByTestId('kpi-card')).toBeNull()
  })

  // §10.7 — shows empty contextual message when total_sales is 0
  it('shows "No sales in this period" message when total_sales is 0', () => {
    mockDashboardStore.current = { ...sampleData, total_sales: 0 }
    mockDashboardStore.loading = false
    renderView()
    expect(screen.getByText(/No sales in this period/)).toBeTruthy()
  })
})
