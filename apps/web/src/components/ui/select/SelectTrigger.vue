<script setup lang="ts">
import { type HTMLAttributes, computed } from 'vue'
import { SelectTrigger } from 'reka-ui'
import { cn } from '@/lib/utils'

interface Props {
  class?: HTMLAttributes['class']
  disabled?: boolean
}

const props = defineProps<Props>()

const classes = computed(() =>
  cn(
    'flex h-9 w-full items-center justify-between rounded-md border border-outline-variant bg-surface px-sm py-xs text-body-md text-on-surface shadow-sm ring-offset-surface placeholder:text-on-surface-variant focus:outline-none focus:ring-2 focus:ring-primary disabled:cursor-not-allowed disabled:opacity-50 [&>span]:line-clamp-1',
    props.class,
  ),
)
</script>

<template>
  <SelectTrigger :class="classes" :disabled="props.disabled" v-bind="$attrs">
    <slot />
    <!-- chevron icon -->
    <svg
      xmlns="http://www.w3.org/2000/svg"
      width="16"
      height="16"
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      stroke-width="2"
      stroke-linecap="round"
      stroke-linejoin="round"
      class="ml-auto shrink-0 opacity-50"
      aria-hidden="true"
    >
      <path d="m7 15 5 5 5-5" />
      <path d="m7 9 5-5 5 5" />
    </svg>
  </SelectTrigger>
</template>
