<script setup lang="ts">
import { ref, watch } from 'vue'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import { clientSchema } from '@/schemas/client'
import type { Client, ClientPayload } from '@/types/client'
import { useClientsStore } from '@/stores/clients'
import { FormItem, FormLabel, FormControl, FormMessage } from '@/components/ui/form'
import { Input } from '@/components/ui/input'
import { Button } from '@/components/ui/button'

// ADR-F4: Vee-Validate + Zod for client-side validation.
// FormRequest is the authoritative contract on the backend.
// 422 errors are mapped into Vee-Validate via setErrors() — same pattern as LoginView.

interface Props {
  mode: 'create' | 'edit'
  initialData?: Partial<Client>
}

const props = defineProps<Props>()
const emit = defineEmits<{
  success: []
}>()

const clientsStore = useClientsStore()

// Top-level API error (not field-level — e.g. 500 or generic 422 message)
const submitError = ref<string | null>(null)

const { handleSubmit, resetForm, setErrors, defineField, errors } = useForm({
  validationSchema: toTypedSchema(clientSchema),
})

// Define individual fields with Vee-Validate
const [name, nameAttrs] = defineField('name')
const [email, emailAttrs] = defineField('email')
const [phone, phoneAttrs] = defineField('phone')

// When the Sheet opens in edit mode, pre-fill the form with existing data.
// Also runs when mode/initialData changes (e.g. switching between rows).
watch(
  () => props.initialData,
  (data) => {
    resetForm({
      values: {
        name: data?.name ?? '',
        email: data?.email ?? undefined,
        phone: data?.phone ?? undefined,
      },
    })
    submitError.value = null
  },
  { immediate: true },
)

const onSubmit = handleSubmit(async (values) => {
  submitError.value = null

  const payload: ClientPayload = {
    name: values.name,
    email: values.email ?? null,
    phone: values.phone ?? null,
  }

  try {
    if (props.mode === 'create') {
      await clientsStore.create(payload)
    } else {
      if (props.initialData?.id == null) {
        submitError.value = 'No client selected for update.'
        return
      }
      await clientsStore.update(props.initialData.id, payload)
    }
    emit('success')
  } catch (e: unknown) {
    // Map 422 field errors from the backend into Vee-Validate field-level errors.
    // Pattern carried from LoginView (ADR-F4 / design §7 error handling).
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
          placeholder="Acme Corp"
          :class="errors.name ? 'border-error' : ''"
        />
      </FormControl>
      <FormMessage>{{ errors.name }}</FormMessage>
    </FormItem>

    <!-- Email (optional) -->
    <FormItem>
      <FormLabel>Email</FormLabel>
      <FormControl>
        <Input
          v-model="email"
          v-bind="emailAttrs"
          type="email"
          placeholder="contact@example.com"
          :class="errors.email ? 'border-error' : ''"
        />
      </FormControl>
      <FormMessage>{{ errors.email }}</FormMessage>
    </FormItem>

    <!-- Phone (optional) -->
    <FormItem>
      <FormLabel>Phone</FormLabel>
      <FormControl>
        <Input
          v-model="phone"
          v-bind="phoneAttrs"
          type="tel"
          placeholder="+54 911 000 0000"
          :class="errors.phone ? 'border-error' : ''"
        />
      </FormControl>
      <FormMessage>{{ errors.phone }}</FormMessage>
    </FormItem>

    <!-- Submit -->
    <div class="flex justify-end pt-sm">
      <Button type="submit" :disabled="clientsStore.loading">
        {{ mode === 'create' ? 'Create Client' : 'Save Changes' }}
      </Button>
    </div>
  </form>
</template>
