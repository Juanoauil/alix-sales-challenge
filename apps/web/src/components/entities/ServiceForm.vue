<script setup lang="ts">
import { ref, watch, onMounted } from 'vue'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import { serviceSchema } from '@/schemas/service'
import type { Service, ServicePayload } from '@/types/service'
import { useServicesStore } from '@/stores/services'
import { useProductsStore } from '@/stores/products'
import { FormItem, FormLabel, FormControl, FormMessage } from '@/components/ui/form'
import { Input } from '@/components/ui/input'
import { Button } from '@/components/ui/button'
import {
  Select,
  SelectTrigger,
  SelectContent,
  SelectItem,
  SelectValue,
} from '@/components/ui/select'

// ADR-F4: Vee-Validate + Zod for client-side validation.
// FormRequest is the authoritative contract on the backend.
// 422 errors are mapped into Vee-Validate via setErrors() — same pattern as ProductForm.
//
// CRITICAL GUARD: useProductsStore items may be empty when the user navigates
// directly to /services without visiting /products first. We hydrate on mount
// if the store is empty (spec requirement — "Product dropdown shows only active products").
//
// Select component quirk: SelectRoot converts modelValue to String internally (Reka UI).
// We manage required_product_id as a string in the Select ("null" string for "none") and
// convert to number|null when building the payload.

interface Props {
  mode: 'create' | 'edit'
  initialData?: Partial<Service>
}

const props = defineProps<Props>()
const emit = defineEmits<{
  success: []
}>()

const servicesStore = useServicesStore()
const productsStore = useProductsStore()

// Top-level API error (not field-level — e.g. 500 or generic 422 message)
const submitError = ref<string | null>(null)

// Local ref for the Select value — we use a string because Reka UI Select emits strings.
// We use the sentinel "none" to represent null (no product selected).
const selectedProductId = ref<string>('none')

const { handleSubmit, resetForm, setErrors, defineField, errors } = useForm({
  validationSchema: toTypedSchema(serviceSchema),
})

const [name, nameAttrs] = defineField('name')
const [description, descriptionAttrs] = defineField('description')
const [price, priceAttrs] = defineField('price')

// Guard: hydrate products store if needed (user may have navigated directly to /services).
onMounted(() => {
  if (productsStore.items.length === 0) {
    productsStore.list()
  }
})

// When Sheet opens in edit mode (or switches rows), pre-fill form with existing data.
watch(
  () => props.initialData,
  (data) => {
    resetForm({
      values: {
        name: data?.name ?? '',
        description: data?.description ?? undefined,
        // price is a decimal string in Service type — coerce to number for form
        price: data?.price != null ? parseFloat(data.price) : undefined,
        required_product_id: data?.required_product_id ?? undefined,
      },
    })
    // Sync the Select's local string ref
    selectedProductId.value =
      data?.required_product_id != null ? String(data.required_product_id) : 'none'
    submitError.value = null
  },
  { immediate: true },
)

const onSubmit = handleSubmit(async (values) => {
  submitError.value = null

  // Convert the Select string back to number|null for the payload.
  const resolvedProductId =
    selectedProductId.value !== 'none' ? Number(selectedProductId.value) : null

  const payload: ServicePayload = {
    name: values.name,
    description: values.description ?? null,
    price: values.price,
    required_product_id: resolvedProductId,
  }

  try {
    if (props.mode === 'create') {
      await servicesStore.create(payload)
    } else {
      if (props.initialData?.id == null) {
        submitError.value = 'No service selected for update.'
        return
      }
      await servicesStore.update(props.initialData.id, payload)
    }
    emit('success')
  } catch (e: unknown) {
    // Map 422 field errors from the backend into Vee-Validate field-level errors.
    // Pattern carried from ClientForm / ProductForm (ADR-F4).
    const axiosErr = e as { response?: { status?: number; data?: { errors?: Record<string, string[]>; message?: string } } }
    if (axiosErr.response?.status === 422 && axiosErr.response.data?.errors) {
      const fieldErrors: Record<string, string> = {}
      for (const [field, messages] of Object.entries(axiosErr.response.data.errors)) {
        fieldErrors[field] = Array.isArray(messages) ? messages[0] : messages
      }
      setErrors(fieldErrors)
    } else {
      submitError.value =
        axiosErr.response?.data?.message ?? 'Something went wrong. Please try again.'
    }
  }
})
</script>

<template>
  <form class="flex flex-col gap-y-md" @submit.prevent="onSubmit">
    <!-- Top-level API error banner -->
    <div
      v-if="submitError"
      class="rounded-md bg-error-container px-md py-sm text-sm text-on-error-container"
    >
      {{ submitError }}
    </div>

    <!-- Name (required) -->
    <FormItem>
      <FormLabel>Name <span class="text-error">*</span></FormLabel>
      <FormControl>
        <Input
          v-model="name"
          v-bind="nameAttrs"
          placeholder="Premium Support"
          :class="errors.name ? 'border-error' : ''"
        />
      </FormControl>
      <FormMessage>{{ errors.name }}</FormMessage>
    </FormItem>

    <!-- Description (optional) -->
    <FormItem>
      <FormLabel>Description</FormLabel>
      <FormControl>
        <textarea
          v-model="description"
          v-bind="descriptionAttrs"
          rows="3"
          placeholder="Optional service description"
          class="flex w-full rounded-md border border-outline-variant bg-surface px-sm py-xs text-body-md text-on-surface shadow-sm transition-colors placeholder:text-on-surface-variant focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary disabled:cursor-not-allowed disabled:opacity-50 resize-none"
          :class="errors.description ? 'border-error' : ''"
        />
      </FormControl>
      <FormMessage>{{ errors.description }}</FormMessage>
    </FormItem>

    <!-- Price (required, min 0) -->
    <FormItem>
      <FormLabel>Price <span class="text-error">*</span></FormLabel>
      <FormControl>
        <Input
          v-model="price"
          v-bind="priceAttrs"
          type="number"
          step="0.01"
          min="0"
          placeholder="0.00"
          :class="errors.price ? 'border-error' : ''"
        />
      </FormControl>
      <FormMessage>{{ errors.price }}</FormMessage>
    </FormItem>

    <!-- Required Product (optional Select dropdown) -->
    <!-- Sources from useProductsStore.items — only non-deleted products (no soft-deleted rows in store). -->
    <!-- "none" sentinel = null FK — submitting with no selection sends null to backend. -->
    <FormItem>
      <FormLabel>Required Product</FormLabel>
      <FormControl>
        <Select
          :model-value="selectedProductId"
          @update:model-value="(v) => { selectedProductId = String(v ?? 'none') }"
        >
          <SelectTrigger :class="errors.required_product_id ? 'border-error' : ''">
            <SelectValue placeholder="None (no required product)" />
          </SelectTrigger>
          <SelectContent>
            <!-- "None" option — maps to null FK -->
            <SelectItem value="none">None</SelectItem>
            <!-- Active products from store -->
            <SelectItem
              v-for="product in productsStore.items"
              :key="product.id"
              :value="String(product.id)"
            >
              {{ product.name }}
            </SelectItem>
          </SelectContent>
        </Select>
      </FormControl>
      <FormMessage>{{ errors.required_product_id }}</FormMessage>
    </FormItem>

    <!-- Submit -->
    <div class="flex justify-end pt-sm">
      <Button type="submit" :disabled="servicesStore.loading">
        {{ mode === 'create' ? 'Create Service' : 'Save Changes' }}
      </Button>
    </div>
  </form>
</template>
