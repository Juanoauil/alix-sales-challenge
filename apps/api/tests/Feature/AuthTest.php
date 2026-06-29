<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    /**
     * Send Origin header with every request so EnsureFrontendRequestsAreStateful
     * activates session middleware (needed for session()->regenerate/invalidate).
     *
     * @var array<string, string>
     */
    protected $defaultHeaders = ['Origin' => 'http://localhost'];

    protected function setUp(): void
    {
        parent::setUp();

        // Remove CSRF middleware from Sanctum's frontend pipeline for tests.
        // The CSRF contract is verified via §9 curl validation (manual + browser flow).
        // ValidateCsrfToken's own runningUnitTests() check should handle this, but
        // Sanctum's sub-pipeline registers it via config, so we null it out here.
        config(['sanctum.middleware.validate_csrf_token' => null]);

        $this->user = User::factory()->create([
            'name' => 'Alix Admin',
            'email' => 'admin@alix.com',
            'password' => Hash::make('password'),
        ]);
    }

    public function test_user_can_login_with_valid_credentials(): void
    {
        $this->withoutExceptionHandling();
        $response = $this->postJson('/api/login', [
            'email' => 'admin@alix.com',
            'password' => 'password',
        ]);

        $response->assertOk()
                 ->assertJsonStructure(['id', 'name', 'email'])
                 ->assertJsonMissing(['password'])
                 ->assertJsonMissing(['remember_token']);
    }

    public function test_login_fails_with_invalid_credentials(): void
    {
        $response = $this->postJson('/api/login', [
            'email' => 'admin@alix.com',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['email']);
    }

    public function test_login_validates_email_field(): void
    {
        $response = $this->postJson('/api/login', [
            'password' => 'password',
        ]);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['email']);
    }

    public function test_login_validates_invalid_email_format(): void
    {
        $response = $this->postJson('/api/login', [
            'email' => 'not-an-email',
            'password' => 'password',
        ]);

        $response->assertStatus(422)
                 ->assertJsonValidationErrors(['email']);
    }

    public function test_authenticated_user_can_get_own_data(): void
    {
        $response = $this->actingAs($this->user)->getJson('/api/user');

        $response->assertOk()
                 ->assertJson([
                     'id' => $this->user->id,
                     'email' => 'admin@alix.com',
                 ])
                 ->assertJsonMissing(['password'])
                 ->assertJsonMissing(['remember_token']);
    }

    public function test_unauthenticated_request_to_protected_route_returns_401_json(): void
    {
        $response = $this->getJson('/api/user');

        $response->assertStatus(401);
    }

    public function test_user_can_logout(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/logout');

        $response->assertNoContent();
    }
}
