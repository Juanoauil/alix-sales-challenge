<script setup lang="ts">
import { ref, onMounted, watch } from 'vue'
import { AgGridVue } from 'ag-grid-vue3'
import { themeQuartz } from 'ag-grid-community'
import type { ColDef } from 'ag-grid-community'
import { useSalesStore } from '@/stores/sales'
import { useClientsStore } from '@/stores/clients'
import type { Sale, SaleListParams } from '@/types/sale'
import SaleForm from '@/components/entities/SaleForm.vue'
import SaleDetailDialog from '@/components/entities/SaleDetailDialog.vue'
import { Button } from '@/components/ui/button'
import { EmptyState } from '@/components/ui/empty-state'
import { Input } from '@/components/ui/input'
import { Sheet, SheetContent, SheetHeader, SheetTitle } from '@/components/ui/sheet'
import { Dialog, DialogContent, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import {
  Select,
  SelectTrigger,
  SelectContent,
  SelectItem,
  SelectValue,
} from '@/components/ui/select'

/**
 * SalesView — main sales listing with server-side filtering and AG Grid.
 *
 * ADR-11: server-side filtering — filter inputs debounce 300ms and call salesStore.list(params).
 * ADR-12: Sheet for create + Dialog for detail (read-only).
 * ADR-9: no edit or delete action columns.
 */

const salesStore = useSalesStore()
const clientsStore = useClientsStore()

// ── Filter state ─────────────────────────────────────────────────────────────
const filterClientId = ref<number | null>(null)
const filterDateFrom = ref('')
const filterDateTo = ref('')

// Track current filter params for refresh after create
const currentFilters = ref<SaleListParams>({})

// ── Sheet state (create) ──────────────────────────────────────────────────────
const showCreate = ref(false)

function openCreate() {
  // ADR design risk #3 — blur any focused grid cell before Sheet focus trap.
  ;(document.activeElement as HTMLElement)?.blur()
  showCreate.value = true
}

function onCreateSuccess() {
  showCreate.value = false
  salesStore.list(currentFilters.value)
}

// ── Dialog state (read-only detail) ──────────────────────────────────────────
const showDetail = ref(false)
const selectedSaleId = ref<number | null>(null)

function openDetail(id: number) {
  ;(document.activeElement as HTMLElement)?.blur()
  selectedSaleId.value = id
  showDetail.value = true
}

// ── AG Grid column definitions ────────────────────────────────────────────────
// ADR-9: no edit or delete action columns.
// ADR-11: row data comes from salesStore.items (server-side filtered list).
const columnDefs: ColDef<Sale>[] = [
  {
    field: 'daily_sequence',
    headerName: '#',
    width: 70,
    sortable: true,
  },
  {
    field: 'client',
    headerName: 'Client',
    flex: 2,
    minWidth: 140,
    sortable: true,
    valueGetter: (params) => params.data?.client?.name ?? '—',
  },
  {
    field: 'sale_date',
    headerName: 'Date',
    flex: 1,
    minWidth: 120,
    sortable: true,
  },
  {
    field: 'total',
    headerName: 'Total',
    flex: 1,
    minWidth: 100,
    sortable: true,
    valueFormatter: (params) => parseFloat(params.value).toFixed(2),
  },
]

const defaultColDef: ColDef = {
  resizable: true,
}

// ── Debounced filter watch ────────────────────────────────────────────────────
let filterTimeout: ReturnType<typeof setTimeout> | null = null

function applyFilters() {
  const params: SaleListParams = {}
  if (filterClientId.value) params.client_id = filterClientId.value
  if (filterDateFrom.value) params.date_from = filterDateFrom.value
  if (filterDateTo.value) params.date_to = filterDateTo.value
  currentFilters.value = params
  salesStore.list(params)
}

watch([filterClientId, filterDateFrom, filterDateTo], () => {
  if (filterTimeout) clearTimeout(filterTimeout)
  filterTimeout = setTimeout(applyFilters, 300)
})

// ── Lifecycle ─────────────────────────────────────────────────────────────────
onMounted(() => {
  clientsStore.list()
  salesStore.list()
})
</script>

<template>
  <div class="flex h-full flex-col gap-y-md p-lg">
    <!-- Page header -->
    <div class="flex items-center justify-between">
      <h1 class="text-headline-sm text-on-surface font-semibold">Sales</h1>
      <Button @click="openCreate">New Sale</Button>
    </div>

    <!-- Filter row -->
    <div class="flex items-center gap-sm flex-wrap">
      <!-- Client filter — 'all' sentinel because Reka UI Select forbids value="" -->
      <Select
        :model-value="filterClientId != null ? String(filterClientId) : 'all'"
        @update:model-value="
          (v) => {
            filterClientId = v && v !== 'all' ? Number(v) : null
          }
        "
      >
        <SelectTrigger class="w-48">
          <SelectValue placeholder="All clients" />
        </SelectTrigger>
        <SelectContent>
          <SelectItem value="all">All clients</SelectItem>
          <SelectItem v-for="c in clientsStore.items" :key="c.id" :value="String(c.id)">
            {{ c.name }}
          </SelectItem>
        </SelectContent>
      </Select>

      <!-- Date from -->
      <Input
        v-model="filterDateFrom"
        type="date"
        class="w-40"
        placeholder="From"
        :title="'From date'"
      />

      <!-- Date to -->
      <Input v-model="filterDateTo" type="date" class="w-40" placeholder="To" :title="'To date'" />
    </div>

    <!-- Error banner -->
    <div
      v-if="salesStore.error"
      class="flex items-center justify-between rounded-md bg-error-container px-md py-sm text-sm text-on-error-container"
    >
      <span>{{ salesStore.error }}</span>
      <button
        class="ml-md text-xs underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
        @click="salesStore.list(currentFilters)"
      >
        Retry
      </button>
    </div>

    <!-- Skeleton — first-load only, while loading and no items yet (ADR-1) -->
    <div
      v-if="salesStore.loading && salesStore.items.length === 0"
      class="animate-pulse flex flex-col gap-xs p-md"
      aria-hidden="true"
    >
      <div v-for="r in 6" :key="r" class="flex gap-xs">
        <div v-for="c in 5" :key="c" class="h-8 flex-1 bg-surface-container-high rounded" />
      </div>
    </div>

    <!-- Empty state — no items after successful load (ADR-2) -->
    <EmptyState
      v-else-if="!salesStore.loading && !salesStore.error && salesStore.items.length === 0"
      title="No sales yet"
      description="Add your first sale to get started"
    >
      <template #action>
        <Button @click="openCreate">Create sale</Button>
      </template>
    </EmptyState>

    <!-- AG Grid (ADR-11: row data from server-side filtered list) -->
    <div
      v-else
      class="flex-1"
      style="cursor: pointer"
      @click="
        (e: MouseEvent) => {
          // Row click via event delegation on the grid container
          const row = (e.target as HTMLElement).closest('.ag-row') as HTMLElement | null
          if (row) {
            const rowIndex = row.getAttribute('row-index')
            if (rowIndex !== null) {
              const sale = salesStore.items[Number(rowIndex)]
              if (sale) openDetail(sale.id)
            }
          }
        }
      "
    >
      <AgGridVue
        class="h-full w-full"
        :theme="themeQuartz"
        :row-data="salesStore.items"
        :column-defs="columnDefs"
        :default-col-def="defaultColDef"
        :pagination="true"
        :pagination-page-size="15"
        :pagination-page-size-selector="[15, 25, 50, 100]"
        :loading="salesStore.loading"
        row-model-type="clientSide"
        @row-clicked="(event) => openDetail(event.data.id)"
      />
    </div>

    <!-- Sheet — create (ADR-12) -->
    <Sheet
      :open="showCreate"
      @update:open="
        (v) => {
          if (!v) showCreate = false
        }
      "
    >
      <SheetContent side="right" class="w-full sm:max-w-[28rem] overflow-y-auto p-lg">
        <SheetHeader class="mb-lg">
          <SheetTitle>New Sale</SheetTitle>
        </SheetHeader>
        <SaleForm @success="onCreateSuccess" />
      </SheetContent>
    </Sheet>

    <!-- Dialog — read-only detail (ADR-9, ADR-12) -->
    <Dialog
      :open="showDetail"
      @update:open="
        (v) => {
          if (!v) {
            showDetail = false
            selectedSaleId = null
          }
        }
      "
    >
      <DialogContent class="max-w-2xl max-h-[80vh] overflow-y-auto">
        <DialogHeader class="mb-md">
          <DialogTitle>Sale Details</DialogTitle>
        </DialogHeader>
        <SaleDetailDialog :sale-id="selectedSaleId" />
      </DialogContent>
    </Dialog>
  </div>
</template>
