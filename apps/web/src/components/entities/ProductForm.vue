<script setup lang="ts">
import { ref, watch } from 'vue'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import { productSchema } from '@/schemas/product'
import type { Product, ProductPayload } from '@/types/product'
import { useProductsStore } from '@/stores/products'
import { FormItem, FormLabel, FormControl, FormMessage } from '@/components/ui/form'
import { Input } from '@/components/ui/input'
import { Button } from '@/components/ui/button'

// ADR-F4: Vee-Validate + Zod for client-side validation.
// FormRequest is the authoritative contract on the backend.
// 422 errors are mapped into Vee-Validate via setErrors() — same pattern as ClientForm.

interface Props {
  mode: 'create' | 'edit'
  initialData?: Partial<Product>
}

const props = defineProps<Props>()
const emit = defineEmits<{
  success: []
}>()

const productsStore = useProductsStore()

// Top-level API error (not field-level — e.g. 500 or generic 422 message)
const submitError = ref<string | null>(null)

const { handleSubmit, resetForm, setErrors, defineField, errors } = useForm({
  validationSchema: toTypedSchema(productSchema),
})

// Define individual fields with Vee-Validate
const [name, nameAttrs] = defineField('name')
const [description, descriptionAttrs] = defineField('description')
const [price, priceAttrs] = defineField('price')
const [stock, stockAttrs] = defineField('stock')

// When the Sheet opens in edit mode, pre-fill the form with existing data.
// Also runs when mode/initialData changes (e.g. switching between rows).
watch(
  () => props.initialData,
  (data) => {
    resetForm({
      values: {
        name: data?.name ?? '',
        description: data?.description ?? undefined,
        // price is a string in the Product type (decimal:2 serialised), coerce to number for form
        price: data?.price != null ? parseFloat(data.price) : undefined,
        stock: data?.stock ?? undefined,
      },
    })
    submitError.value = null
  },
  { immediate: true },
)

const onSubmit = handleSubmit(async (values) => {
  submitError.value = null

  const payload: ProductPayload = {
    name: values.name,
    description: values.description ?? null,
    price: values.price,
    stock: values.stock,
  }

  try {
    if (props.mode === 'create') {
      await productsStore.create(payload)
    } else {
      if (props.initialData?.id == null) {
        submitError.value = 'No product selected for update.'
        return
      }
      await productsStore.update(props.initialData.id, payload)
    }
    emit('success')
  } catch (e: unknown) {
    // Map 422 field errors from the backend into Vee-Validate field-level errors.
    // Pattern carried from ClientForm (ADR-F4 / design §7 error handling).
    const axiosErr = e as {
      response?: { status?: number; data?: { errors?: Record<string, string[]>; message?: string } }
    }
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
          placeholder="Widget A"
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
          placeholder="Optional product description"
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
          max="99999999.99"
          placeholder="0.00"
          :class="errors.price ? 'border-error' : ''"
        />
      </FormControl>
      <FormMessage>{{ errors.price }}</FormMessage>
    </FormItem>

    <!-- Stock (required, integer, min 0) -->
    <FormItem>
      <FormLabel>Stock <span class="text-error">*</span></FormLabel>
      <FormControl>
        <Input
          v-model="stock"
          v-bind="stockAttrs"
          type="number"
          step="1"
          min="0"
          max="2147483647"
          placeholder="0"
          :class="errors.stock ? 'border-error' : ''"
        />
      </FormControl>
      <FormMessage>{{ errors.stock }}</FormMessage>
    </FormItem>

    <!-- Submit -->
    <div class="flex justify-end pt-sm">
      <Button type="submit" :disabled="productsStore.loading">
        {{ mode === 'create' ? 'Create Product' : 'Save Changes' }}
      </Button>
    </div>
  </form>
</template>
