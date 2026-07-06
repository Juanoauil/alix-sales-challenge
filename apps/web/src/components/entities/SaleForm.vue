<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import { useForm } from 'vee-validate'
import { toTypedSchema } from '@vee-validate/zod'
import { saleSchema } from '@/schemas/sale'
import type { SalePayload } from '@/types/sale'
import { useSalesStore } from '@/stores/sales'
import { useClientsStore } from '@/stores/clients'
import { useProductsStore } from '@/stores/products'
import { useServicesStore } from '@/stores/services'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { FormItem, FormLabel, FormControl, FormMessage } from '@/components/ui/form'
import {
  Select,
  SelectTrigger,
  SelectContent,
  SelectItem,
  SelectValue,
} from '@/components/ui/select'

/**
 * SaleForm — single-page Sheet form for creating a new sale.
 *
 * ADR-12: all fields on one screen (client select, date, dynamic line items).
 * ADR-5: NO unit_price field — the Service reads price from the live entity.
 * ADR-9: create only — no edit mode.
 *
 * Line items are a reactive array managed locally.
 * Each row has a _type ('product' | 'service') controlling which select to show.
 * unit_price and subtotal are computed on the fly from the selected entity's price.
 */

const emit = defineEmits<{ success: [] }>()

const salesStore = useSalesStore()
const clientsStore = useClientsStore()
const productsStore = useProductsStore()
const servicesStore = useServicesStore()

// ── Top-level error (non-field API errors) ───────────────────────────────────
const submitError = ref<string | null>(null)

// ── Today's date for default ─────────────────────────────────────────────────
const today = new Date().toISOString().slice(0, 10)

// ── Vee-Validate + Zod ───────────────────────────────────────────────────────
const { handleSubmit, setErrors, setFieldValue, defineField, errors } = useForm({
  validationSchema: toTypedSchema(saleSchema),
  initialValues: {
    client_id: undefined,
    sale_date: today,
    items: [],
  },
})

const [clientId] = defineField('client_id')
const [saleDate, saleDateAttrs] = defineField('sale_date')

// ── Dynamic line items ───────────────────────────────────────────────────────
interface LineItemRow {
  _type: 'product' | 'service'
  selectedId: string // string because Select emits strings
  quantity: number
}

const lineItems = ref<LineItemRow[]>([{ _type: 'product', selectedId: '', quantity: 1 }])

// Gates display of `errors.items` until the user has interacted with at least
// one line row. The form starts with a placeholder row (selectedId: '') that is
// technically invalid (XOR fails on both nulls), but showing that error before
// the user has done anything is hostile UX. Flips to true on any row change.
const itemsTouched = ref(false)
function markItemsTouched() {
  itemsTouched.value = true
}

function addRow() {
  lineItems.value.push({ _type: 'product', selectedId: '', quantity: 1 })
  itemsTouched.value = true
}

function removeRow(index: number) {
  if (lineItems.value.length > 1) {
    lineItems.value.splice(index, 1)
  }
}

// Vee-Validate validates against `values.items`, but line items are managed in
// the local `lineItems` ref for UI reactivity. Without this watch, `values.items`
// stays at [] forever, saleSchema.items.min(1) fails silently, and handleSubmit
// never invokes the submit callback — the button looks dead.
watch(
  lineItems,
  (rows) => {
    const mapped = rows.map((row) => ({
      product_id: row._type === 'product' && row.selectedId ? Number(row.selectedId) : null,
      service_id: row._type === 'service' && row.selectedId ? Number(row.selectedId) : null,
      quantity: row.quantity,
    }))
    setFieldValue('items', mapped)
  },
  { deep: true, immediate: true },
)

// Get the current unit price for a line item (from product or service store)
function getUnitPrice(row: LineItemRow): number {
  if (!row.selectedId) return 0
  const id = Number(row.selectedId)
  if (row._type === 'product') {
    const p = productsStore.items.find((x) => x.id === id)
    return p ? parseFloat(p.price) : 0
  } else {
    const s = servicesStore.items.find((x) => x.id === id)
    return s ? parseFloat(s.price) : 0
  }
}

