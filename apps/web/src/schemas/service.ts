import { z } from 'zod'

// Mirrors StoreServiceRequest / UpdateServiceRequest rules:
//   name: required|string|max:255
//   description: nullable|string
//   price: required|numeric|min:0
//   required_product_id: required|exists:products,id (where deleted_at IS NULL)
//
// required_product_id is mandatory — a service's availability is tied to its product's stock.
// The FK existence + not-trashed check is enforced server-side.
export const serviceSchema = z.object({
  name: z.string().min(1, { message: 'Name is required' }).max(255),
  description: z.string().optional().nullable(),
  price: z.coerce
    .number({ message: 'Price must be a number' })
    .min(0, { message: 'Price must be 0 or greater' }),
  required_product_id: z.coerce
    .number({ message: 'Required product is required' })
    .int()
    .positive({ message: 'Required product is required' }),
})

export type ServiceFormValues = z.infer<typeof serviceSchema>
