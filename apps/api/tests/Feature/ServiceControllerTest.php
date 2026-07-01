<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceControllerTest extends TestCase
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

    public function test_authenticated_user_can_list_services(): void
    {
        Service::factory()->count(3)->create();

        $response = $this->actingAs($this->user)->getJson('/api/services');

        $response->assertStatus(200)
                 ->assertJsonStructure(['data', 'links', 'meta'])
                 ->assertJsonCount(3, 'data');
    }

    public function test_unauthenticated_request_returns_401(): void
    {
        $response = $this->getJson('/api/services');

        $response->assertStatus(401);
    }

    public function test_list_includes_required_product_when_present(): void
    {
        $product = Product::factory()->create();
        Service::factory()->create(['required_product_id' => $product->id]);

        $response = $this->actingAs($this->user)->getJson('/api/services');

        $response->assertStatus(200);

        $service = collect($response->json('data'))->first();
        $this->assertNotNull($service['required_product']);
        $this->assertEquals($product->id, $service['required_product']['id']);
    }

    public function test_list_shows_null_required_product_when_product_is_soft_deleted(): void
    {
        $product = Product::factory()->create();
        $service = Service::factory()->create(['required_product_id' => $product->id]);

        // Soft-delete the product
        $product->delete();

        $response = $this->actingAs($this->user)->getJson('/api/services');

        $response->assertStatus(200);

        // Service must still appear
        $found = collect($response->json('data'))->firstWhere('id', $service->id);
        $this->assertNotNull($found);
        // required_product must be null because the product is trashed
        $this->assertNull($found['required_product']);
    }

    // -----------------------------------------------------------------------
    // Store
    // -----------------------------------------------------------------------

    public function test_authenticated_user_can_create_service_with_product(): void
    {
        $product = Product::factory()->create();

        $response = $this->actingAs($this->user)->postJson('/api/services', [
            'name'                => 'Premium Support',
            'price'               => '99.99',
            'required_product_id' => $product->id,
        ]);

        $response->assertStatus(201)
                 ->assertJsonStructure(['id', 'name', 'price', 'required_product_id', 'required_product'])
                 ->assertJsonPath('required_product.id', $product->id);
    }

    public function test_create_without_required_product_returns_422(): void
    {
        // required_product_id is mandatory — a service must be tied to a product.
        $response = $this->actingAs($this->user)->postJson('/api/services', [
            'name'  => 'Consulting',
            'price' => '200.00',
        ]);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['required_product_id']);
    }

    public function test_create_without_name_returns_422(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/services', [
            'price' => '50.00',
        ]);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['name']);
    }

    public function test_create_with_negative_price_returns_422(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/services', [
            'name'  => 'Service X',
            'price' => -10,
        ]);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['price']);
    }

    public function test_create_with_non_existent_product_fk_returns_422(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/services', [
            'name'                => 'Service X',
            'price'               => '50.00',
            'required_product_id' => 9999,
        ]);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['required_product_id']);
    }

    public function test_create_with_soft_deleted_product_fk_returns_422(): void
    {
        $product = Product::factory()->create();
        $product->delete(); // soft-delete

        $response = $this->actingAs($this->user)->postJson('/api/services', [
            'name'                => 'Service X',
            'price'               => '50.00',
            'required_product_id' => $product->id,
        ]);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['required_product_id']);
    }

    // -----------------------------------------------------------------------
    // Show
    // -----------------------------------------------------------------------

    public function test_authenticated_user_can_show_existing_service(): void
    {
        $service = Service::factory()->create();

        $response = $this->actingAs($this->user)->getJson("/api/services/{$service->id}");

        $response->assertStatus(200)
                 ->assertJsonStructure(['id', 'name', 'price', 'required_product_id', 'required_product'])
                 ->assertJsonFragment(['id' => $service->id]);
    }

    public function test_show_non_existent_service_returns_404(): void
    {
        $response = $this->actingAs($this->user)->getJson('/api/services/9999');

        $response->assertStatus(404);
    }

    // -----------------------------------------------------------------------
    // Update
    // -----------------------------------------------------------------------

    public function test_cannot_update_required_product_id_to_null(): void
    {
        // Detaching the product is no longer allowed — required_product_id is mandatory.
        $product = Product::factory()->create();
        $service = Service::factory()->create(['required_product_id' => $product->id]);

        $response = $this->actingAs($this->user)->patchJson("/api/services/{$service->id}", [
            'required_product_id' => null,
        ]);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['required_product_id']);
    }

    public function test_update_with_soft_deleted_product_fk_returns_422(): void
    {
        $product = Product::factory()->create();
        $service = Service::factory()->create();
        $product->delete(); // soft-delete

        $response = $this->actingAs($this->user)->patchJson("/api/services/{$service->id}", [
            'required_product_id' => $product->id,
        ]);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['required_product_id']);
    }

    // -----------------------------------------------------------------------
    // Destroy
    // -----------------------------------------------------------------------

    public function test_authenticated_user_can_soft_delete_service(): void
    {
        $service = Service::factory()->create();

        $response = $this->actingAs($this->user)->deleteJson("/api/services/{$service->id}");

        $response->assertStatus(204);

        $this->assertSoftDeleted('services', ['id' => $service->id]);

        $this->actingAs($this->user)
             ->getJson('/api/services')
             ->assertJsonMissing(['id' => $service->id]);
    }

    public function test_delete_non_existent_service_returns_404(): void
    {
        $response = $this->actingAs($this->user)->deleteJson('/api/services/9999');

        $response->assertStatus(404);
    }
}
