import type { Product } from './product'

// `requiredProduct` is the eager-loaded relation shape from ServiceResource.
// It is null when:
//   - required_product_id is null (no required product)
//   - the referenced Product is soft-deleted (Eloquent default scope excludes trashed)
// Components MUST handle null gracefully (ADR-B5 / spec §5 invariant).
export interface Service {
  id: number
  name: string
  description: string | null
  price: string // decimal serialised as string — same pattern as Product.price
  required_product_id: number | null
  required_product: Pick<Product, 'id' | 'name'> | null
  created_at: string
  updated_at: string
}

// Payload sent on POST /api/services and PATCH /api/services/{id}.
// `required_product_id` is optional — can be omitted or explicitly set to null.
export interface ServicePayload {
  name: string
  description?: string | null
  price: number
  required_product_id?: number | null
}
