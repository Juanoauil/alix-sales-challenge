<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductControllerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    // -----------------------------------------------------------------------
    // Index
    // -----------------------------------------------------------------------

    public function test_authenticated_user_can_list_products(): void
    {
        Product::factory()->count(3)->create();

        $response = $this->actingAs($this->user)->getJson('/api/products');

        $response->assertStatus(200)
                 ->assertJsonStructure(['data', 'links', 'meta'])
                 ->assertJsonCount(3, 'data');
    }

    public function test_unauthenticated_request_returns_401(): void
    {
        $response = $this->getJson('/api/products');

        $response->assertStatus(401);
    }

    // -----------------------------------------------------------------------
    // Store
    // -----------------------------------------------------------------------

    public function test_authenticated_user_can_create_product(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/products', [
            'name'  => 'Widget A',
            'price' => '19.99',
            'stock' => 50,
        ]);

        $response->assertStatus(201)
                 ->assertJsonStructure(['id', 'name', 'price', 'stock', 'created_at', 'updated_at'])
                 ->assertJsonFragment(['name' => 'Widget A', 'stock' => 50]);

        $this->assertDatabaseHas('products', ['name' => 'Widget A', 'deleted_at' => null]);
    }

    public function test_create_with_stock_zero_succeeds(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/products', [
            'name'  => 'Out-of-stock Item',
            'price' => '5.00',
            'stock' => 0,
        ]);

        $response->assertStatus(201)
                 ->assertJsonFragment(['stock' => 0]);
    }

    public function test_create_without_name_returns_422(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/products', [
            'price' => '9.99',
            'stock' => 10,
        ]);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['name']);
    }

    public function test_create_with_negative_price_returns_422(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/products', [
            'name'  => 'Widget',
            'price' => -1,
            'stock' => 0,
        ]);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['price']);
    }

    public function test_create_with_negative_stock_returns_422(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/products', [
            'name'  => 'Widget',
            'price' => '5.00',
            'stock' => -1,
        ]);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['stock']);
    }

    // -----------------------------------------------------------------------
    // Show
    // -----------------------------------------------------------------------

    public function test_authenticated_user_can_show_existing_product(): void
    {
        $product = Product::factory()->create();

        $response = $this->actingAs($this->user)->getJson("/api/products/{$product->id}");

        $response->assertStatus(200)
                 ->assertJsonStructure(['id', 'name', 'description', 'price', 'stock'])
                 ->assertJsonFragment(['id' => $product->id]);
    }

    public function test_show_non_existent_product_returns_404(): void
    {
        $response = $this->actingAs($this->user)->getJson('/api/products/9999');

        $response->assertStatus(404);
    }

    // -----------------------------------------------------------------------
    // Update
    // -----------------------------------------------------------------------

    public function test_authenticated_user_can_partially_update_product(): void
    {
        $product = Product::factory()->create(['stock' => 10]);

        $response = $this->actingAs($this->user)->patchJson("/api/products/{$product->id}", [
            'stock' => 99,
        ]);

        $response->assertStatus(200)
                 ->assertJsonFragment(['stock' => 99, 'name' => $product->name]);
    }

    public function test_update_with_non_integer_stock_returns_422(): void
    {
        $product = Product::factory()->create();

        $response = $this->actingAs($this->user)->patchJson("/api/products/{$product->id}", [
            'stock' => 'lots',
        ]);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['stock']);
    }

    // -----------------------------------------------------------------------
    // Destroy
    // -----------------------------------------------------------------------

    public function test_authenticated_user_can_soft_delete_product(): void
    {
        $product = Product::factory()->create();

        $response = $this->actingAs($this->user)->deleteJson("/api/products/{$product->id}");

        $response->assertStatus(204);

        $this->assertSoftDeleted('products', ['id' => $product->id]);

        $this->actingAs($this->user)
             ->getJson('/api/products')
             ->assertJsonMissing(['id' => $product->id]);
    }

    public function test_delete_non_existent_product_returns_404(): void
    {
        $response = $this->actingAs($this->user)->deleteJson('/api/products/9999');

        $response->assertStatus(404);
    }
}
