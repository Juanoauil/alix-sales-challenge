/**
 * Dashboard types — design.md §8.
 *
 * These interfaces mirror the flat envelope returned by GET /api/dashboard.
 * ADR-7: no JsonResource on the backend → no `data` wrapper → interfaces map 1:1.
 */

export type Period = '7d' | '30d' | '90d'

export interface SalesPerDay {
  /** YYYY-MM-DD */
  date: string
  /** Decimal as string — from SUM(sales.total) grouped by sale_date (ADR-4) */
  revenue: string
  sales: number
}

export interface TopProduct {
  id: number
  /** Snapshot from sale_items.item_name — ADR-5. Historical truth; NOT a JOIN to products.name. */
  name: string
  /** Decimal as string — from SUM(sale_items.subtotal) */
  revenue: string
  units_sold: number
}

export interface TopClient {
  id: number
  /** From Client::withTrashed() — may be a soft-deleted client (ADR-6). */
  name: string
  /** Decimal as string — from SUM(sales.total) */
  revenue: string
  sales: number
}

export interface DashboardData {
  period: Period
  /** YYYY-MM-DD (inclusive) — server-computed, never accepted from client */
  starts_at: string
  /** YYYY-MM-DD (inclusive) — server-computed, never accepted from client */
  ends_at: string
  /** Decimal as string — "0.00" when total_sales === 0 */
  total_revenue: string
  total_sales: number
  /** Decimal as string — "0.00" when total_sales === 0 (backend guards division-by-zero) */
  avg_ticket: string
  sales_per_day: SalesPerDay[]
  top_products: TopProduct[]
  top_clients: TopClient[]
}
