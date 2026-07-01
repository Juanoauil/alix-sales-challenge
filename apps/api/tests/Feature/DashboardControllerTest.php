<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * DashboardControllerTest — covers all spec scenarios from specs/dashboard.md.
 *
 * Pattern: RefreshDatabase + actingAs via helper, explicit factory setup per test.
 * No strict TDD — controller exists before tests run (per tasks.md §4).
 */
class DashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Create a Sale with at least one SaleItem (product line).
     * Accepts overrides for client_id, sale_date, total.
     * daily_sequence defaults to 1 (tests only create one sale per client per day
     * unless explicitly testing the sequence rule, which is outside this test file).
     */
    private function makeSale(array $overrides = []): Sale
    {
        $client = $overrides['client_id'] ?? null;
        if ($client === null) {
            $client = Client::factory()->create()->id;
        }

        $product = Product::factory()->create(['stock' => 100, 'price' => '10.00']);

        $sale = Sale::factory()->create(array_merge([
            'client_id'      => $client,
            'sale_date'      => now()->subDays(5)->toDateString(),
            'daily_sequence' => 1,
            'total'          => '10.00',
        ], $overrides));

        SaleItem::factory()->create([
            'sale_id'    => $sale->id,
            'product_id' => $product->id,
            'service_id' => null,
            'item_name'  => $product->name,
            'quantity'   => 1,
            'unit_price' => '10.00',
            'subtotal'   => $overrides['total'] ?? '10.00',
        ]);

        return $sale;
    }

    // ── §4.2 — Flat envelope 200 ─────────────────────────────────────────────

    public function test_returns_flat_envelope_200(): void
    {
        $response = $this->actingAs($this->user)->getJson('/api/dashboard');

        $response->assertStatus(200)
                 ->assertJsonStructure([
                     'period',
                     'starts_at',
                     'ends_at',
                     'total_revenue',
                     'total_sales',
                     'avg_ticket',
                     'sales_per_day',
                     'top_products',
                     'top_clients',
                 ]);

        // Assert no top-level 'data' wrapper (AppServiceProvider::withoutWrapping() + plain array)
        $this->assertArrayNotHasKey('data', $response->json());
    }

    // ── §4.3 — Unauthenticated 401 ──────────────────────────────────────────

    public function test_unauthenticated_returns_401(): void
    {
        $response = $this->getJson('/api/dashboard');

        $response->assertStatus(401);
    }

    // ── §4.4 — Default period 30d ────────────────────────────────────────────

    public function test_defaults_to_30d_when_no_period_param(): void
    {
        $response = $this->actingAs($this->user)->getJson('/api/dashboard');

        $response->assertStatus(200)
                 ->assertJsonPath('period', '30d');
    }

    // ── §4.5 — Invalid period 422 ────────────────────────────────────────────

    public function test_invalid_period_returns_422(): void
    {
        $response = $this->actingAs($this->user)->getJson('/api/dashboard?period=invalid');

        $response->assertStatus(422)
                 ->assertJsonStructure(['errors' => ['period']]);
    }

    // ── §4.6 — total_revenue sums sales.total ────────────────────────────────

    public function test_total_revenue_sums_sales_total(): void
    {
        $client = Client::factory()->create();
        $this->makeSale(['client_id' => $client->id, 'sale_date' => now()->subDays(5)->toDateString(), 'daily_sequence' => 1, 'total' => '100.00']);
        $this->makeSale(['client_id' => $client->id, 'sale_date' => now()->subDays(5)->toDateString(), 'daily_sequence' => 2, 'total' => '200.00']);
        $this->makeSale(['client_id' => $client->id, 'sale_date' => now()->subDays(5)->toDateString(), 'daily_sequence' => 3, 'total' => '300.00']);

        $response = $this->actingAs($this->user)->getJson('/api/dashboard?period=30d');

        $response->assertStatus(200)
                 ->assertJsonPath('total_revenue', '600.00');
    }

    // ── §4.7 — total_revenue is a decimal string ─────────────────────────────

    public function test_total_revenue_is_decimal_string(): void
    {
        $this->makeSale(['total' => '123.45']);

        $response = $this->actingAs($this->user)->getJson('/api/dashboard');

        $response->assertStatus(200);
        $totalRevenue = $response->json('total_revenue');
        $this->assertIsString($totalRevenue);
        $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $totalRevenue);
    }

    // ── §4.8 — total_sales counts rows ───────────────────────────────────────

    public function test_total_sales_counts_rows(): void
    {
        $client = Client::factory()->create();
        $this->makeSale(['client_id' => $client->id, 'sale_date' => now()->subDays(5)->toDateString(), 'daily_sequence' => 1]);
        $this->makeSale(['client_id' => $client->id, 'sale_date' => now()->subDays(5)->toDateString(), 'daily_sequence' => 2]);
        $this->makeSale(['client_id' => $client->id, 'sale_date' => now()->subDays(5)->toDateString(), 'daily_sequence' => 3]);

        $response = $this->actingAs($this->user)->getJson('/api/dashboard?period=30d');

        $response->assertStatus(200);
        $this->assertSame(3, $response->json('total_sales'));
    }

    // ── §4.9 — avg_ticket correct ────────────────────────────────────────────

    public function test_avg_ticket_correct(): void
    {
        $client = Client::factory()->create();
        $this->makeSale(['client_id' => $client->id, 'sale_date' => now()->subDays(5)->toDateString(), 'daily_sequence' => 1, 'total' => '100.00']);
        $this->makeSale(['client_id' => $client->id, 'sale_date' => now()->subDays(5)->toDateString(), 'daily_sequence' => 2, 'total' => '200.00']);
        $this->makeSale(['client_id' => $client->id, 'sale_date' => now()->subDays(5)->toDateString(), 'daily_sequence' => 3, 'total' => '300.00']);

        $response = $this->actingAs($this->user)->getJson('/api/dashboard?period=30d');

        $response->assertStatus(200)
                 ->assertJsonPath('total_revenue', '600.00')
                 ->assertJsonPath('avg_ticket', '200.00');
    }

    // ── §4.10 — KPIs zero when no sales in period ────────────────────────────

    public function test_kpis_zero_when_no_sales_in_period(): void
    {
        // Seed a sale OUTSIDE the 7d window (60 days ago) — should not appear
        $this->makeSale(['sale_date' => now()->subDays(60)->toDateString()]);

        $response = $this->actingAs($this->user)->getJson('/api/dashboard?period=7d');

        $response->assertStatus(200)
                 ->assertJsonPath('total_revenue', '0.00')
                 ->assertJsonPath('total_sales', 0)
                 ->assertJsonPath('avg_ticket', '0.00')
                 ->assertJsonPath('sales_per_day', [])
                 ->assertJsonPath('top_products', [])
                 ->assertJsonPath('top_clients', []);
    }

    // ── §4.11 — sales_per_day sorted ascending ───────────────────────────────

    public function test_sales_per_day_sorted_asc(): void
    {
        $client = Client::factory()->create();
        $this->makeSale(['client_id' => $client->id, 'sale_date' => now()->subDays(10)->toDateString(), 'daily_sequence' => 1]);
        $this->makeSale(['client_id' => $client->id, 'sale_date' => now()->subDays(5)->toDateString(),  'daily_sequence' => 1]);
        $this->makeSale(['client_id' => $client->id, 'sale_date' => now()->subDays(2)->toDateString(),  'daily_sequence' => 1]);

        $response = $this->actingAs($this->user)->getJson('/api/dashboard?period=30d');

        $response->assertStatus(200);
        $days = $response->json('sales_per_day');
        $this->assertCount(3, $days);
        // assertLessThanOrEqual($expected, $actual) — asserts actual <= expected
        // days[0] <= days[1]: $actual=days[0], $expected=days[1]
        $this->assertLessThanOrEqual($days[1]['date'], $days[0]['date']);
        // days[1] <= days[2]: $actual=days[1], $expected=days[2]
        $this->assertLessThanOrEqual($days[2]['date'], $days[1]['date']);
    }

    // ── §4.12 — sales_per_day entry shape ────────────────────────────────────

    public function test_sales_per_day_entry_shape(): void
    {
        $this->makeSale(['sale_date' => now()->subDays(5)->toDateString(), 'total' => '42.00']);

        $response = $this->actingAs($this->user)->getJson('/api/dashboard?period=30d');

        $response->assertStatus(200);
        $entry = $response->json('sales_per_day.0');
        $this->assertArrayHasKey('date', $entry);
        $this->assertArrayHasKey('revenue', $entry);
        $this->assertArrayHasKey('sales', $entry);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $entry['date']);
        $this->assertIsInt($entry['sales']);
    }

    // ── §4.13 — sales_per_day one entry per date ─────────────────────────────

    public function test_sales_per_day_one_entry_per_date(): void
    {
        $client = Client::factory()->create();
        $this->makeSale(['client_id' => $client->id, 'sale_date' => '2026-06-20', 'daily_sequence' => 1, 'total' => '100.00']);
        $this->makeSale(['client_id' => $client->id, 'sale_date' => '2026-06-20', 'daily_sequence' => 2, 'total' => '250.00']);
        $this->makeSale(['client_id' => $client->id, 'sale_date' => '2026-06-21', 'daily_sequence' => 1, 'total' => '50.00']);

        $response = $this->actingAs($this->user)->getJson('/api/dashboard?period=30d');

        $response->assertStatus(200);
        $days = $response->json('sales_per_day');
        // Find the 2026-06-20 entry
        $june20 = collect($days)->firstWhere('date', '2026-06-20');
        $this->assertNotNull($june20);
        $this->assertSame('350.00', $june20['revenue']);
        $this->assertSame(2, $june20['sales']);
        // Exactly 2 dates total
        $this->assertCount(2, $days);
    }

    // ── §4.14 — top_products at most 5 ──────────────────────────────────────

    public function test_top_products_at_most_5(): void
    {
        $client = Client::factory()->create();
        $date   = now()->subDays(5)->toDateString();

        for ($i = 1; $i <= 8; $i++) {
            $product = Product::factory()->create(['stock' => 100, 'price' => '10.00']);
            $sale    = Sale::factory()->create([
                'client_id'      => $client->id,
                'sale_date'      => $date,
                'daily_sequence' => $i,
                'total'          => '10.00',
            ]);
            SaleItem::factory()->create([
                'sale_id'    => $sale->id,
                'product_id' => $product->id,
                'service_id' => null,
                'item_name'  => $product->name,
                'quantity'   => 1,
                'unit_price' => '10.00',
                'subtotal'   => '10.00',
            ]);
        }

        $response = $this->actingAs($this->user)->getJson('/api/dashboard?period=30d');

        $response->assertStatus(200);
        $this->assertLessThanOrEqual(5, count($response->json('top_products')));
    }

    // ── §4.15 — top_products ordered desc by revenue ─────────────────────────

    public function test_top_products_ordered_desc_by_revenue(): void
    {
        $client = Client::factory()->create();
        $date   = now()->subDays(5)->toDateString();

        $revenues = ['300.00', '100.00', '200.00'];
        foreach ($revenues as $seq => $rev) {
            $product = Product::factory()->create(['stock' => 100, 'price' => $rev]);
            $sale    = Sale::factory()->create([
                'client_id'      => $client->id,
                'sale_date'      => $date,
                'daily_sequence' => $seq + 1,
                'total'          => $rev,
            ]);
            SaleItem::factory()->create([
                'sale_id'    => $sale->id,
                'product_id' => $product->id,
                'service_id' => null,
                'item_name'  => $product->name,
                'quantity'   => 1,
                'unit_price' => $rev,
                'subtotal'   => $rev,
            ]);
        }

        $response = $this->actingAs($this->user)->getJson('/api/dashboard?period=30d');

        $response->assertStatus(200);
        $products = $response->json('top_products');
        $this->assertCount(3, $products);
        // Verify descending order
        $this->assertGreaterThanOrEqual((float) $products[1]['revenue'], (float) $products[0]['revenue']);
        $this->assertGreaterThanOrEqual((float) $products[2]['revenue'], (float) $products[1]['revenue']);
    }

    // ── §4.16 — top_products uses snapshot item_name ─────────────────────────

    public function test_top_products_uses_snapshot_item_name(): void
    {
        $client  = Client::factory()->create();
        $product = Product::factory()->create(['name' => 'Widget A', 'stock' => 100, 'price' => '50.00']);
        $sale    = Sale::factory()->create([
            'client_id'      => $client->id,
            'sale_date'      => now()->subDays(5)->toDateString(),
            'daily_sequence' => 1,
            'total'          => '50.00',
        ]);
        SaleItem::factory()->create([
            'sale_id'    => $sale->id,
            'product_id' => $product->id,
            'service_id' => null,
            'item_name'  => 'Widget A', // snapshot at sale time
            'quantity'   => 1,
            'unit_price' => '50.00',
            'subtotal'   => '50.00',
        ]);

        // Rename the product AFTER the sale
        $product->update(['name' => 'Widget B']);

        $response = $this->actingAs($this->user)->getJson('/api/dashboard?period=30d');

        $response->assertStatus(200);
        $entry = collect($response->json('top_products'))->firstWhere('id', $product->id);
        $this->assertNotNull($entry);
        // Must show the snapshot name from sale_items.item_name, NOT the live products.name
        $this->assertSame('Widget A', $entry['name']);
    }

    // ── §4.17 — top_products survives product soft-delete ────────────────────

    public function test_top_products_survives_product_soft_delete(): void
    {
        $client  = Client::factory()->create();
        $product = Product::factory()->create(['name' => 'Durable Widget', 'stock' => 100, 'price' => '75.00']);
        $sale    = Sale::factory()->create([
            'client_id'      => $client->id,
            'sale_date'      => now()->subDays(5)->toDateString(),
            'daily_sequence' => 1,
            'total'          => '75.00',
        ]);
        SaleItem::factory()->create([
            'sale_id'    => $sale->id,
            'product_id' => $product->id,
            'service_id' => null,
            'item_name'  => 'Durable Widget',
            'quantity'   => 1,
            'unit_price' => '75.00',
            'subtotal'   => '75.00',
        ]);

        // Soft-delete the product AFTER the sale
        $product->delete();

        $response = $this->actingAs($this->user)->getJson('/api/dashboard?period=30d');

        $response->assertStatus(200);
        // Product still appears because product_id FK is NOT nulled on soft-delete (SET NULL is hard-delete only)
        $entry = collect($response->json('top_products'))->firstWhere('id', $product->id);
        $this->assertNotNull($entry);
        $this->assertSame('Durable Widget', $entry['name']);
    }

    // ── §4.18 — top_products excludes service line items ─────────────────────

    public function test_top_products_excludes_service_line_items(): void
    {
        $client  = Client::factory()->create();
        $date    = now()->subDays(5)->toDateString();

        // 3 product lines
        for ($i = 1; $i <= 3; $i++) {
            $product = Product::factory()->create(['stock' => 100, 'price' => '10.00']);
            $sale    = Sale::factory()->create([
                'client_id'      => $client->id,
                'sale_date'      => $date,
                'daily_sequence' => $i,
                'total'          => '10.00',
            ]);
            SaleItem::factory()->create([
                'sale_id'    => $sale->id,
                'product_id' => $product->id,
                'service_id' => null,
                'item_name'  => $product->name,
                'quantity'   => 1,
                'unit_price' => '10.00',
                'subtotal'   => '10.00',
            ]);
        }

        // 2 service lines (product_id IS NULL) — service still needs a required_product,
        // but this dashboard test builds SaleItems directly (bypassing SaleService),
        // so no stock is decremented for that product.
        $service = Service::factory()->create();
        for ($i = 4; $i <= 5; $i++) {
            $sale = Sale::factory()->create([
                'client_id'      => $client->id,
                'sale_date'      => $date,
                'daily_sequence' => $i,
                'total'          => '20.00',
            ]);
            SaleItem::factory()->create([
                'sale_id'    => $sale->id,
                'product_id' => null,
                'service_id' => $service->id,
                'item_name'  => $service->name,
                'quantity'   => 1,
                'unit_price' => '20.00',
                'subtotal'   => '20.00',
            ]);
        }

        $response = $this->actingAs($this->user)->getJson('/api/dashboard?period=30d');

        $response->assertStatus(200);
        // Only 3 product entries — service lines excluded
        $this->assertCount(3, $response->json('top_products'));
    }

    // ── §4.19 — top_clients at most 5 ────────────────────────────────────────

    public function test_top_clients_at_most_5(): void
    {
        $date = now()->subDays(5)->toDateString();

        for ($i = 1; $i <= 8; $i++) {
            $client = Client::factory()->create();
            $sale   = Sale::factory()->create([
                'client_id'      => $client->id,
                'sale_date'      => $date,
                'daily_sequence' => 1,
                'total'          => '10.00',
            ]);
            $product = Product::factory()->create(['stock' => 100, 'price' => '10.00']);
            SaleItem::factory()->create([
                'sale_id'    => $sale->id,
                'product_id' => $product->id,
                'service_id' => null,
                'item_name'  => $product->name,
                'quantity'   => 1,
                'unit_price' => '10.00',
                'subtotal'   => '10.00',
            ]);
        }

        $response = $this->actingAs($this->user)->getJson('/api/dashboard?period=30d');

        $response->assertStatus(200);
        $this->assertLessThanOrEqual(5, count($response->json('top_clients')));
    }

    // ── §4.20 — top_clients ordered desc by revenue ──────────────────────────

    public function test_top_clients_ordered_desc_by_revenue(): void
    {
        $date     = now()->subDays(5)->toDateString();
        $revenues = ['500.00', '200.00', '350.00'];

        foreach ($revenues as $idx => $rev) {
            $client  = Client::factory()->create();
            $product = Product::factory()->create(['stock' => 100, 'price' => $rev]);
            $sale    = Sale::factory()->create([
                'client_id'      => $client->id,
                'sale_date'      => $date,
                'daily_sequence' => 1,
                'total'          => $rev,
            ]);
            SaleItem::factory()->create([
                'sale_id'    => $sale->id,
                'product_id' => $product->id,
                'service_id' => null,
                'item_name'  => $product->name,
                'quantity'   => 1,
                'unit_price' => $rev,
                'subtotal'   => $rev,
            ]);
        }

        $response = $this->actingAs($this->user)->getJson('/api/dashboard?period=30d');

        $response->assertStatus(200);
        $clients = $response->json('top_clients');
        $this->assertCount(3, $clients);
        // Order should be [500, 350, 200]
        $this->assertGreaterThanOrEqual((float) $clients[1]['revenue'], (float) $clients[0]['revenue']);
        $this->assertGreaterThanOrEqual((float) $clients[2]['revenue'], (float) $clients[1]['revenue']);
    }

    // ── §4.21 — top_clients survives client soft-delete ──────────────────────

    public function test_top_clients_survives_client_soft_delete(): void
    {
        $client = Client::factory()->create(['name' => 'Deleted Corp']);
        $this->makeSale([
            'client_id'  => $client->id,
            'sale_date'  => now()->subDays(5)->toDateString(),
            'total'      => '99.00',
        ]);

        // Soft-delete the client — sets deleted_at, row remains (RESTRICT FK prevents hard-delete)
        $client->delete();

        $response = $this->actingAs($this->user)->getJson('/api/dashboard?period=30d');

        $response->assertStatus(200);
        // Soft-deleted client still appears in top_clients (withTrashed lookup — ADR-6)
        $entry = collect($response->json('top_clients'))->firstWhere('id', $client->id);
        $this->assertNotNull($entry);
        $this->assertSame('Deleted Corp', $entry['name']);
    }

    // ── §4.22 — period 7d filters window ─────────────────────────────────────

    public function test_period_7d_filters_window(): void
    {
        // Sale inside 7d window
        $this->makeSale(['sale_date' => now()->subDays(3)->toDateString()]);
        // Sale outside 7d window
        $this->makeSale(['sale_date' => now()->subDays(60)->toDateString()]);

        $response = $this->actingAs($this->user)->getJson('/api/dashboard?period=7d');

        $response->assertStatus(200)
                 ->assertJsonPath('total_sales', 1);
    }

    // ── §4.23 — period 30d filters window ────────────────────────────────────

    public function test_period_30d_filters_window(): void
    {
        $client = Client::factory()->create();
        $this->makeSale(['client_id' => $client->id, 'sale_date' => now()->subDays(5)->toDateString(),  'daily_sequence' => 1]);
        $this->makeSale(['client_id' => $client->id, 'sale_date' => now()->subDays(25)->toDateString(), 'daily_sequence' => 2]);
        $this->makeSale(['client_id' => $client->id, 'sale_date' => now()->subDays(60)->toDateString(), 'daily_sequence' => 3]);

        $response = $this->actingAs($this->user)->getJson('/api/dashboard?period=30d');

        $response->assertStatus(200)
                 ->assertJsonPath('total_sales', 2);
    }

    // ── §4.24 — period 90d filters window ────────────────────────────────────

    public function test_period_90d_filters_window(): void
    {
        $client = Client::factory()->create();
        $this->makeSale(['client_id' => $client->id, 'sale_date' => now()->subDays(5)->toDateString(),   'daily_sequence' => 1]);
        $this->makeSale(['client_id' => $client->id, 'sale_date' => now()->subDays(60)->toDateString(),  'daily_sequence' => 2]);
        $this->makeSale(['client_id' => $client->id, 'sale_date' => now()->subDays(100)->toDateString(), 'daily_sequence' => 3]);

        $response = $this->actingAs($this->user)->getJson('/api/dashboard?period=90d');

        $response->assertStatus(200)
                 ->assertJsonPath('total_sales', 2);
    }
}
