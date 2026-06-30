import { z } from 'zod'

// Mirrors StoreProductRequest / UpdateProductRequest rules:
//   name: required|string|max:255
//   description: nullable|string
//   price: required|numeric|min:0|max:99999999.99   (DB column is decimal(10,2))
//   stock: required|integer|min:0|max:2147483647    (DB column is int32)
//
// `z.coerce.number()` handles Input type="number" values (strings from FormData)
// and also accepts numeric strings from the UI before submission.
export const productSchema = z.object({
  name: z.string().min(1, { message: 'Name is required' }).max(255),
  description: z.string().optional().nullable(),
  price: z.coerce
    .number({ message: 'Price must be a number' })
    .min(0, { message: 'Price must be 0 or greater' })
    .max(99999999.99, { message: 'Price must be less than 100,000,000' }),
  stock: z.coerce
    .number({ message: 'Stock must be a number' })
    .int({ message: 'Stock must be a whole number' })
    .min(0, { message: 'Stock must be 0 or greater' })
    .max(2147483647, { message: 'Stock is too large' }),
})

export type ProductFormValues = z.infer<typeof productSchema>
