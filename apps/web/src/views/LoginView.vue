<script setup lang="ts">
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import { loginSchema } from '@/schemas/login'
import { useAuthStore } from '@/stores/auth'
import { Card, CardHeader, CardTitle, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Button } from '@/components/ui/button'

const router = useRouter()
const auth = useAuthStore()

const submitError = ref<string | null>(null)

const { defineField, handleSubmit, errors, isSubmitting } = useForm({
  validationSchema: toTypedSchema(loginSchema),
  initialValues: { email: '', password: '' },
})

const [email, emailAttrs] = defineField('email')
const [password, passwordAttrs] = defineField('password')

const onSubmit = handleSubmit(async (values) => {
  submitError.value = null
  try {
    await auth.login(values.email, values.password)
    router.push({ name: 'dashboard' })
  } catch (error) {
    submitError.value = 'Invalid credentials. Please try again.'
  }
})
</script>

<template>
  <main class="min-h-screen flex items-center justify-center p-md bg-background">
    <Card class="w-full max-w-[24rem]">
      <CardHeader>
        <CardTitle>Log in</CardTitle>
      </CardHeader>
      <CardContent>
        <form @submit="onSubmit" novalidate class="grid gap-md">
          <div class="grid gap-xs">
            <Label for="email">Email</Label>
            <Input
              id="email"
              type="email"
              autocomplete="email"
              v-model="email"
              v-bind="emailAttrs"
              :aria-invalid="!!errors.email"
            />
            <p v-if="errors.email" class="text-sm text-error" role="alert">
              {{ errors.email }}
            </p>
          </div>

          <div class="grid gap-xs">
            <Label for="password">Password</Label>
            <Input
              id="password"
              type="password"
              autocomplete="current-password"
              v-model="password"
              v-bind="passwordAttrs"
              :aria-invalid="!!errors.password"
            />
            <p v-if="errors.password" class="text-sm text-error" role="alert">
              {{ errors.password }}
            </p>
          </div>

          <p v-if="submitError" class="text-sm text-error" role="alert">
            {{ submitError }}
          </p>

          <Button type="submit" :disabled="isSubmitting">
            {{ isSubmitting ? 'Logging in…' : 'Log in' }}
          </Button>
        </form>
      </CardContent>
    </Card>
  </main>
</template>
