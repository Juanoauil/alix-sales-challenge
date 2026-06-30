import { z } from 'zod'

/**
 * Zod schema for a single line item.
 * XOR: exactly one of product_id / service_id must be non-null.
 * Mirrors StoreSaleRequest validation — client-side precheck before the API call.
 */
const lineItemSchema = z
  .object({
    product_id: z.coerce.number().int().positive().nullable(),
    service_id: z.coerce.number().int().positive().nullable(),
    quantity: z.coerce.number().int().min(1, { message: 'Quantity must be at least 1' }),
  })
  .refine((v) => (v.product_id !== null) !== (v.service_id !== null), {
    message: 'Each line must be either a product or a service',
  })

/**
 * Zod schema for the full sale creation form.
 */
export const saleSchema = z.object({
  client_id: z.coerce.number().int().positive({ message: 'Client is required' }),
  sale_date: z.string().min(1, { message: 'Sale date is required' }),
  items: z.array(lineItemSchema).min(1, { message: 'At least one line item is required' }),
})

export type SaleFormValues = z.infer<typeof saleSchema>
