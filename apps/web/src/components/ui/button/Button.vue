<script setup lang="ts">
import { type HTMLAttributes, computed } from 'vue'
import { cn } from '@/lib/utils'

interface Props {
  variant?: 'default' | 'destructive' | 'outline' | 'secondary' | 'ghost' | 'link'
  size?: 'default' | 'sm' | 'lg' | 'icon'
  class?: HTMLAttributes['class']
  disabled?: boolean
  type?: 'button' | 'submit' | 'reset'
}

const props = withDefaults(defineProps<Props>(), {
  variant: 'default',
  size: 'default',
  type: 'button',
})

const variants: Record<string, string> = {
  default: 'bg-primary text-on-primary shadow-sm hover:bg-primary/90',
  destructive: 'bg-error text-on-error shadow-sm hover:bg-error/90',
  outline: 'border border-outline-variant bg-surface text-on-surface shadow-sm hover:bg-surface-container-high',
  secondary: 'bg-secondary text-on-secondary shadow-sm hover:bg-secondary/80',
  ghost: 'text-on-surface hover:bg-surface-container-high',
  link: 'text-primary underline-offset-4 hover:underline',
}

const sizes: Record<string, string> = {
  default: 'h-9 px-md py-xs',
  sm: 'h-8 rounded-md px-sm text-body-sm',
  lg: 'h-10 rounded-md px-lg',
  icon: 'h-9 w-9',
}

const classes = computed(() =>
  cn(
    'inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-label-md transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary disabled:pointer-events-none disabled:opacity-50',
    variants[props.variant],
    sizes[props.size],
    props.class,
  ),
)
</script>

<template>
  <button :class="classes" :disabled="disabled" :type="type">
    <slot />
  </button>
</template>
