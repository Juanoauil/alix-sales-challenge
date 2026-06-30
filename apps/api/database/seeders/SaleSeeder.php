<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Service;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class SaleSeeder extends Seeder
{
    /**
     * Seed 8 sales distributed across 3 recent dates.
     * Uses clients 1–3 (first 3 from ClientSeeder) and products 1–3, services 1–2.
     * Bypasses SaleService — directly creates Eloquent records for seeding purposes.
     */
    public function run(): void
    {
        $clientIds  = Client::orderBy('id')->take(3)->pluck('id')->toArray();
        $productIds = Product::orderBy('id')->take(3)->pluck('id')->toArray();
        $products   = Product::orderBy('id')->take(3)->get()->keyBy('id');
        $serviceIds = Service::orderBy('id')->take(2)->pluck('id')->toArray();
        $services   = Service::orderBy('id')->take(2)->get()->keyBy('id');

        $today     = Carbon::today()->format('Y-m-d');
        $yesterday = Carbon::yesterday()->format('Y-m-d');
        $dayBefore = Carbon::today()->subDays(2)->format('Y-m-d');

        // Track daily_sequence per (client_id, sale_date)
        $sequences = [];

        $nextSeq = function (int $clientId, string $date) use (&$sequences): int {
            $key = "{$clientId}:{$date}";
            $sequences[$key] = ($sequences[$key] ?? 0) + 1;
            return $sequences[$key];
        };

        // --- Sale 1: client[0], today, 1 product line ---
        $this->createSale(
            $clientIds[0],
            $today,
            $nextSeq($clientIds[0], $today),
            [
                [
                    'product_id' => $productIds[0],
                    'service_id' => null,
                    'item_name'  => $products[$productIds[0]]->name,
                    'quantity'   => 2,
                    'unit_price' => $products[$productIds[0]]->price,
                    'subtotal'   => bcmul($products[$productIds[0]]->price, '2', 2),
                ],
            ]
        );

        // --- Sale 2: client[0], today, 2 product lines ---
        $this->createSale(
            $clientIds[0],
            $today,
            $nextSeq($clientIds[0], $today),
            [
                [
                    'product_id' => $productIds[1],
                    'service_id' => null,
                    'item_name'  => $products[$productIds[1]]->name,
                    'quantity'   => 1,
                    'unit_price' => $products[$productIds[1]]->price,
                    'subtotal'   => bcmul($products[$productIds[1]]->price, '1', 2),
                ],
                [
                    'product_id' => $productIds[2],
                    'service_id' => null,
                    'item_name'  => $products[$productIds[2]]->name,
                    'quantity'   => 3,
                    'unit_price' => $products[$productIds[2]]->price,
                    'subtotal'   => bcmul($products[$productIds[2]]->price, '3', 2),
                ],
            ]
        );

        // --- Sale 3: client[1], today, 1 product line + 1 service line ---
        $this->createSale(
            $clientIds[1],
            $today,
            $nextSeq($clientIds[1], $today),
            [
                [
                    'product_id' => $productIds[0],
                    'service_id' => null,
                    'item_name'  => $products[$productIds[0]]->name,
                    'quantity'   => 1,
                    'unit_price' => $products[$productIds[0]]->price,
                    'subtotal'   => bcmul($products[$productIds[0]]->price, '1', 2),
                ],
                [
                    'product_id' => null,
                    'service_id' => $serviceIds[0],
                    'item_name'  => $services[$serviceIds[0]]->name,
                    'quantity'   => 1,
                    'unit_price' => $services[$serviceIds[0]]->price,
                    'subtotal'   => bcmul($services[$serviceIds[0]]->price, '1', 2),
                ],
            ]
        );

        // --- Sale 4: client[2], today, 1 service line ---
        $this->createSale(
            $clientIds[2],
            $today,
            $nextSeq($clientIds[2], $today),
            [
                [
                    'product_id' => null,
                    'service_id' => $serviceIds[1],
                    'item_name'  => $services[$serviceIds[1]]->name,
                    'quantity'   => 2,
                    'unit_price' => $services[$serviceIds[1]]->price,
                    'subtotal'   => bcmul($services[$serviceIds[1]]->price, '2', 2),
                ],
            ]
        );

        // --- Sale 5: client[0], yesterday, 1 product line ---
        $this->createSale(
            $clientIds[0],
            $yesterday,
            $nextSeq($clientIds[0], $yesterday),
            [
                [
                    'product_id' => $productIds[2],
                    'service_id' => null,
                    'item_name'  => $products[$productIds[2]]->name,
                    'quantity'   => 1,
                    'unit_price' => $products[$productIds[2]]->price,
                    'subtotal'   => bcmul($products[$productIds[2]]->price, '1', 2),
                ],
            ]
        );

        // --- Sale 6: client[1], yesterday, 2 product lines ---
        $this->createSale(
            $clientIds[1],
            $yesterday,
            $nextSeq($clientIds[1], $yesterday),
            [
                [
                    'product_id' => $productIds[1],
                    'service_id' => null,
                    'item_name'  => $products[$productIds[1]]->name,
                    'quantity'   => 2,
                    'unit_price' => $products[$productIds[1]]->price,
                    'subtotal'   => bcmul($products[$productIds[1]]->price, '2', 2),
                ],
                [
                    'product_id' => $productIds[2],
                    'service_id' => null,
                    'item_name'  => $products[$productIds[2]]->name,
                    'quantity'   => 1,
                    'unit_price' => $products[$productIds[2]]->price,
                    'subtotal'   => bcmul($products[$productIds[2]]->price, '1', 2),
                ],
            ]
        );

        // --- Sale 7: client[2], day-before-yesterday, 1 product line ---
        $this->createSale(
            $clientIds[2],
            $dayBefore,
            $nextSeq($clientIds[2], $dayBefore),
            [
                [
                    'product_id' => $productIds[0],
                    'service_id' => null,
                    'item_name'  => $products[$productIds[0]]->name,
                    'quantity'   => 4,
                    'unit_price' => $products[$productIds[0]]->price,
                    'subtotal'   => bcmul($products[$productIds[0]]->price, '4', 2),
                ],
            ]
        );

        // --- Sale 8: client[1], day-before-yesterday, 1 service line ---
        $this->createSale(
            $clientIds[1],
            $dayBefore,
            $nextSeq($clientIds[1], $dayBefore),
            [
                [
                    'product_id' => null,
                    'service_id' => $serviceIds[0],
                    'item_name'  => $services[$serviceIds[0]]->name,
                    'quantity'   => 1,
                    'unit_price' => $services[$serviceIds[0]]->price,
                    'subtotal'   => bcmul($services[$serviceIds[0]]->price, '1', 2),
                ],
            ]
        );
    }

    /**
     * Create a sale with its line items, bypassing SaleService.
     *
     * @param  array<array<string, mixed>>  $items
     */
    private function createSale(int $clientId, string $saleDate, int $dailySequence, array $items): void
    {
        $total = collect($items)->sum('subtotal');

        $sale = Sale::create([
            'client_id'      => $clientId,
            'sale_date'      => $saleDate,
            'daily_sequence' => $dailySequence,
            'total'          => $total,
        ]);

        $sale->items()->createMany($items);
    }
}
