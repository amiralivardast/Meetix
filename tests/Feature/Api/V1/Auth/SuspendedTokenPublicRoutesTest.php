<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Category;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class SuspendedTokenPublicRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_can_still_call_all_optional_auth_public_routes(): void
    {
        $routes = [
            ['/api/v1/events', 200],
            ['/api/v1/events/missing-event', 404],
            ['/api/v1/categories', 200],
            ['/api/v1/categories/missing-category', 404],
            ['/api/v1/events/missing-event/ticket-types', 404],
            ['/api/v1/ticket-types/01arz3ndektsv4rrffq69g5fav', 404],
        ];

        foreach ($routes as [$route, $expectedStatus]) {
            $this->getJson($route)->assertStatus($expectedStatus);
        }
    }

    public function test_suspended_admin_tokens_are_rejected_on_every_optional_auth_public_route(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::SUSPENDED,
        ]);
        $organizer = User::factory()->create(['role' => UserRole::ORGANIZER]);
        $category = Category::create([
            'name' => 'Suspended visibility category',
            'slug' => 'suspended-visibility-category',
            'is_active' => false,
        ]);
        $event = Event::create([
            'organizer_id' => $organizer->id,
            'category_id' => $category->id,
            'title' => 'Suspended visibility event',
            'slug' => 'suspended-visibility-event',
            'description' => 'Event used to verify suspended token access.',
            'location' => 'Main Hall',
            'start_at' => now()->addDays(10),
            'end_at' => now()->addDays(10)->addHour(),
            'status' => EventStatus::PENDING,
        ]);
        $ticketType = $event->ticketTypes()->create([
            'name' => 'Hidden ticket',
            'description' => 'Inactive ticket type.',
            'price' => 1000,
            'capacity' => 20,
            'sales_start_at' => now()->subHour(),
            'sales_end_at' => now()->addDays(9),
            'is_active' => false,
        ]);

        $routes = [
            '/api/v1/events',
            "/api/v1/events/{$event->slug}",
            '/api/v1/categories',
            "/api/v1/categories/{$category->slug}",
            "/api/v1/events/{$event->slug}/ticket-types",
            "/api/v1/ticket-types/{$ticketType->ulid}",
        ];

        foreach ($routes as $index => $route) {
            $createdToken = $admin->createToken("suspended-public-route-{$index}");
            Auth::forgetGuards();

            $this->withToken($createdToken->plainTextToken)
                ->getJson($route)
                ->assertForbidden()
                ->assertJsonPath(
                    'message',
                    'You do not have permission to access this resource.'
                );

            $this->assertDatabaseMissing('personal_access_tokens', [
                'id' => $createdToken->accessToken->id,
            ]);
        }
    }

    public function test_active_admin_token_keeps_its_optional_auth_visibility_on_public_routes(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $organizer = User::factory()->create(['role' => UserRole::ORGANIZER]);
        $category = Category::create([
            'name' => 'Inactive category',
            'slug' => 'inactive-category-token-test',
            'is_active' => false,
        ]);
        $event = Event::create([
            'organizer_id' => $organizer->id,
            'category_id' => $category->id,
            'title' => 'Pending event',
            'slug' => 'pending-event-token-test',
            'description' => 'Event used to verify active token visibility.',
            'location' => 'Main Hall',
            'start_at' => now()->addDays(10),
            'end_at' => now()->addDays(10)->addHour(),
            'status' => EventStatus::PENDING,
        ]);
        $ticketType = $event->ticketTypes()->create([
            'name' => 'Inactive ticket',
            'description' => 'Inactive ticket type.',
            'price' => 1000,
            'capacity' => 20,
            'sales_start_at' => now()->subHour(),
            'sales_end_at' => now()->addDays(9),
            'is_active' => false,
        ]);
        $token = $admin->createToken('active-public-route')->plainTextToken;

        foreach ([
            '/api/v1/events',
            "/api/v1/events/{$event->slug}",
            '/api/v1/categories',
            "/api/v1/categories/{$category->slug}",
            "/api/v1/events/{$event->slug}/ticket-types",
            "/api/v1/ticket-types/{$ticketType->ulid}",
        ] as $route) {
            Auth::forgetGuards();

            $this->withToken($token)
                ->getJson($route)
                ->assertOk();
        }
    }
}
