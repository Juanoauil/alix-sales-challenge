<script setup lang="ts">
/**
 * DashboardView — replaces the 22-line placeholder.
 *
 * §9.1: period ref + store wiring + onMounted fetch (ADR-8 — period inline, no PeriodSelector.vue)
 * §9.2: loading + error state branches (ADR-12 — minimal text, no skeletons)
 * §9.3: header + period segmented buttons
 * §9.4: three KpiCard instances
 * §9.5: empty-state contextual message (ADR-9)
 * §9.6: three AgCharts instances with verified v14 options (design.md §7)
 */
import { ref, computed, onMounted } from 'vue'
import { AgCharts } from 'ag-charts-vue3'
import type { AgChartOptions } from 'ag-charts-community'
import { useDashboardStore } from '@/stores/dashboard'
import KpiCard from '@/components/dashboard/KpiCard.vue'
import { Button } from '@/components/ui/button'
import { EmptyState } from '@/components/ui/empty-state'
import type { Period } from '@/types/dashboard'

// ── State ─────────────────────────────────────────────────────────────────────

const period = ref<Period>('30d')
const dashboardStore = useDashboardStore()

// ── Actions ───────────────────────────────────────────────────────────────────

function setPeriod(p: Period): void {
  period.value = p
  dashboardStore.fetch(p)
}

// ── Lifecycle ─────────────────────────────────────────────────────────────────

onMounted(() => {
  dashboardStore.fetch('30d')
})

// ── Chart options (verified v14 shapes — design.md §7) ───────────────────────

// Backend serialises `revenue` as a STRING (number_format with 2 decimals) so
// JSON precision is preserved end-to-end. AG Charts' bar series needs the value
// key to be numeric — coerce here at the boundary.
const toNumberRevenue = <T extends { revenue: string }>(rows: T[]): (T & { revenue: number })[] =>
  rows.map((row) => ({ ...row, revenue: Number(row.revenue) }))

/** Chart 1: Revenue per day — vertical bar (design.md §7, Chart 1) */
const salesPerDayOptions = computed<AgChartOptions>(() => ({
  data: toNumberRevenue(dashboardStore.current?.sales_per_day ?? []),
  title: { text: 'Revenue per day' },
  series: [
    { type: 'bar', xKey: 'date', yKey: 'revenue', yName: 'Revenue' },
  ],
  axes: [
    { type: 'category', position: 'bottom' },
    { type: 'number',   position: 'left' },
  ],
}))

/** Chart 2: Top products by revenue — horizontal bar (design.md §7, Chart 2) */
const topProductsOptions = computed<AgChartOptions>(() => ({
  data: toNumberRevenue(dashboardStore.current?.top_products ?? []),
  title: { text: 'Top products by revenue' },
  series: [
    { type: 'bar', direction: 'horizontal', xKey: 'name', yKey: 'revenue', yName: 'Revenue' },
  ],
  axes: [
    { type: 'number',   position: 'bottom' },
    { type: 'category', position: 'left' },
  ],
}))

/** Chart 3: Top clients by revenue — horizontal bar (design.md §7, Chart 3) */
const topClientsOptions = computed<AgChartOptions>(() => ({
  data: toNumberRevenue(dashboardStore.current?.top_clients ?? []),
  title: { text: 'Top clients by revenue' },
  series: [
    { type: 'bar', direction: 'horizontal', xKey: 'name', yKey: 'revenue', yName: 'Revenue' },
  ],
  axes: [
    { type: 'number',   position: 'bottom' },
    { type: 'category', position: 'left' },
  ],
}))
</script>

<template>
  <div class="p-lg">
    <!-- §9.3 — Header + period segmented buttons (always visible — ADR-8) -->
    <div class="flex items-center justify-between mb-md">
      <h1 class="text-headline-lg text-on-surface">Dashboard</h1>

      <div class="flex gap-sm">
        <Button
          :variant="period === '7d' ? 'default' : 'outline'"
          @click="setPeriod('7d')"
        >
          7d
        </Button>
        <Button
          :variant="period === '30d' ? 'default' : 'outline'"
          @click="setPeriod('30d')"
        >
          30d
        </Button>
        <Button
          :variant="period === '90d' ? 'default' : 'outline'"
          @click="setPeriod('90d')"
        >
          90d
        </Button>
      </div>
    </div>

    <!-- §9.2 — Loading state (ADR-12: minimal text, no skeletons) -->
    <div v-if="dashboardStore.loading" class="text-body-md text-on-surface-variant">
      Loading dashboard…
    </div>

    <!-- §9.2 — Error state -->
    <div v-else-if="dashboardStore.error" class="space-y-sm">
      <div class="rounded-md border border-error bg-error-container px-md py-sm text-on-error-container text-body-md">
        {{ dashboardStore.error }}
      </div>
      <Button variant="outline" @click="dashboardStore.fetch(period)">
        Retry
      </Button>
    </div>

    <!-- Content: KPI cards + empty-state message + charts -->
    <div v-else-if="dashboardStore.current" class="space-y-lg">

      <!-- §9.4 — Three KPI cards -->
      <div class="grid grid-cols-1 gap-md sm:grid-cols-3">
        <KpiCard
          label="Total revenue"
          :value="dashboardStore.current.total_revenue"
          format="currency"
        />
        <KpiCard
          label="Total sales"
          :value="dashboardStore.current.total_sales"
          format="number"
        />
        <KpiCard
          label="Avg. ticket"
          :value="dashboardStore.current.avg_ticket"
          format="currency"
        />
      </div>

      <!-- §9.5 — Empty-state contextual message (ADR-9: shows ALONGSIDE cards and charts) -->
      <EmptyState
        v-if="dashboardStore.current.total_sales === 0"
        title="No sales in this period"
        description="Try a different date range or create a new sale."
      >
        <template #action>
          <Button @click="$router.push('/sales')">View sales</Button>
        </template>
      </EmptyState>

      <!-- §9.6 — Three AG Charts instances (height required for AG Charts to render) -->
      <div class="space-y-lg">
        <AgCharts :options="salesPerDayOptions" style="height: 300px" />
        <AgCharts :options="topProductsOptions" style="height: 300px" />
        <AgCharts :options="topClientsOptions"  style="height: 300px" />
      </div>

    </div>
  </div>
</template>
