<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\DashboardIndexRequest;
use App\Models\Client;
use App\Models\Sale;
use App\Models\SaleItem;
use Illuminate\Support\Collection;

/**
 * DashboardController — read-only aggregation endpoint.
 *
 * ADR-2 (thin controller): Dashboard is a pure SELECT surface — five aggregate queries,
 * zero business rules, zero rollback semantics, zero multi-step coordination.
 * The project rule is: Service class iff (transactional boundary) AND (business rules).
 * Dashboard satisfies neither condition. SaleService is the existence-proof of when a
 * Service IS justified; dashboard is the counterexample of when it is not.
 *
 * ADR-7 (flat array): Returns a plain associative array — Laravel serialises it to JSON.
 * No DashboardResource. `AppServiceProvider::withoutWrapping()` is already set.
 * The endpoint is a one-shot aggregate envelope; no second consumer to keep in sync.
 *
 * Revenue sources:
 * - KPIs and sales_per_day use `sales.total` — canonical roll-up (ADR-4).
 * - top_products uses `sale_items.subtotal` — per-product breakdown requires line grain (ADR-5).
 */
class DashboardController extends Controller
{
    /**
     * GET /api/dashboard?period=7d|30d|90d
     *
     * Returns a flat envelope with three KPIs and three chart series.
     * Period defaults to 30d (handled in DashboardIndexRequest::validated()).
     */
    public function index(DashboardIndexRequest $request): array
    {
        $period   = $request->validated()['period'];
        $endsAt   = now()->toDateString();
        $startsAt = now()->subDays(match ($period) {
            '7d'  => 7,
            '30d' => 30,
            '90d' => 90,
        })->toDateString();

        [$totalRevenue, $totalSales, $avgTicket] = $this->computeKpis($startsAt, $endsAt);
        $salesPerDay = $this->computeSalesPerDay($startsAt, $endsAt);
        $topProducts = $this->computeTopProducts($startsAt, $endsAt);
        $topClients  = $this->computeTopClients($startsAt, $endsAt);

        return [
            'period'        => $period,
            'starts_at'     => $startsAt,
            'ends_at'       => $endsAt,
            'total_revenue' => $totalRevenue,
            'total_sales'   => $totalSales,
            'avg_ticket'    => $avgTicket,
            'sales_per_day' => $salesPerDay,
            'top_products'  => $topProducts,
            'top_clients'   => $topClients,
        ];
    }

    /**
     * Query 1: KPIs — total_revenue + total_sales in ONE query (ADR-4).
     * avg_ticket computed in PHP with division-by-zero guard.
     *
     * @return array{string, int, string} [$totalRevenue, $totalSales, $avgTicket]
     */
    private function computeKpis(string $startsAt, string $endsAt): array
    {
        $kpi = Sale::whereBetween('sale_date', [$startsAt, $endsAt])
            ->selectRaw('COALESCE(SUM(total), 0) as total_revenue, COUNT(*) as total_sales')
            ->first();

        $totalRevenue = (string) number_format((float) $kpi->total_revenue, 2, '.', '');
        $totalSales   = (int) $kpi->total_sales;
        // Guard division — backend NEVER returns NaN (ADR-4)
        $avgTicket = $totalSales > 0
            ? (string) number_format($kpi->total_revenue / $totalSales, 2, '.', '')
            : '0.00';

        return [$totalRevenue, $totalSales, $avgTicket];
    }

    /**
     * Query 2: sales_per_day — vertical bar chart series (ADR-4).
     * One row per calendar date with sales in the window, sorted ascending.
     */
    private function computeSalesPerDay(string $startsAt, string $endsAt): Collection
    {
        return Sale::whereBetween('sale_date', [$startsAt, $endsAt])
            ->select('sale_date as date')
            ->selectRaw('SUM(total) as revenue, COUNT(*) as sales')
            ->groupBy('sale_date')
            ->orderBy('sale_date')
            ->get()
            ->map(fn ($r) => [
                'date'    => $r->date,
                'revenue' => number_format((float) $r->revenue, 2, '.', ''),
                'sales'   => (int) $r->sales,
            ]);
    }

    /**
     * Query 3: top_products — line-level breakdown (ADR-5).
     *
     * Groups by product_id (not item_name) to handle renames; MAX(item_name) is the
     * snapshot — historical truth per ADR-5. whereNotNull excludes service lines and
     * hard-deleted product FKs (SET NULL).
     */
    private function computeTopProducts(string $startsAt, string $endsAt): Collection
    {
        return SaleItem::query()
            ->whereHas('sale', fn ($q) => $q->whereBetween('sale_date', [$startsAt, $endsAt]))
            ->whereNotNull('product_id')
            ->selectRaw('product_id as id, MAX(item_name) as name, SUM(subtotal) as revenue, SUM(quantity) as units_sold')
            ->groupBy('product_id')
            ->orderByDesc('revenue')
            ->limit(5)
            ->get()
            ->map(fn ($r) => [
                'id'         => $r->id,
                'name'       => $r->name,
                'revenue'    => number_format((float) $r->revenue, 2, '.', ''),
                'units_sold' => (int) $r->units_sold,
            ]);
    }

    /**
     * Query 4: top_clients — TWO queries: aggregate + Client::withTrashed() lookup (ADR-6).
     *
     * Soft-deleted clients are included by design: historical revenue must show who bought
     * (ADR-6, mirrors SaleResource withTrashed pattern from sales-engine ADR-8).
     */
    private function computeTopClients(string $startsAt, string $endsAt): Collection
    {
        $clientAgg = Sale::whereBetween('sale_date', [$startsAt, $endsAt])
            ->select('client_id')
            ->selectRaw('SUM(total) as revenue, COUNT(*) as sales')
            ->groupBy('client_id')
            ->orderByDesc('revenue')
            ->limit(5)
            ->get();

        $clients = Client::withTrashed()
            ->whereIn('id', $clientAgg->pluck('client_id'))
            ->get()
            ->keyBy('id');

        return $clientAgg->map(fn ($row) => [
            'id'      => $row->client_id,
            'name'    => $clients[$row->client_id]->name ?? '(unknown)',
            'revenue' => number_format((float) $row->revenue, 2, '.', ''),
            'sales'   => (int) $row->sales,
        ]);
    }
}
