<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiAuthTest extends TestCase
{
    public function test_api_login_validation_returns_standard_envelope(): void
    {
        $response = $this->postJson('/api/v1/login', []);

        $response->assertStatus(422);
        $response->assertJson([
            'success' => false,
            'message' => 'Validation failed',
        ]);
        $response->assertJsonStructure(['success', 'message', 'data']);
        $json = $response->json();
        $this->assertIsArray($json['data']['errors'] ?? null);
    }

    public function test_api_logout_all_requires_authentication(): void
    {
        $response = $this->postJson('/api/v1/logout-all');

        $response->assertStatus(401);
    }
}
