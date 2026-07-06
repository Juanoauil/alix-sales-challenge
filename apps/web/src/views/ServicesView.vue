<script setup lang="ts">
import { ref, onMounted, shallowRef } from 'vue'
import { AgGridVue } from 'ag-grid-vue3'
import { themeQuartz } from 'ag-grid-community'
import type { ColDef, GridApi, GridReadyEvent, ValueFormatterParams } from 'ag-grid-community'
import { useServicesStore } from '@/stores/services'
import { useProductsStore } from '@/stores/products'
import type { Service } from '@/types/service'
import ServiceForm from '@/components/entities/ServiceForm.vue'
import { Button } from '@/components/ui/button'
import { EmptyState } from '@/components/ui/empty-state'
import { Sheet, SheetContent, SheetHeader, SheetTitle } from '@/components/ui/sheet'
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogDescription,
  DialogFooter,
} from '@/components/ui/dialog'

// ADR-F2: Sheet (slide-over) for create/edit — grid stays mounted, state preserved.
// ADR-F3: AG Grid Community client-side row model — native sort/filter.
// ADR-F9: confirm Dialog before delete.
// Design risk #3: blur active grid cell before Reka UI focus trap activates.
// price is serialised as decimal string — use parseFloat() in valueFormatter.
//
// Products guard: ServiceForm needs productsStore.items for the dropdown.
// We load products here too in case the user navigates directly to /services
// without visiting /products first (ServiceForm also guards on its own mount,
// but loading here prevents a flash of empty dropdown on first open).

const servicesStore = useServicesStore()
const productsStore = useProductsStore()

// ─── Sheet state (create / edit) ────────────────────────────────────────────
const sheetOpen = ref(false)
const formMode = ref<'create' | 'edit'>('create')
const selectedService = ref<Partial<Service> | undefined>(undefined)

function openCreate() {
  // ADR design risk #3 — blur any focused grid cell before Sheet focus trap.
  ;(document.activeElement as HTMLElement)?.blur()
  formMode.value = 'create'
  selectedService.value = undefined
  sheetOpen.value = true
}

function openEdit(service: Service) {
  ;(document.activeElement as HTMLElement)?.blur()
  formMode.value = 'edit'
  selectedService.value = service
  sheetOpen.value = true
}

function closeSheet() {
  sheetOpen.value = false
}

function onFormSuccess() {
  closeSheet()
  // list() already called inside the store action (ADR-F5)
}

// ─── Delete Dialog state ─────────────────────────────────────────────────────
const deleteDialogOpen = ref(false)
const serviceToDelete = ref<Service | null>(null)

function openDeleteDialog(service: Service) {
  ;(document.activeElement as HTMLElement)?.blur()
  serviceToDelete.value = service
  deleteDialogOpen.value = true
}

async function confirmDelete() {
  if (!serviceToDelete.value) return
  try {
    await servicesStore.remove(serviceToDelete.value.id)
  } finally {
    deleteDialogOpen.value = false
    serviceToDelete.value = null
  }
}

function cancelDelete() {
  deleteDialogOpen.value = false
  serviceToDelete.value = null
}

// ─── AG Grid ─────────────────────────────────────────────────────────────────
const gridApi = shallowRef<GridApi | null>(null)

function onGridReady(params: GridReadyEvent) {
  gridApi.value = params.api
}

// Column definitions — ADR-F3: sortable + filter on all data columns.
// required_product: use valueGetter — render name or "—" (em dash) when null.
// price: decimal string — parseFloat for display formatting.
const columnDefs: ColDef<Service>[] = [
  {
    field: 'name',
    headerName: 'Name',
    sortable: true,
    filter: true,
    flex: 2,
    minWidth: 140,
  },
  {
    field: 'price',
    headerName: 'Price',
    sortable: true,
    filter: true,
    flex: 1,
    minWidth: 100,
    // price is a decimal string — convert to number, format as currency
    valueFormatter: (params: ValueFormatterParams) => {
      const num = parseFloat(params.value)
      return isNaN(num) ? '—' : `$${num.toFixed(2)}`
    },
  },
  {
    headerName: 'Associated Product',
    sortable: true,
    filter: true,
    flex: 2,
    minWidth: 160,
    // required_product is { id, name } | null — render name or em dash.
    // Soft-deleted product → required_product === null (Eloquent default scope).
    valueGetter: (params: { data?: Service }) => params.data?.required_product?.name ?? '—',
  },
  {
    headerName: 'Actions',
    sortable: false,
    filter: false,
    flex: 1,
    minWidth: 140,
    cellRenderer: (params: { data: Service }) => {
      // Inline HTML renderer — keeps the view self-contained without a full cell-renderer component.
      return `
        <div class="flex items-center gap-x-sm h-full">
          <button
            class="edit-btn text-xs font-medium text-primary hover:underline"
            data-id="${params.data.id}"
          >Edit</button>
          <button
            class="delete-btn text-xs font-medium text-error hover:underline"
            data-id="${params.data.id}"
          >Delete</button>
        </div>
      `
    },
  },
]

