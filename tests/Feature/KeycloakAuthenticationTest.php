<?php

namespace Tests\Feature;

use Tests\TestCase;
use App\Models\User\User;
use Illuminate\Support\Facades\Auth;

class KeycloakAuthenticationTest extends TestCase {

    public function test_protected_route_access() {
        // Create a user instance to simulate an authenticated user
        $user = User::factory()->create();

        // Now, when we act as this user, the Keycloak guard is mocked
        $this->actingAs($user, 'api')
             ->get('/api/v8/location/find?Id=2420')
             ->assertStatus(200);  // Replace with expected status
    }
}
