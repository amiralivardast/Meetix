<?php

namespace Tests\Feature\Api\V1\Category;

use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class UpdateCategoryTest extends CategoryTestCase
{
    public function test_admin_can_partially_update_a_category_and_slug_tracks_name(): void
    {
        $category = $this->makeCategory([
            'name' => 'Old Name',
            'slug' => 'old-name',
            'description' => 'Old description.',
        ]);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/categories/{$category->slug}", [
            'name' => 'New Name',
        ])
            ->assertOk()
            ->assertJsonPath('data.attributes.name', 'New Name')
            ->assertJsonPath('data.attributes.slug', 'new-name')
            ->assertJsonPath('data.attributes.description', 'Old description.')
            ->assertJsonPath('data.attributes.is_active', true);

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'name' => 'New Name',
            'slug' => 'new-name',
            'description' => 'Old description.',
            'is_active' => true,
        ]);
    }

    public function test_updated_category_slug_gets_a_suffix_when_another_category_uses_it(): void
    {
        $category = $this->makeCategory([
            'name' => 'Original Category',
            'slug' => 'original-category',
        ]);
        $this->makeCategory([
            'name' => 'Reserved Slug Category',
            'slug' => 'target-category',
        ]);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/categories/{$category->slug}", [
            'name' => 'Target Category',
        ])
            ->assertOk()
            ->assertJsonPath('data.attributes.slug', 'target-category-1');
    }

    public function test_admin_can_set_optional_fields_to_null_or_false(): void
    {
        $category = $this->makeCategory(['description' => 'Description']);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/categories/{$category->slug}", [
            'description' => null,
            'is_active' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.attributes.description', null)
            ->assertJsonPath('data.attributes.is_active', false);

        $this->assertDatabaseHas('categories', [
            'id' => $category->id,
            'description' => null,
            'is_active' => false,
        ]);
    }

    public function test_empty_patch_is_a_successful_no_op(): void
    {
        $category = $this->makeCategory();
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/categories/{$category->slug}", [])
            ->assertOk()
            ->assertJsonPath('data.id', $category->id)
            ->assertJsonPath('data.attributes.name', $category->name);
    }

    public function test_update_requires_authentication_and_admin_role(): void
    {
        $category = $this->makeCategory();
        $payload = ['name' => 'Changed'];

        $this->patchJson("/api/v1/categories/{$category->slug}", $payload)->assertUnauthorized();

        foreach ([UserRole::CUSTOMER, UserRole::ORGANIZER] as $role) {
            $this->actingAs($this->makeUser($role));
            $this->patchJson("/api/v1/categories/{$category->slug}", $payload)
                ->assertForbidden()
                ->assertJsonPath('message', 'Only administrators can update categories.');
        }

        $this->assertSame($category->name, $category->fresh()->name);
    }

    public function test_non_admin_gets_authorization_message_before_update_validation(): void
    {
        $category = $this->makeCategory();
        $this->actingAs($this->makeUser(UserRole::CUSTOMER));

        $this->patchJson("/api/v1/categories/{$category->slug}", [])
            ->assertForbidden()
            ->assertJsonPath('message', 'Only administrators can update categories.');
    }

    public static function invalidNames(): array
    {
        return [
            'missing when supplied as null' => [null, 'The name field is required.'],
            'not a string' => [123, 'The name field must be a string.'],
            'too short' => ['A', 'The name field must be at least 2 characters.'],
            'too long' => [str_repeat('a', 256), 'The name field must not be greater than 255 characters.'],
        ];
    }

    #[DataProvider('invalidNames')]
    public function test_invalid_name_does_not_change_category(
        mixed $name,
        string $message
    ): void {
        $category = $this->makeCategory();
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/categories/{$category->slug}", ['name' => $name])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', $message);

        $this->assertSame($category->name, $category->fresh()->name);
    }

    public function test_admin_can_keep_the_same_unique_name(): void
    {
        $category = $this->makeCategory(['name' => 'Music']);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/categories/{$category->slug}", ['name' => 'Music'])
            ->assertOk()
            ->assertJsonPath('data.attributes.name', 'Music');
    }

    public function test_name_cannot_be_changed_to_another_categories_name(): void
    {
        $category = $this->makeCategory(['name' => 'Music']);
        $this->makeCategory(['name' => 'Technology']);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/categories/{$category->slug}", ['name' => 'Technology'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'The name has already been taken.');

        $this->assertSame('Music', $category->fresh()->name);
    }

    public static function invalidOptionalFields(): array
    {
        return [
            'description is not a string' => [
                ['description' => 123], 'description', 'The description field must be a string.',
            ],
            'description too long' => [
                ['description' => str_repeat('a', 2001)], 'description',
                'The description field must not be greater than 2000 characters.',
            ],
            'invalid active flag' => [
                ['is_active' => 'yes'], 'is_active', 'The is active field must be true or false.',
            ],
        ];
    }

    #[DataProvider('invalidOptionalFields')]
    public function test_invalid_optional_fields_do_not_change_category(
        array $payload,
        string $field,
        string $message
    ): void {
        $category = $this->makeCategory();
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/categories/{$category->slug}", $payload)
            ->assertUnprocessable()
            ->assertJsonPath("errors.{$field}.0", $message);

        $this->assertSame($category->name, $category->fresh()->name);
    }

    public function test_admin_cannot_deactivate_category_with_events(): void
    {
        $category = $this->makeCategory();
        $this->makeEventFor($category);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/categories/{$category->slug}", ['is_active' => false])
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.is_active.0',
                'This category cannot be deactivated because it has associated events.'
            );

        $this->assertTrue($category->fresh()->is_active);
    }

    public static function falseValues(): array
    {
        return [
            'boolean false' => [false],
            'integer zero' => [0],
            'string zero' => ['0'],
        ];
    }

    #[DataProvider('falseValues')]
    public function test_all_valid_false_values_cannot_deactivate_category_with_events(mixed $value): void
    {
        $category = $this->makeCategory();
        $this->makeEventFor($category);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/categories/{$category->slug}", ['is_active' => $value])
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.is_active.0',
                'This category cannot be deactivated because it has associated events.'
            );

        $this->assertTrue($category->fresh()->is_active);
    }

    public function test_admin_gets_not_found_when_updating_missing_category(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson('/api/v1/categories/missing-category', ['name' => 'New Name'])->assertNotFound();
    }
}
