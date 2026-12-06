<?php

namespace Tests\Feature\Api\V1\Category;

use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class ShowCategoryTest extends CategoryTestCase
{
    public function test_guest_can_view_an_active_category(): void
    {
        $category = $this->makeCategory(['name' => 'Music', 'slug' => 'music']);

        $this->getJson("/api/v1/categories/{$category->slug}")
            ->assertOk()
            ->assertJsonPath('data.id', $category->id)
            ->assertJsonPath('data.attributes.name', 'Music')
            ->assertJsonPath('data.attributes.slug', 'music')
            ->assertJsonPath('data.attributes.is_active', true);
    }

    public function test_category_id_is_not_accepted_as_a_route_identifier(): void
    {
        $category = $this->makeCategory();

        $this->getJson("/api/v1/categories/{$category->id}")->assertNotFound();
    }

    public static function authenticatedRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('authenticatedRoles')]
    public function test_non_admin_roles_can_view_an_active_category(UserRole $role): void
    {
        $category = $this->makeCategory();
        $this->actingAs($this->makeUser($role));

        $this->getJson("/api/v1/categories/{$category->slug}")
            ->assertOk()
            ->assertJsonPath('data.id', $category->id);
    }

    public function test_admin_can_view_an_inactive_category(): void
    {
        $category = $this->makeCategory(['is_active' => false]);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->getJson("/api/v1/categories/{$category->slug}")
            ->assertOk()
            ->assertJsonPath('data.id', $category->id)
            ->assertJsonPath('data.attributes.is_active', false);
    }

    public static function nonAdminAccess(): array
    {
        return [
            'guest' => [null],
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('nonAdminAccess')]
    public function test_inactive_category_is_not_found_for_non_admins(?UserRole $role): void
    {
        $category = $this->makeCategory(['is_active' => false]);
        if ($role !== null) {
            $this->actingAs($this->makeUser($role));
        }

        $this->getJson("/api/v1/categories/{$category->slug}")->assertNotFound();
    }

    public function test_missing_category_returns_not_found_for_guest_and_admin(): void
    {
        $this->getJson('/api/v1/categories/missing-category')->assertNotFound();

        $this->actingAs($this->makeUser(UserRole::ADMIN));
        $this->getJson('/api/v1/categories/missing-category')->assertNotFound();
    }
}
