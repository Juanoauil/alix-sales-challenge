<script setup lang="ts">
import { type HTMLAttributes, computed } from 'vue'
import { DialogDescription } from 'reka-ui'
import { cn } from '@/lib/utils'

interface Props {
  class?: HTMLAttributes['class']
}

const props = defineProps<Props>()

const classes = computed(() =>
  cn('text-body-md text-on-surface-variant', props.class),
)
</script>

<template>
  <DialogDescription :class="classes">
    <slot />
  </DialogDescription>
</template>
