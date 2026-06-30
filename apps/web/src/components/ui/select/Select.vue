<script setup lang="ts">
import { SelectRoot } from 'reka-ui'

interface Props {
  modelValue?: string | number | null
  defaultValue?: string | number | null
  open?: boolean
  disabled?: boolean
  name?: string
  required?: boolean
}

const props = withDefaults(defineProps<Props>(), {
  modelValue: undefined,
  defaultValue: undefined,
  open: undefined,
  disabled: false,
  required: false,
})

const emit = defineEmits<{
  'update:modelValue': [value: string | number | null]
  'update:open': [value: boolean]
}>()
</script>

<template>
  <SelectRoot
    :model-value="props.modelValue != null ? String(props.modelValue) : undefined"
    :default-value="props.defaultValue != null ? String(props.defaultValue) : undefined"
    :open="props.open"
    :disabled="props.disabled"
    :name="props.name"
    :required="props.required"
    @update:model-value="emit('update:modelValue', $event)"
    @update:open="emit('update:open', $event)"
  >
    <slot />
  </SelectRoot>
</template>
