// ADR — `price` is a decimal string ("19.99"), NOT a number.
// The backend casts it via `decimal:2` and Laravel serialises it as a string.
// AG Grid valueFormatter should use `parseFloat(params.value)` for display.
export interface Product {
  id: number
  name: string
  description: string | null
  price: string // decimal serialised as string per ADR-B / decimal:2 cast
  stock: number
  created_at: string
  updated_at: string
}

// Payload sent on POST /api/products and PATCH /api/products/{id}.
// `price` is a number in the UI (Input type="number") — the backend accepts numeric.
// `description` is optional (nullable field, omitted in PATCH partial updates).
export interface ProductPayload {
  name: string
  description?: string | null
  price: number
  stock: number
}
