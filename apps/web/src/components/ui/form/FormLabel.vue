<script setup lang="ts">
import { type HTMLAttributes, computed, inject } from 'vue'
import { cn } from '@/lib/utils'

interface Props {
  class?: HTMLAttributes['class']
  required?: boolean
}

const props = defineProps<Props>()

// Consume the ID provided by FormItem to wire label <-> input
const formItemId = inject<{ value: string }>('formItemId')

const classes = computed(() =>
  cn(
    'text-label-md text-on-surface peer-disabled:cursor-not-allowed peer-disabled:opacity-70',
    props.class,
  ),
)
</script>

<template>
  <label :for="formItemId?.value" :class="classes">
    <slot />
    <span v-if="props.required" class="ml-0.5 text-error" aria-hidden="true">*</span>
  </label>
</template>
