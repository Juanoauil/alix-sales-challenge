<script setup lang="ts">
import { type HTMLAttributes, computed } from 'vue'
import { cn } from '@/lib/utils'

interface Props {
  class?: HTMLAttributes['class']
}

const props = defineProps<Props>()

const classes = computed(() =>
  cn('flex flex-col gap-y-xs px-lg py-md border-b border-outline-variant', props.class),
)
</script>

<template>
  <div :class="classes">
    <slot />
  </div>
</template>
