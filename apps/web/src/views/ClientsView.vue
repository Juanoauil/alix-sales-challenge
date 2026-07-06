<script setup lang="ts">
import { ref, onMounted, shallowRef } from 'vue'
import { AgGridVue } from 'ag-grid-vue3'
import { themeQuartz } from 'ag-grid-community'
import type { ColDef, GridApi, GridReadyEvent } from 'ag-grid-community'
import { useClientsStore } from '@/stores/clients'
import type { Client } from '@/types/client'
import ClientForm from '@/components/entities/ClientForm.vue'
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

const clientsStore = useClientsStore()

// ─── Sheet state (create / edit) ────────────────────────────────────────────
const sheetOpen = ref(false)
const formMode = ref<'create' | 'edit'>('create')
const selectedClient = ref<Partial<Client> | undefined>(undefined)

function openCreate() {
  // ADR design risk #3 — blur any focused grid cell before Sheet focus trap.
  ;(document.activeElement as HTMLElement)?.blur()
  formMode.value = 'create'
  selectedClient.value = undefined
  sheetOpen.value = true
}

function openEdit(client: Client) {
  ;(document.activeElement as HTMLElement)?.blur()
  formMode.value = 'edit'
  selectedClient.value = client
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
const clientToDelete = ref<Client | null>(null)

function openDeleteDialog(client: Client) {
  ;(document.activeElement as HTMLElement)?.blur()
  clientToDelete.value = client
  deleteDialogOpen.value = true
}

async function confirmDelete() {
  if (!clientToDelete.value) return
  try {
    await clientsStore.remove(clientToDelete.value.id)
  } finally {
    deleteDialogOpen.value = false
    clientToDelete.value = null
  }
}

function cancelDelete() {
  deleteDialogOpen.value = false
  clientToDelete.value = null
}

// ─── AG Grid ─────────────────────────────────────────────────────────────────
const gridApi = shallowRef<GridApi | null>(null)

function onGridReady(params: GridReadyEvent) {
  gridApi.value = params.api
}

// Column definitions — ADR-F3: sortable + filter on all data columns.
const columnDefs: ColDef<Client>[] = [
  {
    field: 'name',
    headerName: 'Name',
    sortable: true,
    filter: true,
    flex: 2,
    minWidth: 140,
  },
  {
    field: 'email',
    headerName: 'Email',
    sortable: true,
    filter: true,
    flex: 2,
    minWidth: 160,
    valueFormatter: (params) => params.value ?? '—',
  },
  {
    field: 'phone',
    headerName: 'Phone',
    sortable: true,
    filter: true,
    flex: 1,
    minWidth: 120,
    valueFormatter: (params) => params.value ?? '—',
  },
  {
    headerName: 'Actions',
    sortable: false,
    filter: false,
    flex: 1,
    minWidth: 140,
    cellRenderer: (params: { data: Client }) => {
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
    const client = clientsStore.items.find((c) => c.id === id)
    if (client) openEdit(client)
  } else if (deleteBtn) {
    const id = Number(deleteBtn.dataset.id)
    const client = clientsStore.items.find((c) => c.id === id)
    if (client) openDeleteDialog(client)
  }
}

// ─── Lifecycle ───────────────────────────────────────────────────────────────
onMounted(() => {
  clientsStore.list()
})
</script>

<template>
  <div class="flex h-full flex-col gap-y-md p-lg">
    <!-- Page header -->
    <div class="flex items-center justify-between">
      <h1 class="text-headline-sm text-on-surface font-semibold">Clients</h1>
      <div class="flex items-center gap-x-sm">
        <Button variant="ghost" @click="clearFilters">Clear filters</Button>
        <Button @click="openCreate">New Client</Button>
      </div>
    </div>

    <!-- Error banner (store-level fetch error) -->
    <div
      v-if="clientsStore.error"
      class="flex items-center justify-between rounded-md bg-error-container px-md py-sm text-sm text-on-error-container"
    >
      <span>{{ clientsStore.error }}</span>
      <button
        class="ml-md text-xs underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary"
        @click="clientsStore.list()"
      >
        Retry
      </button>
    </div>

    <!-- Skeleton — first-load only, while loading and no items yet (ADR-1) -->
    <div
      v-if="clientsStore.loading && clientsStore.items.length === 0"
      class="animate-pulse flex flex-col gap-xs p-md"
      aria-hidden="true"
    >
      <div v-for="r in 6" :key="r" class="flex gap-xs">
        <div v-for="c in 5" :key="c" class="h-8 flex-1 bg-surface-container-high rounded" />
      </div>
    </div>

    <!-- Empty state — no items after successful load (ADR-2) -->
    <EmptyState
      v-else-if="!clientsStore.loading && !clientsStore.error && clientsStore.items.length === 0"
      title="No clients yet"
      description="Add your first client to get started"
    >
      <template #action>
        <Button @click="openCreate">Create client</Button>
      </template>
    </EmptyState>

    <!-- AG Grid — client-side row model (ADR-F3) -->
    <div v-else class="flex-1" @click="onCellClicked">
      <AgGridVue
        class="h-full w-full"
        :theme="themeQuartz"
        :row-data="clientsStore.items"
        :column-defs="columnDefs"
        :default-col-def="defaultColDef"
        :pagination="true"
        :pagination-page-size="15"
        :pagination-page-size-selector="[15, 25, 50, 100]"
        :loading="clientsStore.loading"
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
          <SheetTitle>{{ formMode === 'create' ? 'New Client' : 'Edit Client' }}</SheetTitle>
        </SheetHeader>
        <ClientForm :mode="formMode" :initial-data="selectedClient" @success="onFormSuccess" />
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
          <DialogTitle>Delete Client</DialogTitle>
          <DialogDescription>
            Are you sure you want to delete
            <strong>{{ clientToDelete?.name }}</strong
            >? This action cannot be undone.
          </DialogDescription>
        </DialogHeader>
        <DialogFooter class="flex justify-end gap-x-sm pt-md">
          <Button variant="ghost" @click="cancelDelete">Cancel</Button>
          <Button variant="destructive" :disabled="clientsStore.loading" @click="confirmDelete">
            Delete
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  </div>
</template>
