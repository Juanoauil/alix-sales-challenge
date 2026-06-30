<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClientControllerTest extends TestCase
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

    public function test_authenticated_user_can_list_clients(): void
    {
        Client::factory()->count(3)->create();

        $response = $this->actingAs($this->user)->getJson('/api/clients');

        $response->assertStatus(200)
                 ->assertJsonStructure(['data', 'links', 'meta'])
                 ->assertJsonCount(3, 'data');
    }

    public function test_unauthenticated_request_returns_401(): void
    {
        $response = $this->getJson('/api/clients');

        $response->assertStatus(401);
    }

    // -----------------------------------------------------------------------
    // Store
    // -----------------------------------------------------------------------

    public function test_authenticated_user_can_create_client(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/clients', [
            'name'  => 'Acme Corp',
            'email' => 'acme@example.com',
            'phone' => '+54911111111',
        ]);

        $response->assertStatus(201)
                 ->assertJsonStructure(['id', 'name', 'email', 'phone', 'created_at', 'updated_at'])
                 ->assertJsonFragment(['name' => 'Acme Corp', 'email' => 'acme@example.com']);

        $this->assertDatabaseHas('clients', ['name' => 'Acme Corp', 'deleted_at' => null]);
    }

    public function test_create_without_email_succeeds_email_is_optional(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/clients', [
            'name' => 'No Email Corp',
        ]);

        $response->assertStatus(201)
                 ->assertJsonFragment(['email' => null]);
    }

    public function test_create_without_name_returns_422(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/clients', [
            'email' => 'acme@example.com',
        ]);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['name']);
    }

    public function test_create_with_invalid_email_returns_422(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/clients', [
            'name'  => 'Acme',
            'email' => 'not-an-email',
        ]);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['email']);
    }

    // -----------------------------------------------------------------------
    // Show
    // -----------------------------------------------------------------------

    public function test_authenticated_user_can_show_existing_client(): void
    {
        $client = Client::factory()->create();

        $response = $this->actingAs($this->user)->getJson("/api/clients/{$client->id}");

        $response->assertStatus(200)
                 ->assertJsonStructure(['id', 'name', 'email', 'phone'])
                 ->assertJsonFragment(['id' => $client->id]);
    }

    public function test_show_non_existent_client_returns_404(): void
    {
        $response = $this->actingAs($this->user)->getJson('/api/clients/9999');

        $response->assertStatus(404);
    }

    // -----------------------------------------------------------------------
    // Update
    // -----------------------------------------------------------------------

    public function test_authenticated_user_can_partially_update_client(): void
    {
        $client = Client::factory()->create(['phone' => null]);

        $response = $this->actingAs($this->user)->patchJson("/api/clients/{$client->id}", [
            'phone' => '+54911111111',
        ]);

        $response->assertStatus(200)
                 ->assertJsonFragment(['phone' => '+54911111111', 'name' => $client->name]);
    }

    public function test_unauthenticated_update_returns_401(): void
    {
        $client = Client::factory()->create();

        $response = $this->patchJson("/api/clients/{$client->id}", ['phone' => '+54911111111']);

        $response->assertStatus(401);
    }

    // -----------------------------------------------------------------------
    // Destroy
    // -----------------------------------------------------------------------

    public function test_authenticated_user_can_soft_delete_client(): void
    {
        $client = Client::factory()->create();

        $response = $this->actingAs($this->user)->deleteJson("/api/clients/{$client->id}");

        $response->assertStatus(204);

        // Row still exists but deleted_at is set
        $this->assertSoftDeleted('clients', ['id' => $client->id]);

        // Does not appear in index
        $this->actingAs($this->user)
             ->getJson('/api/clients')
             ->assertJsonMissing(['id' => $client->id]);
    }

    public function test_delete_non_existent_client_returns_404(): void
    {
        $response = $this->actingAs($this->user)->deleteJson('/api/clients/9999');

        $response->assertStatus(404);
    }
}
