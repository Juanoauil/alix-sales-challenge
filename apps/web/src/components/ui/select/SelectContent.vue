<script setup lang="ts">
import { type HTMLAttributes, computed } from 'vue'
import { SelectContent, SelectPortal, SelectViewport } from 'reka-ui'
import { cn } from '@/lib/utils'

interface Props {
  class?: HTMLAttributes['class']
  position?: 'item-aligned' | 'popper'
  side?: 'top' | 'right' | 'bottom' | 'left'
  sideOffset?: number
  align?: 'start' | 'center' | 'end'
}

const props = withDefaults(defineProps<Props>(), {
  position: 'popper',
  side: 'bottom',
  sideOffset: 4,
  align: 'start',
})

const classes = computed(() =>
  cn(
    'relative z-50 min-w-32 overflow-hidden rounded-md border border-outline-variant bg-surface-container-lowest text-on-surface shadow-md',
    'data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0 data-[state=closed]:zoom-out-95 data-[state=open]:zoom-in-95 data-[side=bottom]:slide-in-from-top-2 data-[side=left]:slide-in-from-right-2 data-[side=right]:slide-in-from-left-2 data-[side=top]:slide-in-from-bottom-2',
    props.position === 'popper' &&
      'data-[side=bottom]:translate-y-1 data-[side=left]:-translate-x-1 data-[side=right]:translate-x-1 data-[side=top]:-translate-y-1',
    props.class,
  ),
)

const viewportClasses = computed(() =>
  cn(
    'p-xs',
    props.position === 'popper' &&
      'h-[var(--reka-select-trigger-height)] w-full min-w-[var(--reka-select-trigger-width)]',
  ),
)
</script>

<template>
  <SelectPortal>
    <SelectContent
      :class="classes"
      :position="props.position"
      :side="props.side"
      :side-offset="props.sideOffset"
      :align="props.align"
      v-bind="$attrs"
    >
      <SelectViewport :class="viewportClasses">
        <slot />
      </SelectViewport>
    </SelectContent>
  </SelectPortal>
</template>
