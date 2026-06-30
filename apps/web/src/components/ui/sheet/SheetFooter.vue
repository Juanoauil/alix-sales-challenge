<script setup lang="ts">
import { type HTMLAttributes, computed } from 'vue'
import { cn } from '@/lib/utils'

interface Props {
  class?: HTMLAttributes['class']
}

const props = defineProps<Props>()

const classes = computed(() =>
  cn('flex flex-col-reverse gap-sm sm:flex-row sm:justify-end px-lg py-md border-t border-outline-variant', props.class),
)
</script>

<template>
  <div :class="classes">
    <slot />
  </div>
</template>
