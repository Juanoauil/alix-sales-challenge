<script setup lang="ts">
import { type HTMLAttributes, computed } from 'vue'
import { cn } from '@/lib/utils'

interface Props {
  class?: HTMLAttributes['class']
  /** Pass the vee-validate errorMessage here, or any string. */
  message?: string | undefined
}

const props = defineProps<Props>()

const classes = computed(() =>
  cn('text-body-sm text-error font-medium', props.class),
)
</script>

<template>
  <p v-if="props.message" :class="classes" role="alert">
    {{ props.message }}
  </p>
</template>
