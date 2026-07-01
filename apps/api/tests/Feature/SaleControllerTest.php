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
 * SaleControllerTest — covers all 38 spec scenarios from specs/sales.md.
 *
 * Pattern: RefreshDatabase + actingAs in setUp.
 * Business rules tested end-to-end via the HTTP layer (goes through StoreSaleRequest + SaleService).
 */
class SaleControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    // ── §10.1 — Index returns 200 ────────────────────────────────────────────

    public function test_list_returns_200(): void
    {
        $client = Client::factory()->create();
        $product = Product::factory()->create(['stock' => 10, 'price' => '10.00']);

        for ($i = 1; $i <= 3; $i++) {
            $sale = Sale::factory()->create([
                'client_id'      => $client->id,
                'sale_date'      => '2026-06-01',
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

        $response = $this->actingAs($this->user)->getJson('/api/sales');

        $response->assertStatus(200)
                 ->assertJsonStructure(['data', 'links', 'meta']);

        $this->assertGreaterThanOrEqual(3, count($response->json('data')));
    }

    // ── §10.2 — Unauthenticated returns 401 ─────────────────────────────────

    public function test_unauthenticated_returns_401(): void
    {
        $response = $this->getJson('/api/sales');

        $response->assertStatus(401);
    }

    // ── §10.3 — List filtered by client ─────────────────────────────────────

    public function test_list_filtered_by_client(): void
    {
        $clientA  = Client::factory()->create();
        $clientB  = Client::factory()->create();
        $product  = Product::factory()->create(['stock' => 50, 'price' => '5.00']);

        // 3 sales for client A
        for ($i = 1; $i <= 3; $i++) {
            $sale = Sale::factory()->create(['client_id' => $clientA->id, 'sale_date' => '2026-06-0' . $i, 'daily_sequence' => 1, 'total' => '5.00']);
            SaleItem::factory()->create(['sale_id' => $sale->id, 'product_id' => $product->id, 'service_id' => null, 'item_name' => $product->name, 'quantity' => 1, 'unit_price' => '5.00', 'subtotal' => '5.00']);
        }

        // 2 sales for client B
        for ($i = 1; $i <= 2; $i++) {
            $sale = Sale::factory()->create(['client_id' => $clientB->id, 'sale_date' => '2026-06-0' . $i, 'daily_sequence' => 1, 'total' => '5.00']);
            SaleItem::factory()->create(['sale_id' => $sale->id, 'product_id' => $product->id, 'service_id' => null, 'item_name' => $product->name, 'quantity' => 1, 'unit_price' => '5.00', 'subtotal' => '5.00']);
        }

        $response = $this->actingAs($this->user)->getJson('/api/sales?client_id=' . $clientA->id);

        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertCount(3, $data);
        foreach ($data as $sale) {
            $this->assertEquals($clientA->id, $sale['client_id']);
        }
    }

    // ── §10.4 — List filtered by date range ─────────────────────────────────

    public function test_list_filtered_by_date_range(): void
    {
        $client  = Client::factory()->create();
        $product = Product::factory()->create(['stock' => 50, 'price' => '5.00']);

        $dates = ['2026-05-01', '2026-06-15', '2026-07-01'];
        foreach ($dates as $i => $date) {
            $sale = Sale::factory()->create(['client_id' => $client->id, 'sale_date' => $date, 'daily_sequence' => 1, 'total' => '5.00']);
            SaleItem::factory()->create(['sale_id' => $sale->id, 'product_id' => $product->id, 'service_id' => null, 'item_name' => $product->name, 'quantity' => 1, 'unit_price' => '5.00', 'subtotal' => '5.00']);
        }

        $response = $this->actingAs($this->user)->getJson('/api/sales?date_from=2026-06-01&date_to=2026-06-30');

        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertCount(1, $data);
        $this->assertEquals('2026-06-15', $data[0]['sale_date']);
    }

    // ── §10.5 — Show 200 with items ─────────────────────────────────────────

    public function test_show_200_with_items(): void
    {
        $client  = Client::factory()->create();
        $product = Product::factory()->create(['stock' => 10, 'price' => '25.00']);

        $sale = Sale::factory()->create([
            'client_id'      => $client->id,
            'sale_date'      => '2026-06-01',
            'daily_sequence' => 1,
            'total'          => '50.00',
        ]);

        SaleItem::factory()->create(['sale_id' => $sale->id, 'product_id' => $product->id, 'service_id' => null, 'item_name' => 'Widget A', 'quantity' => 1, 'unit_price' => '25.00', 'subtotal' => '25.00']);
        SaleItem::factory()->create(['sale_id' => $sale->id, 'product_id' => $product->id, 'service_id' => null, 'item_name' => 'Widget B', 'quantity' => 1, 'unit_price' => '25.00', 'subtotal' => '25.00']);

        $response = $this->actingAs($this->user)->getJson('/api/sales/' . $sale->id);

        $response->assertStatus(200)
                 ->assertJsonStructure(['id', 'client_id', 'sale_date', 'daily_sequence', 'total', 'items']);

        $items = $response->json('items');
        $this->assertCount(2, $items);
        foreach ($items as $item) {
            $this->assertArrayHasKey('item_name', $item);
            $this->assertArrayHasKey('unit_price', $item);
            $this->assertArrayHasKey('quantity', $item);
            $this->assertArrayHasKey('subtotal', $item);
        }
    }

    // ── §10.6 — Show 404 ────────────────────────────────────────────────────

    public function test_show_404(): void
    {
        $response = $this->actingAs($this->user)->getJson('/api/sales/9999');

        $response->assertStatus(404);
    }

    // ── §10.7 — Create 201 with stock decrement ──────────────────────────────

    public function test_create_201_with_stock_decrement(): void
    {
        $client  = Client::factory()->create();
        $product = Product::factory()->create(['stock' => 5, 'price' => '20.00']);

        $payload = [
            'client_id' => $client->id,
            'sale_date' => '2026-06-01',
            'items'     => [
                ['product_id' => $product->id, 'service_id' => null, 'quantity' => 2],
            ],
        ];

        $response = $this->actingAs($this->user)->postJson('/api/sales', $payload);

        $response->assertStatus(201)
                 ->assertJsonStructure(['id', 'daily_sequence', 'total', 'items']);

        $this->assertEquals(1, $response->json('daily_sequence'));
        $this->assertNotEmpty($response->json('items'));

        // Stock decremented
        $this->assertEquals(3, $product->fresh()->stock);
    }

    // ── §10.8 — Create with service (service consumes stock from its required product) ────

    public function test_create_with_services_201(): void
    {
        $client         = Client::factory()->create();
        $servicesProduct = Product::factory()->create(['stock' => 10, 'price' => '5.00']);
        $service        = Service::factory()->create(['price' => '50.00', 'required_product_id' => $servicesProduct->id]);

        $payload = [
            'client_id' => $client->id,
            'sale_date' => '2026-06-01',
            'items'     => [
                ['product_id' => null, 'service_id' => $service->id, 'quantity' => 1],
            ],
        ];

        $response = $this->actingAs($this->user)->postJson('/api/sales', $payload);

        $response->assertStatus(201);

        $items = $response->json('items');
        $this->assertCount(1, $items);
        $this->assertNull($items[0]['product_id']);
        $this->assertEquals($service->id, $items[0]['service_id']);
        $this->assertEquals($service->name, $items[0]['item_name']);
        // Selling the service consumed 1 unit from its required product.
        $this->assertEquals(9, $servicesProduct->fresh()->stock);
    }

    // ── §10.9 — Create mixed product + service ───────────────────────────────

    public function test_create_mixed_201(): void
    {
        $client          = Client::factory()->create();
        $product         = Product::factory()->create(['stock' => 10, 'price' => '15.00']);
        $servicesProduct = Product::factory()->create(['stock' => 10, 'price' => '5.00']);
        $service         = Service::factory()->create(['price' => '30.00', 'required_product_id' => $servicesProduct->id]);

        $payload = [
            'client_id' => $client->id,
            'sale_date' => '2026-06-01',
            'items'     => [
                ['product_id' => $product->id, 'service_id' => null, 'quantity' => 1],
                ['product_id' => null, 'service_id' => $service->id, 'quantity' => 2],
            ],
        ];

        $response = $this->actingAs($this->user)->postJson('/api/sales', $payload);

        $response->assertStatus(201);

        $items = $response->json('items');
        $this->assertCount(2, $items);

        $productLine = collect($items)->firstWhere('product_id', $product->id);
        $serviceLine = collect($items)->firstWhere('service_id', $service->id);

        $this->assertNotNull($productLine);
        $this->assertNotNull($serviceLine);
    }

    // ── §10.10 — Missing client_id → 422 ────────────────────────────────────

    public function test_missing_client_422(): void
    {
        $product = Product::factory()->create(['stock' => 5, 'price' => '10.00']);

        $payload = [
            'sale_date' => '2026-06-01',
            'items'     => [['product_id' => $product->id, 'service_id' => null, 'quantity' => 1]],
        ];

        $response = $this->actingAs($this->user)->postJson('/api/sales', $payload);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['client_id']);
    }

    // ── §10.11 — Soft-deleted client → 422 ──────────────────────────────────

    public function test_soft_deleted_client_422(): void
    {
        $client  = Client::factory()->create();
        $product = Product::factory()->create(['stock' => 5, 'price' => '10.00']);
        $client->delete(); // soft-delete

        $payload = [
            'client_id' => $client->id,
            'sale_date' => '2026-06-01',
            'items'     => [['product_id' => $product->id, 'service_id' => null, 'quantity' => 1]],
        ];

        $response = $this->actingAs($this->user)->postJson('/api/sales', $payload);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['client_id']);

        $this->assertEquals(0, Sale::count());
    }

    // ── §10.12 — Empty items → 422 ──────────────────────────────────────────

    public function test_missing_items_422(): void
    {
        $client = Client::factory()->create();

        $payload = [
            'client_id' => $client->id,
            'sale_date' => '2026-06-01',
            'items'     => [],
        ];

        $response = $this->actingAs($this->user)->postJson('/api/sales', $payload);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['items']);
    }

    // ── §10.13 — Line without product_id or service_id → 422 ────────────────

    public function test_line_item_without_product_or_service_422(): void
    {
        $client = Client::factory()->create();

        $payload = [
            'client_id' => $client->id,
            'sale_date' => '2026-06-01',
            'items'     => [['quantity' => 1]],
        ];

        $response = $this->actingAs($this->user)->postJson('/api/sales', $payload);

        $response->assertStatus(422);
    }

    // ── §10.14 — Insufficient stock → 422 ───────────────────────────────────

    public function test_stock_insufficient_422(): void
    {
        $client  = Client::factory()->create();
        $product = Product::factory()->create(['stock' => 1, 'price' => '10.00']);

        $payload = [
            'client_id' => $client->id,
            'sale_date' => '2026-06-01',
            'items'     => [['product_id' => $product->id, 'service_id' => null, 'quantity' => 5]],
        ];

        $response = $this->actingAs($this->user)->postJson('/api/sales', $payload);

        $response->assertStatus(422);
        $this->assertStringContainsString('stock', strtolower($response->json('message')));

        // Stock unchanged
        $this->assertEquals(1, $product->fresh()->stock);
    }

    // ── §10.15 — Atomic rollback on stock failure ────────────────────────────

    public function test_atomic_rollback_no_stock_change_on_failure(): void
    {
        $client   = Client::factory()->create();
        $productA = Product::factory()->create(['stock' => 10, 'price' => '10.00']);
        $productB = Product::factory()->create(['stock' => 1, 'price' => '20.00']);

        $payload = [
            'client_id' => $client->id,
            'sale_date' => '2026-06-01',
            'items'     => [
                ['product_id' => $productA->id, 'service_id' => null, 'quantity' => 1],
                ['product_id' => $productB->id, 'service_id' => null, 'quantity' => 5], // insufficient
            ],
        ];

        $response = $this->actingAs($this->user)->postJson('/api/sales', $payload);

        $response->assertStatus(422);
        $this->assertEquals(0, Sale::count());
        $this->assertEquals(0, SaleItem::count());
        $this->assertEquals(10, $productA->fresh()->stock);
        $this->assertEquals(1, $productB->fresh()->stock);
    }

    // ── §10.16 — 3-clients-per-day cap exceeded → 422 ───────────────────────

    public function test_3_clients_exceeded_422(): void
    {
        $product  = Product::factory()->create(['stock' => 100, 'price' => '10.00']);
        $saleDate = '2026-06-01';

        // Create 3 sales from 3 different clients for the same product on the same date
        for ($i = 0; $i < 3; $i++) {
            $c    = Client::factory()->create();
            $sale = Sale::factory()->create(['client_id' => $c->id, 'sale_date' => $saleDate, 'daily_sequence' => 1, 'total' => '10.00']);
            SaleItem::factory()->create(['sale_id' => $sale->id, 'product_id' => $product->id, 'service_id' => null, 'item_name' => $product->name, 'quantity' => 1, 'unit_price' => '10.00', 'subtotal' => '10.00']);
        }

        // 4th distinct client attempts same product
        $client4 = Client::factory()->create();

        $payload = [
            'client_id' => $client4->id,
            'sale_date' => $saleDate,
            'items'     => [['product_id' => $product->id, 'service_id' => null, 'quantity' => 1]],
        ];

        $response = $this->actingAs($this->user)->postJson('/api/sales', $payload);

        $response->assertStatus(422);
        $this->assertStringContainsString('3', $response->json('message'));

        // Stock unchanged from our direct inserts above
        $this->assertEquals(100, $product->fresh()->stock);
    }

    // ── same-client / same-product / same-day cap (3 max) ────────────────────

    public function test_same_client_4th_purchase_of_same_product_returns_422(): void
    {
        $client   = Client::factory()->create();
        $product  = Product::factory()->create(['stock' => 100, 'price' => '10.00']);
        $saleDate = '2026-06-01';

        // 3 previous sales from THIS SAME client for the same product on the same day.
        for ($i = 1; $i <= 3; $i++) {
            $sale = Sale::factory()->create([
                'client_id'      => $client->id,
                'sale_date'      => $saleDate,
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

        // 4th purchase attempt from same client, same product, same day → 422
        $payload = [
            'client_id' => $client->id,
            'sale_date' => $saleDate,
            'items'     => [['product_id' => $product->id, 'service_id' => null, 'quantity' => 1]],
        ];

        $response = $this->actingAs($this->user)->postJson('/api/sales', $payload);

        $response->assertStatus(422);
        $this->assertStringContainsString('3 times today', $response->json('message'));
        $this->assertEquals(100, $product->fresh()->stock); // no decrement
    }

    public function test_same_client_3_purchases_of_same_product_still_allowed(): void
    {
        $client   = Client::factory()->create();
        $product  = Product::factory()->create(['stock' => 100, 'price' => '10.00']);
        $saleDate = '2026-06-01';

        // Prior 2 sales of the same product for the same client — a 3rd one is fine.
        for ($i = 1; $i <= 2; $i++) {
            $sale = Sale::factory()->create([
                'client_id'      => $client->id,
                'sale_date'      => $saleDate,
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

        $payload = [
            'client_id' => $client->id,
            'sale_date' => $saleDate,
            'items'     => [['product_id' => $product->id, 'service_id' => null, 'quantity' => 1]],
        ];

        $response = $this->actingAs($this->user)->postJson('/api/sales', $payload);

        $response->assertStatus(201);
    }

    public function test_same_client_cap_counts_service_lines_via_required_product(): void
    {
        // Buying a service that requires product P counts against the same
        // "3 purchases of P per client per day" cap as buying P directly.
        $client   = Client::factory()->create();
        $product  = Product::factory()->create(['stock' => 100, 'price' => '10.00']);
        $service  = Service::factory()->create(['price' => '20.00', 'required_product_id' => $product->id]);
        $saleDate = '2026-06-01';

        // 3 prior sales via the service (each pulls stock from `product`).
        for ($i = 1; $i <= 3; $i++) {
            $sale = Sale::factory()->create([
                'client_id'      => $client->id,
                'sale_date'      => $saleDate,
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

        // 4th attempt — buying the product DIRECTLY should still be rejected.
        $payload = [
            'client_id' => $client->id,
            'sale_date' => $saleDate,
            'items'     => [['product_id' => $product->id, 'service_id' => null, 'quantity' => 1]],
        ];

        $response = $this->actingAs($this->user)->postJson('/api/sales', $payload);

        $response->assertStatus(422);
        $this->assertStringContainsString('3 times today', $response->json('message'));
    }

    // ── §10.17 — Service required product unavailable → 422 ─────────────────

    public function test_service_required_product_unavailable_422(): void
    {
        $client  = Client::factory()->create();
        $product = Product::factory()->create(['stock' => 0, 'price' => '10.00']); // out of stock
        $service = Service::factory()->create(['price' => '50.00', 'required_product_id' => $product->id]);

        $payload = [
            'client_id' => $client->id,
            'sale_date' => '2026-06-01',
            'items'     => [['product_id' => null, 'service_id' => $service->id, 'quantity' => 1]],
        ];

        $response = $this->actingAs($this->user)->postJson('/api/sales', $payload);

        $response->assertStatus(422);
        $this->assertStringContainsString('stock', strtolower($response->json('message')));
    }

    // ── §10.18 — daily_sequence = 1 on first sale ───────────────────────────

    public function test_daily_sequence_assigned_1(): void
    {
        $client  = Client::factory()->create();
        $product = Product::factory()->create(['stock' => 10, 'price' => '10.00']);

        $payload = [
            'client_id' => $client->id,
            'sale_date' => '2026-06-01',
            'items'     => [['product_id' => $product->id, 'service_id' => null, 'quantity' => 1]],
        ];

        $response = $this->actingAs($this->user)->postJson('/api/sales', $payload);

        $response->assertStatus(201);
        $this->assertEquals(1, $response->json('daily_sequence'));
    }

    // ── §10.19 — daily_sequence = 2 on second same-client same-day ──────────

    public function test_daily_sequence_assigned_2(): void
    {
        $client  = Client::factory()->create();
        $product = Product::factory()->create(['stock' => 10, 'price' => '10.00']);

        // First sale
        Sale::factory()->create([
            'client_id'      => $client->id,
            'sale_date'      => '2026-06-01',
            'daily_sequence' => 1,
            'total'          => '10.00',
        ]);

        $payload = [
            'client_id' => $client->id,
            'sale_date' => '2026-06-01',
            'items'     => [['product_id' => $product->id, 'service_id' => null, 'quantity' => 1]],
        ];

        $response = $this->actingAs($this->user)->postJson('/api/sales', $payload);

        $response->assertStatus(201);
        $this->assertEquals(2, $response->json('daily_sequence'));
    }

    // ── §10.20 — daily_sequence resets per day ───────────────────────────────

    public function test_daily_sequence_resets_per_day(): void
    {
        $client  = Client::factory()->create();
        $product = Product::factory()->create(['stock' => 10, 'price' => '10.00']);

        // 3 sales on date A
        for ($i = 1; $i <= 3; $i++) {
            Sale::factory()->create([
                'client_id'      => $client->id,
                'sale_date'      => '2026-06-01',
                'daily_sequence' => $i,
                'total'          => '10.00',
            ]);
        }

        // New sale on date B
        $payload = [
            'client_id' => $client->id,
            'sale_date' => '2026-06-02',
            'items'     => [['product_id' => $product->id, 'service_id' => null, 'quantity' => 1]],
        ];

        $response = $this->actingAs($this->user)->postJson('/api/sales', $payload);

        $response->assertStatus(201);
        $this->assertEquals(1, $response->json('daily_sequence'));
    }

    // ── §10.21 — Snapshot survives product rename ────────────────────────────

    public function test_snapshot_survives_product_rename(): void
    {
        $client  = Client::factory()->create();
        $product = Product::factory()->create(['name' => 'Widget A', 'price' => '50.00', 'stock' => 10]);

        $payload = [
            'client_id' => $client->id,
            'sale_date' => '2026-06-01',
            'items'     => [['product_id' => $product->id, 'service_id' => null, 'quantity' => 1]],
        ];

        $createResponse = $this->actingAs($this->user)->postJson('/api/sales', $payload);
        $saleId = $createResponse->json('id');

        // Rename product
        $product->update(['name' => 'Widget B']);

        $response = $this->actingAs($this->user)->getJson('/api/sales/' . $saleId);

        $response->assertStatus(200);
        $this->assertEquals('Widget A', $response->json('items.0.item_name'));
        $this->assertEquals('50.00', $response->json('items.0.unit_price'));
    }

    // ── §10.22 — Snapshot survives product soft-delete ──────────────────────

    public function test_snapshot_survives_product_soft_delete(): void
    {
        $client  = Client::factory()->create();
        $product = Product::factory()->create(['name' => 'Gadget X', 'price' => '75.00', 'stock' => 10]);

        $payload = [
            'client_id' => $client->id,
            'sale_date' => '2026-06-01',
            'items'     => [['product_id' => $product->id, 'service_id' => null, 'quantity' => 2]],
        ];

        $createResponse = $this->actingAs($this->user)->postJson('/api/sales', $payload);
        $saleId = $createResponse->json('id');

        // Soft-delete the product via the API
        $this->actingAs($this->user)->deleteJson('/api/products/' . $product->id);

        $response = $this->actingAs($this->user)->getJson('/api/sales/' . $saleId);

        $response->assertStatus(200);
        $this->assertEquals('Gadget X', $response->json('items.0.item_name'));
        $this->assertEquals('75.00', $response->json('items.0.unit_price'));
        $this->assertEquals('150.00', $response->json('items.0.subtotal'));

        // FK still points to the trashed product (Laravel soft-delete does NOT trigger ON DELETE SET NULL)
        $saleItem = SaleItem::where('sale_id', $saleId)->first();
        $this->assertEquals($product->id, $saleItem->product_id);
    }

    // ── §10.23 — Sale survives client soft-delete ────────────────────────────

    public function test_sale_survives_client_soft_delete(): void
    {
        $client  = Client::factory()->create(['name' => 'Juan Pérez']);
        $product = Product::factory()->create(['stock' => 10, 'price' => '10.00']);

        $payload = [
            'client_id' => $client->id,
            'sale_date' => '2026-06-01',
            'items'     => [['product_id' => $product->id, 'service_id' => null, 'quantity' => 1]],
        ];

        $createResponse = $this->actingAs($this->user)->postJson('/api/sales', $payload);
        $saleId = $createResponse->json('id');

        // Soft-delete the client via the API
        $this->actingAs($this->user)->deleteJson('/api/clients/' . $client->id);

        $response = $this->actingAs($this->user)->getJson('/api/sales/' . $saleId);

        $response->assertStatus(200);
        $this->assertEquals('Juan Pérez', $response->json('client.name'));
    }

    // ── §10.24 — Unit price snapshotted at sale time ─────────────────────────

    public function test_unit_price_snapshotted(): void
    {
        $client  = Client::factory()->create();
        $product = Product::factory()->create(['price' => '99.00', 'stock' => 10]);

        $payload = [
            'client_id' => $client->id,
            'sale_date' => '2026-06-01',
            'items'     => [['product_id' => $product->id, 'service_id' => null, 'quantity' => 1]],
        ];

        $createResponse = $this->actingAs($this->user)->postJson('/api/sales', $payload);
        $saleId = $createResponse->json('id');

        // Update price to 150.00
        $this->actingAs($this->user)->patchJson('/api/products/' . $product->id, ['price' => '150.00']);

        $response = $this->actingAs($this->user)->getJson('/api/sales/' . $saleId);

        $response->assertStatus(200);
        $this->assertEquals('99.00', $response->json('items.0.unit_price'));
    }

    // ── §10.25 — Full suite run ──────────────────────────────────────────────
    // (No additional test needed — run `php artisan test --filter=SaleControllerTest`)
}
