import { z } from 'zod'

// Mirrors StoreServiceRequest / UpdateServiceRequest rules:
//   name: required|string|max:255
//   description: nullable|string
//   price: required|numeric|min:0
//   required_product_id: nullable|exists:products,id (where deleted_at IS NULL)
//
// The FK validation (exists + not trashed) is enforced server-side only.
// Client-side we just accept a nullable number (id from the product dropdown).
export const serviceSchema = z.object({
  name: z.string().min(1, { message: 'Name is required' }).max(255),
  description: z.string().optional().nullable(),
  price: z.coerce.number({ message: 'Price must be a number' }).min(0, { message: 'Price must be 0 or greater' }),
  required_product_id: z.number().nullable().optional(),
})

export type ServiceFormValues = z.infer<typeof serviceSchema>
