<?php

namespace Tests\Feature\Api\V1\Category;

use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class StoreCategoryTest extends CategoryTestCase
{
    public function test_admin_can_create_category_and_server_generates_slug(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);
        $this->actingAs($admin);

        $response = $this->postJson('/api/v1/categories', [
            'name' => 'Live Music',
            'description' => 'Music events and performances.',
            'is_active' => true,
            'slug' => 'attacker-controlled-slug',
        ])
            ->assertCreated()
            ->assertJsonPath('data.attributes.name', 'Live Music')
            ->assertJsonPath('data.attributes.slug', 'live-music')
            ->assertJsonPath('data.attributes.description', 'Music events and performances.')
            ->assertJsonPath('data.attributes.is_active', true);

        $this->assertDatabaseHas('categories', [
            'id' => $response->json('data.id'),
            'name' => 'Live Music',
            'slug' => 'live-music',
            'is_active' => true,
        ]);
        $this->assertDatabaseCount('categories', 1);
    }

    public function test_admin_can_create_inactive_category_and_description_is_optional(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->postJson('/api/v1/categories', [
            'name' => 'Archived Topic',
            'is_active' => false,
        ])
            ->assertCreated()
            ->assertJsonPath('data.attributes.description', null)
            ->assertJsonPath('data.attributes.is_active', false);

        $this->assertDatabaseHas('categories', [
            'name' => 'Archived Topic',
            'is_active' => false,
        ]);
    }

    public function test_store_requires_authentication(): void
    {
        $this->postJson('/api/v1/categories', $this->validPayload())->assertUnauthorized();
        $this->assertDatabaseCount('categories', 0);
    }

    public static function nonAdminRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_roles_cannot_create_category(UserRole $role): void
    {
        $this->actingAs($this->makeUser($role));

        $this->postJson('/api/v1/categories', $this->validPayload())
            ->assertForbidden()
            ->assertJsonPath('errors.0.message', 'Only administrators can create categories.');

        $this->assertDatabaseCount('categories', 0);
    }

    public function test_non_admin_gets_authorization_message_before_store_validation(): void
    {
        $this->actingAs($this->makeUser(UserRole::CUSTOMER));

        $this->postJson('/api/v1/categories', [])
            ->assertForbidden()
            ->assertJsonPath('errors.0.message', 'Only administrators can create categories.');

        $this->assertDatabaseCount('categories', 0);
    }

    public static function invalidNames(): array
    {
        return [
            'missing' => [null, 'The name field is required.'],
            'not a string' => [123, 'The name field must be a string.'],
            'too short' => ['A', 'The name field must be at least 2 characters.'],
            'too long' => [str_repeat('a', 256), 'The name field must not be greater than 255 characters.'],
        ];
    }

    #[DataProvider('invalidNames')]
    public function test_invalid_name_is_rejected_with_message_and_without_creating_category(
        mixed $name,
        string $message
    ): void {
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->postJson('/api/v1/categories', array_replace($this->validPayload(), [
            'name' => $name,
        ]))
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.details.fields.name.0', $message);

        $this->assertDatabaseCount('categories', 0);
    }

    public static function invalidOptionalFields(): array
    {
        return [
            'description is not a string' => [
                ['description' => 123],
                'description',
                'The description field must be a string.',
            ],
            'description too long' => [
                ['description' => str_repeat('a', 2001)],
                'description',
                'The description field must not be greater than 2000 characters.',
            ],
            'invalid active flag' => [
                ['is_active' => 'yes'],
                'is_active',
                'The is active field must be true or false.',
            ],
        ];
    }

    #[DataProvider('invalidOptionalFields')]
    public function test_invalid_optional_fields_are_rejected(
        array $overrides,
        string $field,
        string $message
    ): void {
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->postJson('/api/v1/categories', array_replace($this->validPayload(), $overrides))
            ->assertUnprocessable()
            ->assertJsonPath("errors.0.details.fields.{$field}.0", $message);

        $this->assertDatabaseCount('categories', 0);
    }

    public function test_category_name_must_be_unique(): void
    {
        $this->makeCategory(['name' => 'Music']);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->postJson('/api/v1/categories', [
            ...$this->validPayload(),
            'name' => 'Music',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.details.fields.name.0', 'The name has already been taken.');

        $this->assertDatabaseCount('categories', 1);
    }

    public function test_slug_collision_gets_a_unique_suffix(): void
    {
        $this->makeCategory(['name' => 'Live Music', 'slug' => 'live-music']);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->postJson('/api/v1/categories', [
            'name' => 'Live-Music',
        ])
            ->assertCreated()
            ->assertJsonPath('data.attributes.slug', 'live-music-1');

        $this->assertDatabaseHas('categories', [
            'name' => 'Live-Music',
            'slug' => 'live-music-1',
        ]);
    }

    private function validPayload(): array
    {
        return [
            'name' => 'Technology',
            'description' => 'Technology events.',
        ];
    }
}
