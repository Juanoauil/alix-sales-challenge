import { z } from 'zod'

// Mirrors StoreClientRequest / UpdateClientRequest rules:
//   name: required|string|max:255
//   email: nullable|email|max:255
//   phone: nullable|string|max:50
//
// `.optional()` allows the field to be absent from PATCH payloads.
// `.nullable()` allows it to be explicitly null.
// The UX gate only — FormRequest is the authoritative validation contract.
export const clientSchema = z.object({
  name: z.string().min(1, { message: 'Name is required' }).max(255),
  email: z
    .string()
    .email({ message: 'Enter a valid email address' })
    .max(255)
    .optional()
    .nullable(),
  phone: z.string().max(50).optional().nullable(),
})

export type ClientFormValues = z.infer<typeof clientSchema>
