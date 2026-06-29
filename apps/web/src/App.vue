<!-- smoke / throw-away — removed in auth-sanctum -->
<script setup lang="ts">
const typographyStyles = [
  "display-lg",
  "headline-lg",
  "headline-md",
  "body-lg",
  "body-md",
  "body-sm",
  "label-md",
  "data-mono",
] as const;

const swatches = [
  { bg: "bg-primary", text: "text-on-primary", label: "primary" },
  { bg: "bg-secondary", text: "text-on-secondary", label: "secondary" },
  { bg: "bg-tertiary", text: "text-on-tertiary", label: "tertiary" },
  { bg: "bg-error", text: "text-on-error", label: "error" },
  { bg: "bg-surface", text: "text-on-surface", label: "surface" },
  { bg: "bg-outline", text: "text-on-surface", label: "outline" },
] as const;
</script>

<template>
  <div class="p-lg">
    <h1 class="text-display-lg mb-lg">Alix Sales</h1>

    <!-- Typography samples -->
    <section class="mb-xl">
      <p
        v-for="style in typographyStyles"
        :key="style"
        :class="`text-${style}`"
        class="mb-sm"
      >
        {{ style }} sample
      </p>
    </section>

    <!-- Color swatch grid -->
    <section class="grid grid-cols-3 gap-md">
      <div
        v-for="swatch in swatches"
        :key="swatch.label"
        :class="[swatch.bg, swatch.text]"
        class="rounded-md p-md flex items-center justify-center text-label-md"
      >
        {{ swatch.label }}
      </div>
    </section>
  </div>
</template>
