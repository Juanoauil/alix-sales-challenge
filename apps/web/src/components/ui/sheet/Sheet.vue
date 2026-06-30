<script setup lang="ts">
import { DialogRoot } from 'reka-ui'

interface Props {
  open?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  open: undefined,
})

const emit = defineEmits<{
  'update:open': [value: boolean]
}>()
</script>

<template>
  <DialogRoot :open="props.open" @update:open="emit('update:open', $event)">
    <slot />
  </DialogRoot>
</template>
