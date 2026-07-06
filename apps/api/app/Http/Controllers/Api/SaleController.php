<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreSaleRequest;
use App\Http\Resources\SaleResource;
use App\Models\Sale;
use App\Services\SaleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * SaleController — thin controller. All business logic is in SaleService (ADR-3).
 *
 * ADR-8: all eager-loads use withTrashed() closures so soft-deleted clients/products/services
 *        are still resolved when referenced by historical sales.
 * ADR-9: only index/store/show — no update, no delete.
 * ADR-11: index accepts ?client_id=, ?date_from=, ?date_to= for server-side filtering.
 */
class SaleController extends Controller
{
    public function __construct(
        private readonly SaleService $saleService
    ) {}

    /** ADR-11: no items on index (payload size); show loads them. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min($request->integer('per_page', 15), 200);

        $sales = Sale::with(['client' => fn ($q) => $q->withTrashed()])
            ->when($request->client_id, fn ($q, $v) => $q->where('client_id', $v))
            ->when($request->date_from, fn ($q, $v) => $q->whereDate('sale_date', '>=', $v))
            ->when($request->date_to, fn ($q, $v) => $q->whereDate('sale_date', '<=', $v))
            ->paginate($perPage);

        return SaleResource::collection($sales);
    }

    /** ADR-8: returns 201 with full sale + items eager-loaded. Delegates rules to SaleService. */
    public function store(StoreSaleRequest $request): JsonResponse
    {
        return (new SaleResource($this->saleService->create($request->validated())))
            ->response()
            ->setStatusCode(201);
    }

    /** ADR-8: withTrashed() on all relations — historical sales survive soft-deletes. */
    public function show(Sale $sale): SaleResource
    {
        $sale->load([
            'client' => fn ($q) => $q->withTrashed(),
            'items.product' => fn ($q) => $q->withTrashed(),
            'items.service' => fn ($q) => $q->withTrashed(),
        ]);

        return new SaleResource($sale);
    }
}
