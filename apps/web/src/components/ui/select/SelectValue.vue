<script setup lang="ts">
import { SelectValue } from 'reka-ui'

interface Props {
  placeholder?: string
}

const props = defineProps<Props>()
</script>

<template>
  <SelectValue :placeholder="props.placeholder" />
</template>
