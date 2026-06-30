<script setup lang="ts">
import { TooltipProvider, TooltipRoot } from 'reka-ui'

interface Props {
  open?: boolean
  defaultOpen?: boolean
  delayDuration?: number
  disableHoverableContent?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  open: undefined,
  defaultOpen: false,
  delayDuration: 700,
  disableHoverableContent: false,
})

const emit = defineEmits<{
  'update:open': [value: boolean]
}>()
</script>

<template>
  <TooltipProvider :delay-duration="props.delayDuration">
    <TooltipRoot
      :open="props.open"
      :default-open="props.defaultOpen"
      :disable-hoverable-content="props.disableHoverableContent"
      @update:open="emit('update:open', $event)"
    >
      <slot />
    </TooltipRoot>
  </TooltipProvider>
</template>
