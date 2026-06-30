<script lang="ts" setup>
import type { ToasterProps } from 'vue-sonner'
import { CircleCheckIcon, InfoIcon, Loader2Icon, OctagonXIcon, TriangleAlertIcon, XIcon } from 'lucide-vue-next'
import { Toaster as Sonner } from 'vue-sonner'
import { cn } from '@/lib/utils'

const props = defineProps<ToasterProps>()
</script>

<template>
  <Sonner
    :class="cn('toaster group', props.class)"
    :style="{
      // M3 token mapping — ADR-3 collision fix. CLI generates defaults referencing
      // --popover / --popover-foreground / --border / --radius which do NOT exist
      // in this project's @theme. Map to the M3 tokens that do.
      '--normal-bg': 'var(--color-surface-container-lowest)',
      '--normal-text': 'var(--color-on-surface)',
      '--normal-border': 'var(--color-outline-variant)',
      '--border-radius': 'var(--radius-md)',
    }"
    v-bind="props"
  >
    <template #success-icon><CircleCheckIcon class="size-4" /></template>
    <template #info-icon><InfoIcon class="size-4" /></template>
    <template #warning-icon><TriangleAlertIcon class="size-4" /></template>
    <template #error-icon><OctagonXIcon class="size-4" /></template>
    <template #loading-icon><div><Loader2Icon class="size-4 animate-spin" /></div></template>
    <template #close-icon><XIcon class="size-4" /></template>
  </Sonner>
</template>