const defaultColDef: ColDef = {
  resizable: true,
  // Adds a Reset button inside each column's filter popup. Filtering still
  // applies on-type — the button is only there to clear that one column.
  filterParams: { buttons: ['reset'] },
}

// Clears every active column filter. Triggered by the "Clear filters" toolbar
// button — wipes the entire filter model in one call.
function clearFilters() {
  gridApi.value?.setFilterModel(null)
}

// Delegate cell button clicks via event delegation on the grid container.
function onCellClicked(event: MouseEvent) {
  const target = event.target as HTMLElement
  const editBtn = target.closest('.edit-btn') as HTMLElement | null
  const deleteBtn = target.closest('.delete-btn') as HTMLElement | null

  if (editBtn) {
    const id = Number(editBtn.dataset.id)
    const service = servicesStore.items.find((s) => s.id === id)
    if (service) openEdit(service)
  } else if (deleteBtn) {
    const id = Number(deleteBtn.dataset.id)
    const service = servicesStore.items.find((s) => s.id === id)
    if (service) openDeleteDialog(service)
  }
}

// ─── Lifecycle ───────────────────────────────────────────────────────────────
onMounted(() => {
  servicesStore.list()
  // Pre-load products for the dropdown in ServiceForm.
  // Guard: skip if already loaded (e.g. user visited /products first).
  if (productsStore.items.length === 0) {
    productsStore.list()
  }
})
</script>

<template>
  <div class="flex h-full flex-col gap-y-md p-lg">
    <!-- Page header -->
    <div class="flex items-center justify-between">
      <h1 class="text-headline-sm text-on-surface font-semibold">Services</h1>
      <div class="flex items-center gap-x-sm">
        <Button variant="ghost" @click="clearFilters">Clear filters</Button>
        <Button @click="openCreate">New Service</Button>
      </div>
    </div>

    <!-- Error banner (store-level fetch error) -->
    <div
      v-if="servicesStore.error"
      class="flex items-center justify-between rounded-md bg-error-container px-md py-sm text-sm text-on-error-container"
    >
      <span>{{ servicesStore.error }}</span>
      <button
        class="ml-md text-xs underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
        @click="servicesStore.list()"
      >
        Retry
      </button>
    </div>

    <!-- Skeleton — first-load only, while loading and no items yet (ADR-1) -->
    <div
      v-if="servicesStore.loading && servicesStore.items.length === 0"
      class="animate-pulse flex flex-col gap-xs p-md"
      aria-hidden="true"
    >
      <div v-for="r in 6" :key="r" class="flex gap-xs">
        <div v-for="c in 5" :key="c" class="h-8 flex-1 bg-surface-container-high rounded" />
      </div>
    </div>

    <!-- Empty state — no items after successful load (ADR-2) -->
    <EmptyState
      v-else-if="!servicesStore.loading && !servicesStore.error && servicesStore.items.length === 0"
      title="No services yet"
      description="Add your first service to get started"
    >
      <template #action>
        <Button @click="openCreate">Create service</Button>
      </template>
    </EmptyState>

    <!-- AG Grid — client-side row model (ADR-F3) -->
    <div v-else class="flex-1" @click="onCellClicked">
      <AgGridVue
        class="h-full w-full"
        :theme="themeQuartz"
        :row-data="servicesStore.items"
        :column-defs="columnDefs"
        :default-col-def="defaultColDef"
        :pagination="true"
        :pagination-page-size="15"
        :pagination-page-size-selector="[15, 25, 50, 100]"
        :loading="servicesStore.loading"
        row-model-type="clientSide"
        @grid-ready="onGridReady"
      />
    </div>

    <!-- Sheet — create / edit form (ADR-F2) -->
    <Sheet
      :open="sheetOpen"
      @update:open="
        (v) => {
          if (!v) closeSheet()
        }
      "
    >
      <SheetContent side="right" class="w-full sm:max-w-[28rem] overflow-y-auto p-lg">
        <SheetHeader class="mb-lg">
          <SheetTitle>{{ formMode === 'create' ? 'New Service' : 'Edit Service' }}</SheetTitle>
        </SheetHeader>
        <ServiceForm :mode="formMode" :initial-data="selectedService" @success="onFormSuccess" />
      </SheetContent>
    </Sheet>

    <!-- Dialog — delete confirmation (ADR-F9) -->
    <Dialog
      :open="deleteDialogOpen"
      @update:open="
        (v) => {
          if (!v) cancelDelete()
        }
      "
    >
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Delete Service</DialogTitle>
          <DialogDescription>
            Are you sure you want to delete
            <strong>{{ serviceToDelete?.name }}</strong
            >? This action cannot be undone.
          </DialogDescription>
        </DialogHeader>
        <DialogFooter class="flex justify-end gap-x-sm pt-md">
          <Button variant="ghost" @click="cancelDelete">Cancel</Button>
          <Button variant="destructive" :disabled="servicesStore.loading" @click="confirmDelete">
            Delete
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  </div>
</template>
