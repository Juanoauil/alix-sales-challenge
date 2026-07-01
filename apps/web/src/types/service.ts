import type { Product } from './product'

// `requiredProduct` is the eager-loaded relation shape from ServiceResource.
// required_product_id is now mandatory (every service is tied to a product), but
// the eager-loaded `required_product` object can still be null if the referenced
// Product is soft-deleted (Eloquent default scope excludes trashed).
// Components MUST handle that null gracefully.
export interface Service {
  id: number
  name: string
  description: string | null
  price: string // decimal serialised as string — same pattern as Product.price
  required_product_id: number
  // stock included so the sale form can grey out services whose product is empty.
  required_product: Pick<Product, 'id' | 'name' | 'stock'> | null
  created_at: string
  updated_at: string
}

// Payload sent on POST /api/services and PATCH /api/services/{id}.
export interface ServicePayload {
  name: string
  description?: string | null
  price: number
  required_product_id: number
}
