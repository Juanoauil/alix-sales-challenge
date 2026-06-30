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
     * Seed ~120 sales spread across the last 90 days.
     * Uses every client (12), every product (10) and every service (10) so the
     * dashboard's top_products / top_clients lists have meaningful ranking and
     * the revenue-per-day chart looks dense enough for the 7d / 30d / 90d
     * filters to show real differences.
     *
     * Deterministic via mt_srand — same DB after every `migrate:fresh --seed`.
     * Bypasses SaleService and creates Eloquent records directly (this is a
     * seeder, not a transactional write path).
     */
    public function run(): void
    {
        mt_srand(42);

        $clients  = Client::orderBy('id')->get();
        $products = Product::orderBy('id')->get();
        $services = Service::orderBy('id')->get();

        $sequences = [];
        $today     = Carbon::today();

        for ($daysAgo = 90; $daysAgo >= 0; $daysAgo--) {
            $date = $today->copy()->subDays($daysAgo)->format('Y-m-d');

            // Weighted daily volume: 10% no sales, 50% one, 30% two, 10% three.
            // Creates natural gaps + busier days for chart variability.
            $roll = mt_rand(0, 99);
            $salesToday = match (true) {
                $roll < 10  => 0,
                $roll < 60  => 1,
                $roll < 90  => 2,
                default     => 3,
            };

            for ($s = 0; $s < $salesToday; $s++) {
                $client = $clients[mt_rand(0, count($clients) - 1)];

                $itemCount = mt_rand(1, 3);
                $items     = [];

                for ($i = 0; $i < $itemCount; $i++) {
                    $qty       = mt_rand(1, 5);
                    $isProduct = mt_rand(0, 99) < 70;

                    if ($isProduct) {
                        $p = $products[mt_rand(0, count($products) - 1)];
                        $items[] = [
                            'product_id' => $p->id,
                            'service_id' => null,
                            'item_name'  => $p->name,
                            'quantity'   => $qty,
                            'unit_price' => $p->price,
                            'subtotal'   => bcmul($p->price, (string) $qty, 2),
                        ];
                    } else {
                        $sv = $services[mt_rand(0, count($services) - 1)];
                        $items[] = [
                            'product_id' => null,
                            'service_id' => $sv->id,
                            'item_name'  => $sv->name,
                            'quantity'   => $qty,
                            'unit_price' => $sv->price,
                            'subtotal'   => bcmul($sv->price, (string) $qty, 2),
                        ];
                    }
                }

                $seqKey            = "{$client->id}:{$date}";
                $sequences[$seqKey] = ($sequences[$seqKey] ?? 0) + 1;

                $this->createSale($client->id, $date, $sequences[$seqKey], $items);
            }
        }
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
