<script setup lang="ts">
import { type HTMLAttributes, computed } from 'vue'
import { DialogContent, DialogOverlay, DialogPortal } from 'reka-ui'
import { cn } from '@/lib/utils'

interface Props {
  class?: HTMLAttributes['class']
  side?: 'left' | 'right' | 'top' | 'bottom'
}

const props = withDefaults(defineProps<Props>(), {
  side: 'right',
})

const emit = defineEmits<{
  openAutoFocus: [event: Event]
  closeAutoFocus: [event: Event]
  escapeKeyDown: [event: KeyboardEvent]
  pointerDownOutside: [event: Event]
  interactOutside: [event: Event]
}>()

const sideVariants: Record<string, string> = {
  top: 'inset-x-0 top-0 border-b border-outline-variant h-auto',
  bottom: 'inset-x-0 bottom-0 border-t border-outline-variant h-auto',
  left: 'inset-y-0 left-0 border-r border-outline-variant h-full w-3/4 sm:max-w-[24rem]',
  right: 'inset-y-0 right-0 border-l border-outline-variant h-full w-3/4 sm:max-w-[24rem]',
}

const classes = computed(() =>
  cn(
    'fixed z-50 flex flex-col bg-surface-container-lowest shadow-xl transition-transform duration-300 ease-in-out focus:outline-none',
    sideVariants[props.side],
    props.class,
  ),
)
</script>

<template>
  <DialogPortal>
    <DialogOverlay
      class="fixed inset-0 z-50 bg-inverse-surface/30 data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0"
    />
    <DialogContent
      :class="classes"
      v-bind="$attrs"
      @open-auto-focus="emit('openAutoFocus', $event)"
      @close-auto-focus="emit('closeAutoFocus', $event)"
      @escape-key-down="emit('escapeKeyDown', $event)"
      @pointer-down-outside="emit('pointerDownOutside', $event)"
      @interact-outside="emit('interactOutside', $event)"
    >
      <slot />
    </DialogContent>
  </DialogPortal>
</template>
