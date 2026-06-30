<script setup lang="ts">
/**
 * KpiCard — dashboard-specific card for a single KPI metric.
 *
 * Directory rationale: components/dashboard/ is a new directory (alongside
 * components/entities/ and components/ui/) because the KPI card is
 * dashboard-specific — NOT entity forms (no CRUD) and NOT shadcn-vue primitives.
 *
 * ADR-11: formats value via Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' })
 * for currency, or Intl.NumberFormat('en-US') for raw numbers.
 */
import { computed } from 'vue'

const props = defineProps<{
  label: string
  value: string | number
  format: 'currency' | 'number'
}>()

const formattedValue = computed(() => {
  const num = typeof props.value === 'string' ? parseFloat(props.value) : props.value

  if (props.format === 'currency') {
    return new Intl.NumberFormat('en-US', {
      style: 'currency',
      currency: 'USD',
    }).format(num)
  }

  return new Intl.NumberFormat('en-US').format(num)
})
</script>

<template>
  <div class="rounded-lg border border-outline-variant bg-surface p-md shadow-sm">
    <p class="text-body-sm text-on-surface-variant mb-sm">{{ label }}</p>
    <p class="text-headline-sm text-on-surface font-semibold">{{ formattedValue }}</p>
  </div>
</template>
