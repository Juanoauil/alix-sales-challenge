<script setup lang="ts">
import { type HTMLAttributes, computed } from 'vue'
import { TooltipContent, TooltipPortal } from 'reka-ui'
import { cn } from '@/lib/utils'

interface Props {
  class?: HTMLAttributes['class']
  side?: 'top' | 'right' | 'bottom' | 'left'
  sideOffset?: number
  align?: 'start' | 'center' | 'end'
}

const props = withDefaults(defineProps<Props>(), {
  side: 'top',
  sideOffset: 4,
  align: 'center',
})

const classes = computed(() =>
  cn(
    'z-50 overflow-hidden rounded-md bg-inverse-surface px-sm py-xs text-body-sm text-inverse-on-surface shadow-md',
    'animate-in fade-in-0 zoom-in-95 data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=closed]:zoom-out-95 data-[side=bottom]:slide-in-from-top-2 data-[side=left]:slide-in-from-right-2 data-[side=right]:slide-in-from-left-2 data-[side=top]:slide-in-from-bottom-2',
    props.class,
  ),
)
</script>

<template>
  <TooltipPortal>
    <TooltipContent
      :class="classes"
      :side="props.side"
      :side-offset="props.sideOffset"
      :align="props.align"
      v-bind="$attrs"
    >
      <slot />
    </TooltipContent>
  </TooltipPortal>
</template>
