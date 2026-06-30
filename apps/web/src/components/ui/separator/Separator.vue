<script setup lang="ts">
import { type HTMLAttributes, computed } from 'vue'
import { Separator } from 'reka-ui'
import { cn } from '@/lib/utils'

interface Props {
  class?: HTMLAttributes['class']
  orientation?: 'horizontal' | 'vertical'
  decorative?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  orientation: 'horizontal',
  decorative: true,
})

const classes = computed(() =>
  cn(
    'bg-outline-variant shrink-0',
    props.orientation === 'horizontal' ? 'h-px w-full' : 'h-full w-px',
    props.class,
  ),
)
</script>

<template>
  <Separator
    :class="classes"
    :orientation="props.orientation"
    :decorative="props.decorative"
  />
</template>
