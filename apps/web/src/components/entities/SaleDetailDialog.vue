<script setup lang="ts">
import { watch } from 'vue'
import { useSalesStore } from '@/stores/sales'

/**
 * SaleDetailDialog — read-only dialog showing full sale with line items.
 *
 * ADR-9: no edit or delete actions — sales are immutable.
 * ADR-8: items resolved via withTrashed() on the show endpoint.
 * ADR-12: centered Dialog for detail view.
 *
 * Parent (SalesView) controls open/close via saleId prop:
 *   - saleId = number → fetch + open
 *   - saleId = null → closed
 */

const props = defineProps<{
  saleId: number | null
}>()

const salesStore = useSalesStore()

// Watch saleId — fetch full sale with items when non-null
watch(
  () => props.saleId,
  (id) => {
    if (id !== null) {
      salesStore.fetch(id)
    }
  },
  { immediate: true },
)
</script>

<template>
  <div
    v-if="salesStore.loading"
    class="flex justify-center items-center py-lg text-on-surface-variant text-body-md"
  >
    Loading…
  </div>

  <template v-else-if="salesStore.current && saleId !== null">
    <!-- Header info -->
    <div class="grid grid-cols-2 gap-x-lg gap-y-sm mb-lg">
      <div>
        <p class="text-xs text-on-surface-variant uppercase tracking-wider mb-xs">Client</p>
        <p class="text-body-md font-medium text-on-surface">
          {{ salesStore.current.client?.name ?? '(archived)' }}
        </p>
      </div>
      <div>
        <p class="text-xs text-on-surface-variant uppercase tracking-wider mb-xs">Date</p>
        <p class="text-body-md text-on-surface">{{ salesStore.current.sale_date }}</p>
      </div>
      <div>
        <p class="text-xs text-on-surface-variant uppercase tracking-wider mb-xs">Sequence #</p>
        <p class="text-body-md text-on-surface">{{ salesStore.current.daily_sequence }}</p>
      </div>
      <div>
        <p class="text-xs text-on-surface-variant uppercase tracking-wider mb-xs">Total</p>
        <p class="text-headline-sm font-semibold text-on-surface">
          {{ parseFloat(salesStore.current.total).toFixed(2) }}
        </p>
      </div>
    </div>

    <!-- Line items table -->
    <div class="border border-outline-variant rounded-md overflow-hidden">
      <table class="w-full text-sm">
        <thead class="bg-surface-container-low">
          <tr>
            <th class="text-left px-sm py-xs text-on-surface-variant font-medium">Item</th>
            <th class="text-right px-sm py-xs text-on-surface-variant font-medium w-16">Qty</th>
            <th class="text-right px-sm py-xs text-on-surface-variant font-medium w-24">
              Unit Price
            </th>
            <th class="text-right px-sm py-xs text-on-surface-variant font-medium w-24">
              Subtotal
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="item in salesStore.current.items"
            :key="item.id"
            class="border-t border-outline-variant hover:bg-surface-container-low/50 transition-colors"
          >
            <td class="px-sm py-xs text-on-surface">
              {{ item.item_name }}
              <span
                v-if="item.product_id && !item.product"
                class="text-xs text-on-surface-variant ml-xs"
                >(archived)</span
              >
              <span
                v-if="item.service_id && !item.service"
                class="text-xs text-on-surface-variant ml-xs"
                >(archived)</span
              >
            </td>
            <td class="px-sm py-xs text-right text-on-surface">{{ item.quantity }}</td>
            <td class="px-sm py-xs text-right text-on-surface">
              {{ parseFloat(item.unit_price).toFixed(2) }}
            </td>
            <td class="px-sm py-xs text-right font-medium text-on-surface">
              {{ parseFloat(item.subtotal).toFixed(2) }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </template>
</template>
