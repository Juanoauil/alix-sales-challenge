<script setup lang="ts">
import { ref, onMounted, shallowRef } from 'vue'
import { AgGridVue } from 'ag-grid-vue3'
import { themeQuartz } from 'ag-grid-community'
import type { ColDef, GridApi, GridReadyEvent, ValueFormatterParams } from 'ag-grid-community'
import { useProductsStore } from '@/stores/products'
import type { Product } from '@/types/product'
import ProductForm from '@/components/entities/ProductForm.vue'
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

const productsStore = useProductsStore()

// ─── Sheet state (create / edit) ────────────────────────────────────────────
const sheetOpen = ref(false)
const formMode = ref<'create' | 'edit'>('create')
const selectedProduct = ref<Partial<Product> | undefined>(undefined)

function openCreate() {
  // ADR design risk #3 — blur any focused grid cell before Sheet focus trap.
  ;(document.activeElement as HTMLElement)?.blur()
  formMode.value = 'create'
  selectedProduct.value = undefined
  sheetOpen.value = true
}

function openEdit(product: Product) {
  ;(document.activeElement as HTMLElement)?.blur()
  formMode.value = 'edit'
  selectedProduct.value = product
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
const productToDelete = ref<Product | null>(null)

function openDeleteDialog(product: Product) {
  ;(document.activeElement as HTMLElement)?.blur()
  productToDelete.value = product
  deleteDialogOpen.value = true
}

async function confirmDelete() {
  if (!productToDelete.value) return
  try {
    await productsStore.remove(productToDelete.value.id)
  } finally {
    deleteDialogOpen.value = false
    productToDelete.value = null
  }
}

function cancelDelete() {
  deleteDialogOpen.value = false
  productToDelete.value = null
}

// ─── AG Grid ─────────────────────────────────────────────────────────────────
const gridApi = shallowRef<GridApi | null>(null)

function onGridReady(params: GridReadyEvent) {
  gridApi.value = params.api
}

// Column definitions — ADR-F3: sortable + filter on all data columns.
// price is a decimal string ("19.99") — parseFloat for display formatting.
const columnDefs: ColDef<Product>[] = [
  {
    field: 'name',
    headerName: 'Name',
    sortable: true,
    filter: true,
    flex: 2,
    minWidth: 140,
  },
  {
    field: 'description',
    headerName: 'Description',
    sortable: true,
    filter: true,
    flex: 2,
    minWidth: 160,
    valueFormatter: (params: ValueFormatterParams) => params.value ?? '—',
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
    field: 'stock',
    headerName: 'Stock',
    sortable: true,
    filter: true,
    flex: 1,
    minWidth: 80,
  },
  {
    headerName: 'Actions',
    sortable: false,
    filter: false,
    flex: 1,
    minWidth: 140,
    cellRenderer: (params: { data: Product }) => {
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
    const product = productsStore.items.find((p) => p.id === id)
    if (product) openEdit(product)
  } else if (deleteBtn) {
    const id = Number(deleteBtn.dataset.id)
    const product = productsStore.items.find((p) => p.id === id)
    if (product) openDeleteDialog(product)
  }
}

// ─── Lifecycle ───────────────────────────────────────────────────────────────
onMounted(() => {
  productsStore.list()
})
</script>

<template>
  <div class="flex h-full flex-col gap-y-md p-lg">
    <!-- Page header -->
    <div class="flex items-center justify-between">
      <h1 class="text-headline-sm text-on-surface font-semibold">Products</h1>
      <div class="flex items-center gap-x-sm">
        <Button variant="ghost" @click="clearFilters">Clear filters</Button>
        <Button @click="openCreate">New Product</Button>
      </div>
    </div>

    <!-- Error banner (store-level fetch error) -->
    <div
      v-if="productsStore.error"
      class="flex items-center justify-between rounded-md bg-error-container px-md py-sm text-sm text-on-error-container"
    >
      <span>{{ productsStore.error }}</span>
      <button
        class="ml-md text-xs underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
        @click="productsStore.list()"
      >
        Retry
      </button>
    </div>

    <!-- Skeleton — first-load only, while loading and no items yet (ADR-1) -->
    <div
      v-if="productsStore.loading && productsStore.items.length === 0"
      class="animate-pulse flex flex-col gap-xs p-md"
      aria-hidden="true"
    >
      <div v-for="r in 6" :key="r" class="flex gap-xs">
        <div v-for="c in 5" :key="c" class="h-8 flex-1 bg-surface-container-high rounded" />
      </div>
    </div>

    <!-- Empty state — no items after successful load (ADR-2) -->
    <EmptyState
      v-else-if="!productsStore.loading && !productsStore.error && productsStore.items.length === 0"
      title="No products yet"
      description="Add your first product to get started"
    >
      <template #action>
        <Button @click="openCreate">Create product</Button>
      </template>
    </EmptyState>

    <!-- AG Grid — client-side row model (ADR-F3) -->
    <div v-else class="flex-1" @click="onCellClicked">
      <AgGridVue
        class="h-full w-full"
        :theme="themeQuartz"
        :row-data="productsStore.items"
        :column-defs="columnDefs"
        :default-col-def="defaultColDef"
        :pagination="true"
        :pagination-page-size="15"
        :pagination-page-size-selector="[15, 25, 50, 100]"
        :loading="productsStore.loading"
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
          <SheetTitle>{{ formMode === 'create' ? 'New Product' : 'Edit Product' }}</SheetTitle>
        </SheetHeader>
        <ProductForm :mode="formMode" :initial-data="selectedProduct" @success="onFormSuccess" />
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
          <DialogTitle>Delete Product</DialogTitle>
          <DialogDescription>
            Are you sure you want to delete
            <strong>{{ productToDelete?.name }}</strong
            >? This action cannot be undone.
          </DialogDescription>
        </DialogHeader>
        <DialogFooter class="flex justify-end gap-x-sm pt-md">
          <Button variant="ghost" @click="cancelDelete">Cancel</Button>
          <Button variant="destructive" :disabled="productsStore.loading" @click="confirmDelete">
            Delete
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  </div>
</template>
