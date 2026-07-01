<?php

namespace App\Services;

use App\Exceptions\ClientProductPurchaseCapExceededException;
use App\Exceptions\InsufficientStockException;
use App\Exceptions\ThreeClientsCapExceededException;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Service;
use Illuminate\Support\Facades\DB;

/**
 * SaleService — owns the DB::transaction, all four business rules, and the multi-step
 * read-modify-write for sale creation.
 *
 * ADR-3: service layer justified here because we have a transaction, three row locks,
 * four business rules, and a multi-step write. This is what services are for.
 *
 * DEADLOCK NOTE: always lock products in id ASC order (ADR-7). Every code path that
 * acquires product row locks MUST sort ids ascending before calling lockForUpdate().
 * This prevents lock-ordering cycles between concurrent transactions.
 */
class SaleService
{
    /**
     * Create a sale from validated input.
     *
     * All business-rule validations MUST execute inside a single DB::transaction.
     * Any exception (domain or otherwise) triggers automatic ROLLBACK.
     *
     * @param  array{
     *   client_id: int,
     *   sale_date: string,
     *   items: array<int, array{product_id: int|null, service_id: int|null, quantity: int}>
     * }  $input
     */
    public function create(array $input): Sale
    {
        return DB::transaction(function () use ($input) {
            $clientId = (int) $input['client_id'];
            $saleDate = $input['sale_date'];
            $items    = $input['items'];

            // ── Step 1: Collect all product IDs (direct + via service requirements) ──
            // ADR-7: build sorted list before locking.

            $directProductIds = collect($items)
                ->whereNotNull('product_id')
                ->pluck('product_id');

            $serviceIds = collect($items)
                ->whereNotNull('service_id')
                ->pluck('service_id');

            $services = Service::whereIn('id', $serviceIds)
                ->get()
                ->keyBy('id');

            // required_product_id is mandatory on services — no null filter needed.
            $indirectProductIds = $services->pluck('required_product_id');

            $allProductIds = $directProductIds
                ->merge($indirectProductIds)
                ->unique()
                ->sort()     // ADR-7: ascending order for deadlock prevention
                ->values();

            // ── Step 2: Lock products in id ASC order (ADR-4, ADR-7) ──
            $products = Product::whereIn('id', $allProductIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // ── Step 3: Validate Rule (c): stock >= sum(quantity) per product (ADR-6) ──
            // Aggregates direct Product-line demand + indirect Service-line demand.
            $demandPerProduct = [];

            foreach ($items as $line) {
                if (($line['product_id'] ?? null) !== null) {
                    $pid = (int) $line['product_id'];
                    $demandPerProduct[$pid] = ($demandPerProduct[$pid] ?? 0) + (int) $line['quantity'];
                } elseif (($line['service_id'] ?? null) !== null) {
                    $service = $services[(int) $line['service_id']];
                    $pid = (int) $service->required_product_id;
                    $demandPerProduct[$pid] = ($demandPerProduct[$pid] ?? 0) + (int) $line['quantity'];
                }
            }

            foreach ($demandPerProduct as $productId => $demand) {
                /** @var Product $product */
                $product = $products[$productId];
                if ($product->stock < $demand) {
                    throw new InsufficientStockException($product, $demand);
                }
            }

            // ── Step 4: Validate Rule (b): max 3 distinct clients per product per day ──
            foreach ($demandPerProduct as $productId => $_) {
                /** @var Product $product */
                $product = $products[$productId];

                $distinctClients = SaleItem::query()
                    ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                    ->where('sale_items.product_id', $productId)
                    ->whereDate('sales.sale_date', $saleDate)
                    ->distinct()
                    ->pluck('sales.client_id');

                $clientAlreadyIn = $distinctClients->contains($clientId);

                if ($distinctClients->count() >= 3 && ! $clientAlreadyIn) {
                    throw new ThreeClientsCapExceededException($product);
                }
            }

            // ── Step 4b: Validate: same client cannot buy the same product more than 3 times per day ──
            // Counts distinct EXISTING sales for this client on this date that touch
            // the product — either directly (sale_items.product_id) OR indirectly
            // through a service whose required_product_id matches. The current sale
            // in progress is NOT counted yet; we throw when existing >= 3 (this would be the 4th).
            foreach ($demandPerProduct as $productId => $_) {
                /** @var Product $product */
                $product = $products[$productId];

                $existingSales = SaleItem::query()
                    ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                    ->leftJoin('services', 'services.id', '=', 'sale_items.service_id')
                    ->where('sales.client_id', $clientId)
                    ->whereDate('sales.sale_date', $saleDate)
                    ->where(function ($q) use ($productId) {
                        $q->where('sale_items.product_id', $productId)
                          ->orWhere('services.required_product_id', $productId);
                    })
                    ->distinct()
                    ->count('sales.id');

                if ($existingSales >= 3) {
                    throw new ClientProductPurchaseCapExceededException($product);
                }
            }

            // ── Step 5: Compute daily_sequence (Rule a — ADR-10) ──
            // PostgreSQL does not allow FOR UPDATE with aggregate functions (COUNT(*)).
            // Workaround: select ids with lockForUpdate(), then count the returned rows.
            // This serialises concurrent creates for the same (client_id, sale_date).
            $lockedSaleCount = Sale::where('client_id', $clientId)
                ->whereDate('sale_date', $saleDate)
                ->select('id')
                ->lockForUpdate()
                ->get()
                ->count();

            $dailySequence = $lockedSaleCount + 1;

            // ── Step 6: Build snapshots + persist sale + sale_items (ADR-5) ──
            $itemsToInsert = collect($items)->map(function (array $line) use ($products, $services) {
                if (($line['product_id'] ?? null) !== null) {
                    /** @var Product $product */
                    $product = $products[(int) $line['product_id']];

                    return [
                        'product_id' => $product->id,
                        'service_id' => null,
                        'item_name'  => $product->name,
                        'unit_price' => $product->price,
                        'quantity'   => (int) $line['quantity'],
                        'subtotal'   => bcmul((string) $product->price, (string) $line['quantity'], 2),
                    ];
                } else {
                    /** @var Service $service */
                    $service = $services[(int) $line['service_id']];

                    return [
                        'product_id' => null,
                        'service_id' => $service->id,
                        'item_name'  => $service->name,
                        'unit_price' => $service->price,
                        'quantity'   => (int) $line['quantity'],
                        'subtotal'   => bcmul((string) $service->price, (string) $line['quantity'], 2),
                    ];
                }
            });

            $total = $itemsToInsert->sum('subtotal');

            $sale = Sale::create([
                'client_id'      => $clientId,
                'sale_date'      => $saleDate,
                'daily_sequence' => $dailySequence,
                'total'          => $total,
            ]);

            $sale->items()->createMany($itemsToInsert->toArray());

            // ── Step 7: Decrement product stock (Rule d — atomic, inside the lock) ──
            foreach ($demandPerProduct as $productId => $demand) {
                $products[$productId]->decrement('stock', $demand);
            }

            // ── Step 8: Eager-load relations for response (ADR-8) ──
            return $sale->fresh([
                'client'        => fn ($q) => $q->withTrashed(),
                'items.product' => fn ($q) => $q->withTrashed(),
                'items.service' => fn ($q) => $q->withTrashed(),
            ]);
        });
    }
}
