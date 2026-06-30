<script setup lang="ts">
import { type HTMLAttributes, computed } from 'vue'
import { cn } from '@/lib/utils'

interface Props {
  class?: HTMLAttributes['class']
  variant?: 'default' | 'secondary' | 'destructive' | 'outline'
}

const props = withDefaults(defineProps<Props>(), {
  variant: 'default',
})

const variants: Record<string, string> = {
  default: 'bg-primary text-on-primary',
  secondary: 'bg-secondary-container text-on-secondary-container',
  destructive: 'bg-error-container text-on-error-container',
  outline: 'border border-outline-variant text-on-surface bg-transparent',
}

const classes = computed(() =>
  cn(
    'inline-flex items-center rounded-full px-sm py-0.5 text-body-sm font-medium transition-colors',
    variants[props.variant],
    props.class,
  ),
)
</script>

<template>
  <span :class="classes">
    <slot />
  </span>
</template>
