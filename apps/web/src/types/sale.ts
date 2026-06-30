import type { Client } from './client'
import type { Product } from './product'
import type { Service } from './service'

/**
 * A single line item on a sale.
 * ADR-5: item_name and unit_price are snapshots frozen at sale time.
 * ADR-8: product/service are populated via withTrashed() eager-load on show.
 */
export interface SaleItem {
  id: number
  product_id: number | null
  service_id: number | null
  item_name: string        // ADR-5: snapshot
  quantity: number
  unit_price: string       // decimal serialised as string
  subtotal: string
  product?: Product | null // populated on show via eager-load (withTrashed)
  service?: Service | null
}

/**
 * A sale header record.
 * ADR-8: client populated via withTrashed() eager-load.
 * ADR-9: no update/delete — append-only.
 */
export interface Sale {
  id: number
  client_id: number
  client?: Client | null   // populated via withTrashed eager-load (ADR-8)
  sale_date: string        // ISO date YYYY-MM-DD
  daily_sequence: number
  total: string            // decimal as string
  items?: SaleItem[]       // populated on show only, NOT on index (ADR-11)
  created_at: string
  updated_at: string
}

/**
 * A single line item in the POST /api/sales payload.
 * XOR: exactly one of product_id / service_id must be non-null.
 */
export interface SaleLineItemPayload {
  product_id: number | null
  service_id: number | null
  quantity: number
}

/**
 * Payload for POST /api/sales.
 * NO unit_price — the Service reads and snapshots price from the live entity (ADR-5).
 */
export interface SalePayload {
  client_id: number
  sale_date: string        // YYYY-MM-DD
  items: SaleLineItemPayload[]
}

/**
 * Query params accepted by GET /api/sales (ADR-11: server-side filtering).
 */
export interface SaleListParams {
  client_id?: number
  date_from?: string
  date_to?: string
  per_page?: number
}
