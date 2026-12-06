<?php

namespace Tests\Feature\Api\V1\Category;

use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class IndexCategoriesTest extends CategoryTestCase
{
    public function test_guest_can_list_only_active_categories(): void
    {
        $active = $this->makeCategory(['name' => 'Active', 'slug' => 'active']);
        $this->makeCategory(['name' => 'Inactive', 'slug' => 'inactive', 'is_active' => false]);

        $response = $this->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->assertSame($active->id, $response->json('data.0.id'));
        $this->assertTrue($response->json('data.0.attributes.is_active'));
    }

    public static function authenticatedRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('authenticatedRoles')]
    public function test_non_admin_roles_can_list_active_categories_only(UserRole $role): void
    {
        $active = $this->makeCategory(['name' => 'Active', 'slug' => 'active']);
        $this->makeCategory(['name' => 'Inactive', 'slug' => 'inactive', 'is_active' => false]);
        $this->actingAs($this->makeUser($role));

        $response = $this->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->assertSame([$active->id], collect($response->json('data'))->pluck('id')->all());
    }

    public function test_admin_can_list_active_and_inactive_categories(): void
    {
        $this->makeCategory(['name' => 'Active', 'slug' => 'active']);
        $this->makeCategory(['name' => 'Inactive', 'slug' => 'inactive', 'is_active' => false]);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonCount(2, 'data');
    }

    public function test_index_filters_by_name_and_paginates(): void
    {
        $this->makeCategory(['name' => 'Music', 'slug' => 'music']);
        $this->makeCategory(['name' => 'Technology', 'slug' => 'technology']);
        $this->makeCategory(['name' => 'Inactive Music', 'slug' => 'inactive-music', 'is_active' => false]);

        $this->getJson('/api/v1/categories?search=Music')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.attributes.name', 'Music');

        foreach (range(1, 17) as $number) {
            $this->makeCategory([
                'name' => "Extra {$number}",
                'slug' => "extra-{$number}",
            ]);
        }

        $this->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.total', 19)
            ->assertJsonCount(15, 'data');
    }

    public static function invalidSearchValues(): array
    {
        return [
            'search must be a string' => [['search' => ['Music']]],
            'search cannot exceed 255 characters' => [['search' => str_repeat('a', 256)]],
        ];
    }

    #[DataProvider('invalidSearchValues')]
    public function test_invalid_category_search_is_rejected_with_422(array $filters): void
    {
        $this->getJson('/api/v1/categories?'.http_build_query($filters))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('search');
    }
}
