<?php

namespace Tests\Feature\Api\V1\Category;

use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class DeleteCategoryTest extends CategoryTestCase
{
    public function test_delete_requires_authentication(): void
    {
        $category = $this->makeCategory();

        $this->deleteJson("/api/v1/categories/{$category->slug}")->assertUnauthorized();
        $this->assertModelExists($category);
    }

    public static function nonAdminRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_roles_cannot_delete_category_or_learn_if_it_exists(UserRole $role): void
    {
        $category = $this->makeCategory();
        $this->actingAs($this->makeUser($role));

        $message = 'You do not have permission to delete categories.';
        $this->deleteJson("/api/v1/categories/{$category->slug}")
            ->assertForbidden()
            ->assertJsonPath('errors.0.message', $message);
        $this->deleteJson('/api/v1/categories/missing-category')
            ->assertForbidden()
            ->assertJsonPath('errors.0.message', $message);

        $this->assertModelExists($category);
    }

    public function test_admin_can_delete_category_without_associated_events(): void
    {
        $category = $this->makeCategory();
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->deleteJson("/api/v1/categories/{$category->slug}")
            ->assertOk()
            ->assertJsonPath('message', 'Category deleted successfully.');

        $this->assertModelMissing($category);
    }

    public function test_admin_cannot_delete_category_that_has_events(): void
    {
        $category = $this->makeCategory();
        $event = $this->makeEventFor($category);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->deleteJson("/api/v1/categories/{$category->slug}")
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'CATEGORY_IN_USE')
            ->assertJsonPath(
                'errors.0.details.fields.category.0',
                'Categories with associated events cannot be deleted.'
            );

        $this->assertModelExists($category);
        $this->assertModelExists($event);
    }

    public function test_admin_gets_not_found_when_deleting_missing_category(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->deleteJson('/api/v1/categories/missing-category')->assertNotFound();
    }
}
