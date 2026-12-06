<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_logout_requires_a_valid_access_token(): void
    {
        $this->postJson('/api/v1/logout')->assertUnauthorized();
        $this->withToken('invalid-token')->postJson('/api/v1/logout')->assertUnauthorized();
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = User::factory()->create();
        $currentToken = $user->createToken('current')->plainTextToken;
        $otherToken = $user->createToken('other')->plainTextToken;

        $this->withToken($currentToken)
            ->postJson('/api/v1/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Logout successful.');

        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertDatabaseHas('personal_access_tokens', [
            'name' => 'other',
            'token' => hash('sha256', explode('|', $otherToken, 2)[1]),
        ]);
        $this->assertDatabaseMissing('personal_access_tokens', [
            'name' => 'current',
            'token' => hash('sha256', explode('|', $currentToken, 2)[1]),
        ]);
    }
}
