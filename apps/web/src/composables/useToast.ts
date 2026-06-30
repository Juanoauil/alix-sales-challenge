// Thin wrapper around vue-sonner's static toast object. Centralizes the import
// so future changes (e.g., swap library, add analytics, prefix messages) live
// in one file. ADR-3 + ADR-4.
import { toast } from 'vue-sonner'

export function useToast() {
  return {
    success: (message: string) => toast.success(message),
    error: (message: string) => toast.error(message),
  }
}
