<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MeTest extends TestCase
{
    use RefreshDatabase;

    public function test_me_requires_authentication(): void
    {
        $this->getJson('/api/v1/me')
            ->assertUnauthorized();
    }

    public function test_me_rejects_an_invalid_token(): void
    {
        $this->withToken('not-a-valid-token')
            ->getJson('/api/v1/me')
            ->assertUnauthorized();
    }

    public function test_me_rejects_a_revoked_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('revoked')->plainTextToken;
        $user->tokens()->delete();

        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertUnauthorized();
    }

    public static function accountRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
            'admin' => [UserRole::ADMIN],
        ];
    }

    #[DataProvider('accountRoles')]
    public function test_me_returns_the_authenticated_users_public_profile(UserRole $role): void
    {
        $user = User::factory()->create([
            'name' => 'Private Profile Test',
            'email' => 'profile@example.test',
            'role' => $role,
        ]);
        $token = $user->createToken('profile')->plainTextToken;

        $response = $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.name', 'Private Profile Test')
            ->assertJsonPath('data.email', 'profile@example.test')
            ->assertJsonPath('data.email_verified', true)
            ->assertJsonPath('data.phone', null)
            ->assertJsonPath('data.phone_verified', false)
            ->assertJsonPath('data.avatar_url', null)
            ->assertJsonPath('data.role', $role->value)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.created_at', $user->created_at->toISOString());

        $profile = $response->json('data');
        $this->assertSame(
            [
                'id',
                'name',
                'email',
                'email_verified',
                'email_verified_at',
                'phone',
                'phone_verified',
                'phone_verified_at',
                'avatar_url',
                'role',
                'status',
                'created_at',
            ],
            array_keys($profile)
        );
        $this->assertArrayNotHasKey('password', $profile);
        $this->assertArrayNotHasKey('remember_token', $profile);
    }

    public function test_me_uses_the_user_from_the_presented_token(): void
    {
        User::factory()->create([
            'name' => 'First User',
            'email' => 'first@example.test',
        ]);
        $tokenOwner = User::factory()->create([
            'name' => 'Token Owner',
            'email' => 'owner@example.test',
        ]);
        $token = $tokenOwner->createToken('owner')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.id', $tokenOwner->id)
            ->assertJsonPath('data.email', 'owner@example.test');
    }

    public function test_me_rejects_an_expired_token(): void
    {
        $this->travelTo(now()->startOfSecond());
        $user = User::factory()->create();
        $token = $user->createToken(
            'expiring',
            ['*'],
            now()->addMinutes(5)
        )->plainTextToken;

        $this->travel(6)->minutes();

        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertUnauthorized();
    }

    public function test_me_does_not_return_profile_for_a_suspended_user(): void
    {
        $user = User::factory()->create([
            'status' => UserStatus::SUSPENDED,
        ]);
        $token = $user->createToken('suspended-user')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/me')
            ->assertForbidden()
            ->assertJsonPath(
                'message',
                'You do not have permission to access this resource.'
            )
            ->assertJsonMissingPath('data');
    }

    public function test_suspending_a_user_revokes_their_token_on_any_protected_route(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('active-before-suspension')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/organizer-requests')
            ->assertOk();

        $user->forceFill(['status' => UserStatus::SUSPENDED])->save();

        $this->withToken($token)
            ->getJson('/api/v1/organizer-requests')
            ->assertForbidden()
            ->assertJsonPath(
                'message',
                'You do not have permission to access this resource.'
            );

        $this->assertDatabaseCount('personal_access_tokens', 0);

        $user->forceFill(['status' => UserStatus::ACTIVE])->save();
        Auth::forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v1/organizer-requests')
            ->assertUnauthorized();
    }
}
