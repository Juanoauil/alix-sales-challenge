<script setup lang="ts">
import { inject } from 'vue'

// Wire the id from FormItem to the control's aria attributes
const formItemId = inject<{ value: string }>('formItemId')
</script>

<template>
  <div>
    <slot :id="formItemId?.value" />
  </div>
</template>
