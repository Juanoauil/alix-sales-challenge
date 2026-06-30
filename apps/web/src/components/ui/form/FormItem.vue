<script setup lang="ts">
import { type HTMLAttributes, computed, provide, ref } from 'vue'
import { cn } from '@/lib/utils'

interface Props {
  class?: HTMLAttributes['class']
}

const props = defineProps<Props>()

// Provide a unique ID for FormLabel <-> FormControl linkage
const id = ref(`form-item-${Math.random().toString(36).slice(2, 9)}`)
provide('formItemId', id)

const classes = computed(() =>
  cn('flex flex-col gap-y-xs', props.class),
)
</script>

<template>
  <div :class="classes">
    <slot />
  </div>
</template>