function getSubtotal(row: LineItemRow): number {
  return getUnitPrice(row) * (row.quantity || 0)
}

// Client-side stock check. For product rows: check the product itself.
// For service rows: check the service's required product (services consume
// stock from their required product). Backend still re-validates inside the
// transaction — this is a UX layer only.
function getStockError(row: LineItemRow): string | null {
  if (!row.selectedId) return null
  const id = Number(row.selectedId)

  if (row._type === 'product') {
    const p = productsStore.items.find((x) => x.id === id)
    if (!p) return null
    if (p.stock === 0) return 'Out of stock — pick another product'
    if (row.quantity > p.stock) return `Only ${p.stock} in stock — reduce quantity`
    return null
  }

  // service row
  const s = servicesStore.items.find((x) => x.id === id)
  const stock = s?.required_product?.stock ?? null
  if (stock === null) return null
  if (stock === 0) return 'Required product is out of stock — pick another service'
  if (row.quantity > stock)
    return `Only ${stock} in stock for the required product — reduce quantity`
  return null
}

const grandTotal = computed(() => lineItems.value.reduce((sum, row) => sum + getSubtotal(row), 0))

// toFixed switches to exponential notation for values >= 1e21, which surfaces
// ugly "1.5e+40" strings in the UI whenever a user pastes/scrolls a huge qty
// before the Zod max kicks in. toLocaleString formats fixed-point at any scale.
function formatMoney(n: number): string {
  return n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

// HTML5 max/min don't clamp while typing — they only flag validity on submit,
// so a pasted or typed 13-digit number sails past v-model.number, becomes a
// non-safe-integer, and Zod fails on `.int()` (wrong error) with a garbage
// subtotal display. Clamp on input so the model NEVER sees out-of-range values.
// Vue re-syncs the DOM back to the clamped value on the next render.
const QTY_MAX = 999999
function onQtyChange(row: LineItemRow, value: string | number | null | undefined) {
  markItemsTouched()
  // Allow empty while typing — vee-validate will surface the required error
  // on submit; forcing a value here would fight the user mid-edit.
  if (value === '' || value === null || value === undefined) {
    row.quantity = 0
    return
  }
  const parsed = Number(value)
  if (!Number.isFinite(parsed)) return
  row.quantity = Math.max(1, Math.min(QTY_MAX, Math.floor(parsed)))
}

// ── Lifecycle ────────────────────────────────────────────────────────────────
// Always re-fetch products & services on mount — stock can be stale from a
// previous sale, and showing "Nafta (stock: 5)" when backend says 0 is worse
// than a small extra request. Clients don't decay, so cache them.
onMounted(() => {
  if (clientsStore.items.length === 0) clientsStore.list()
  productsStore.list()
  servicesStore.list()
})

// ── Submit ───────────────────────────────────────────────────────────────────
// Wraps the Vee-Validate submit handler so the items-level error always becomes
// visible when the user attempts to submit, even if they never touched a row.
async function handleFormSubmit() {
  itemsTouched.value = true
  await onSubmit()
}

const onSubmit = handleSubmit(async (values) => {
  submitError.value = null

  // Build payload from reactive line items (not from Vee-Validate items field
  // since we manage them locally to keep reactivity simple)
  const itemsPayload = lineItems.value.map((row) => ({
    product_id: row._type === 'product' && row.selectedId ? Number(row.selectedId) : null,
    service_id: row._type === 'service' && row.selectedId ? Number(row.selectedId) : null,
    quantity: row.quantity,
  }))

  const payload: SalePayload = {
    client_id: values.client_id,
    sale_date: values.sale_date,
    items: itemsPayload,
  }

  try {
    await salesStore.create(payload)
    emit('success')
  } catch (e: unknown) {
    const axiosErr = e as {
      response?: { status?: number; data?: { errors?: Record<string, string[]>; message?: string } }
    }
    if (axiosErr.response?.status === 422 && axiosErr.response.data?.errors) {
      const backendErrors = axiosErr.response.data.errors
      // Stock errors come back as `errors.items` from the backend. When we set
      // them into the form's items field AND show the backend `message` in the
      // top banner, the user sees the same sentence twice. Route the message
      // to a single surface: top banner only.
      const fieldErrors: Record<string, string> = {}
      for (const [field, messages] of Object.entries(backendErrors)) {
        if (field === 'items') continue // shown in top banner instead
        fieldErrors[field] = Array.isArray(messages) ? messages[0] : messages
      }
      setErrors(fieldErrors)
      submitError.value = axiosErr.response.data.message ?? 'Validation failed.'

      // Stock is the only reason `items` gets rejected by the backend, and it
      // means our cached stock is stale. Refresh so the select drops back into
      // the "out of stock" greyed state and the header numbers are honest.
      if ('items' in backendErrors) {
        productsStore.list()
      }
    } else {
      submitError.value = 'Could not create sale. Please try again.'
    }
  }
})
</script>

<template>
  <form class="flex flex-col gap-y-md" @submit.prevent="handleFormSubmit">
    <!-- Top-level API error banner -->
    <div
      v-if="submitError"
      class="rounded-md bg-error-container px-md py-sm text-sm text-on-error-container"
    >
      {{ submitError }}
    </div>

    <!-- Client selector -->
    <FormItem>
      <FormLabel>Client <span class="text-error">*</span></FormLabel>
      <FormControl>
        <Select
          :model-value="clientId != null ? String(clientId) : ''"
          @update:model-value="
            (v) => {
              clientId = v ? Number(v) : undefined
            }
          "
        >
          <SelectTrigger :class="errors.client_id ? 'border-error' : ''">
            <SelectValue placeholder="Select a client" />
          </SelectTrigger>
          <SelectContent>
            <SelectItem v-for="c in clientsStore.items" :key="c.id" :value="String(c.id)">
              {{ c.name }}
            </SelectItem>
          </SelectContent>
        </Select>
      </FormControl>
      <FormMessage>{{ errors.client_id }}</FormMessage>
    </FormItem>

    <!-- Sale date -->
    <FormItem>
      <FormLabel>Sale Date <span class="text-error">*</span></FormLabel>
      <FormControl>
        <Input
          v-model="saleDate"
          v-bind="saleDateAttrs"
          type="date"
          :max="today"
          :class="errors.sale_date ? 'border-error' : ''"
        />
      </FormControl>
      <FormMessage>{{ errors.sale_date }}</FormMessage>
    </FormItem>

    <!-- Line Items section -->
    <div>
      <div class="flex items-center justify-between mb-sm">
        <span class="text-label-md text-on-surface font-medium">Line Items</span>
        <Button type="button" variant="ghost" class="text-xs h-7 px-sm" @click="addRow">
          + Add line
        </Button>
      </div>

      <!-- Items-level validation error (e.g. missing product/service, qty < 1).
           Gated by itemsTouched so the initial placeholder row doesn't yell at the
           user before they've done anything. -->
      <p v-if="errors.items && itemsTouched" class="text-xs text-error mb-sm">
        {{ errors.items }}
      </p>

      <div
        v-for="(row, index) in lineItems"
        :key="index"
        class="flex flex-col gap-y-xs border border-outline-variant rounded-md p-sm mb-sm"
      >
        <!-- Type toggle -->
        <div class="flex gap-sm">
          <label class="flex items-center gap-xs text-body-sm cursor-pointer">
            <input
              v-model="row._type"
              type="radio"
              :name="`type-${index}`"
              value="product"
              @change="row.selectedId = ''"
            />
            Product
          </label>
          <label class="flex items-center gap-xs text-body-sm cursor-pointer">
            <input
              v-model="row._type"
              type="radio"
              :name="`type-${index}`"
              value="service"
              @change="row.selectedId = ''"
            />
            Service
          </label>
        </div>

        <!-- Item selector — full width to fit in 28rem drawer -->
        <Select
          :model-value="row.selectedId"
          @update:model-value="
            (v) => {
              row.selectedId = String(v ?? '')
              markItemsTouched()
            }
          "
        >
          <SelectTrigger class="h-9 text-sm">
            <SelectValue
              :placeholder="row._type === 'product' ? 'Select product' : 'Select service'"
            />
          </SelectTrigger>
          <SelectContent>
            <template v-if="row._type === 'product'">
              <SelectItem
                v-for="p in productsStore.items"
                :key="p.id"
                :value="String(p.id)"
                :disabled="p.stock === 0"
              >
                {{ p.name }} (stock: {{ p.stock }})<span
                  v-if="p.stock === 0"
                  class="text-error ml-xs"
                  >— out of stock</span
                >
              </SelectItem>
            </template>
            <template v-else>
              <SelectItem
                v-for="s in servicesStore.items"
                :key="s.id"
                :value="String(s.id)"
                :disabled="(s.required_product?.stock ?? 0) === 0"
              >
                {{ s.name }}
                <span v-if="s.required_product" class="text-on-surface-variant text-xs">
                  (stock: {{ s.required_product.stock }})
                </span>
                <span v-if="(s.required_product?.stock ?? 0) === 0" class="text-error ml-xs"
                  >— out of stock</span
                >
              </SelectItem>
            </template>
          </SelectContent>
        </Select>

        <!-- Qty + Price + Subtotal + Remove — compact horizontal row, fits in 28rem -->
        <div class="grid grid-cols-[70px_1fr_1fr_auto] gap-xs items-end">
          <!-- Quantity -->
          <div class="flex flex-col gap-xs">
            <span class="text-xs text-on-surface-variant">Qty</span>
            <Input
              :model-value="row.quantity"
              type="number"
              min="1"
              max="999999"
              step="1"
              class="h-8 text-sm text-right"
              @update:model-value="(v) => onQtyChange(row, v)"
            />
          </div>

          <!-- Unit price (read-only display) -->
          <div class="flex flex-col gap-xs">
            <span class="text-xs text-on-surface-variant">Price</span>
            <span
              class="h-8 flex items-center justify-end text-sm text-on-surface-variant px-sm border border-outline-variant rounded-md bg-surface-container-low"
            >
              {{ formatMoney(getUnitPrice(row)) }}
            </span>
          </div>

          <!-- Subtotal (computed display) -->
          <div class="flex flex-col gap-xs">
            <span class="text-xs text-on-surface-variant">Subtotal</span>
            <span
              class="h-8 flex items-center justify-end text-sm font-medium text-on-surface px-sm border border-outline-variant rounded-md bg-surface-container-low"
            >
              {{ formatMoney(getSubtotal(row)) }}
            </span>
          </div>

          <!-- Remove button -->
          <button
            v-if="lineItems.length > 1"
            type="button"
            class="h-8 w-8 flex items-center justify-center rounded-md text-error hover:bg-error/10 transition-colors self-end"
            title="Remove line"
            @click="removeRow(index)"
          >
            <svg
              class="w-4 h-4"
              fill="none"
              stroke="currentColor"
              stroke-width="2"
              viewBox="0 0 24 24"
            >
              <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
          <div v-else class="h-8 w-8" />
        </div>

        <!-- Per-row stock error — only for product rows when quantity > stock.
             Backend still re-validates; this is purely UX so the user catches
             the problem in the right place instead of a generic top banner. -->
        <p v-if="getStockError(row)" class="text-xs text-error">
          {{ getStockError(row) }}
        </p>
      </div>

      <!-- Grand total -->
      <div class="flex justify-end items-center gap-sm pt-xs border-t border-outline-variant">
        <span class="text-label-md text-on-surface-variant">Total</span>
        <span class="text-headline-sm text-on-surface font-semibold">
          {{ formatMoney(grandTotal) }}
        </span>
      </div>
    </div>

    <!-- Submit -->
    <div class="flex justify-end pt-sm">
      <Button type="submit" :disabled="salesStore.loading"> Create Sale </Button>
    </div>
  </form>
</template>
