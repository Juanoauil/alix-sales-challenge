// ADR-006 pattern — explicit subset of the ClientResource shape.
// Only fields the SPA consumes. Timestamps are ISO 8601 strings (Laravel serialises
// Carbon as string). `email` and `phone` are nullable per the backend schema.
export interface Client {
  id: number
  name: string
  email: string | null
  phone: string | null
  created_at: string
  updated_at: string
}

// Payload sent on POST /api/clients and PATCH /api/clients/{id}.
// `email` and `phone` are optional (not required to be present in PATCH payloads).
export interface ClientPayload {
  name: string
  email?: string | null
  phone?: string | null
}
