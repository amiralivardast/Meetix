<?php

namespace Tests\Feature\Api\V1\AdminUser;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use PHPUnit\Framework\Attributes\DataProvider;

class IndexAdminUsersTest extends AdminUserTestCase
{
    public function test_index_requires_authentication(): void
    {
        $this->getJson('/api/v1/admin/users')->assertUnauthorized();
    }

    public static function nonAdminRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_roles_cannot_list_users(UserRole $role): void
    {
        $this->actingAs($this->makeUser($role));

        $this->getJson('/api/v1/admin/users')->assertForbidden();
    }

    public function test_suspended_admin_cannot_list_users(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN, UserStatus::SUSPENDED));

        $this->getJson('/api/v1/admin/users')->assertForbidden();
    }

    public function test_admin_lists_all_roles_and_statuses_but_not_soft_deleted_users(): void
    {
        $customer = $this->makeUser();
        $organizer = $this->makeUser(UserRole::ORGANIZER, UserStatus::SUSPENDED);
        $admin = $this->admin();
        $deleted = $this->makeUser(attributes: ['email' => 'deleted@example.test']);
        $deleted->delete();
        $this->actingAs($admin);

        $response = $this->getJson('/api/v1/admin/users')
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonCount(3, 'data');

        $this->assertEqualsCanonicalizing(
            [$customer->id, $organizer->id, $admin->id],
            collect($response->json('data'))->pluck('id')->all()
        );

        foreach ($response->json('data') as $user) {
            $this->assertSame([
                'id', 'name', 'email', 'role', 'status',
                'email_verified_at', 'created_at', 'updated_at',
            ], array_keys($user));
            $this->assertArrayNotHasKey('password', $user);
            $this->assertArrayNotHasKey('remember_token', $user);
            $this->assertArrayNotHasKey('tokens', $user);
        }
    }

    public function test_search_matches_name_email_and_numeric_id(): void
    {
        $byName = $this->makeUser(attributes: [
            'name' => 'Unique Search Person',
            'email' => 'person@example.test',
        ]);
        $byEmail = $this->makeUser(attributes: [
            'name' => 'Another Person',
            'email' => 'needle@example.test',
        ]);
        $byId = $this->makeUser(attributes: [
            'name' => 'ID Search Person',
            'email' => 'id-search@example.test',
        ]);
        $this->actingAs($this->admin());

        $this->getJson('/api/v1/admin/users?search=Unique%20Search')
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $byName->id);

        $this->getJson('/api/v1/admin/users?search=needle%40example.test')
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $byEmail->id);

        $this->getJson('/api/v1/admin/users?search='.$byId->id)
            ->assertOk()
            ->assertJsonFragment(['id' => $byId->id]);
    }

    public function test_filters_by_role_and_status_and_combines_them(): void
    {
        $match = $this->makeUser(UserRole::ORGANIZER, UserStatus::SUSPENDED);
        $this->makeUser(UserRole::ORGANIZER, UserStatus::ACTIVE);
        $this->makeUser(UserRole::CUSTOMER, UserStatus::SUSPENDED);
        $this->actingAs($this->admin());

        $this->getJson('/api/v1/admin/users?role=organizer')
            ->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/admin/users?status=suspended')
            ->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/admin/users?role=organizer&status=suspended')
            ->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $match->id);
    }

    public function test_results_are_paginated_in_stable_descending_id_order(): void
    {
        foreach (range(1, 17) as $_) {
            $this->makeUser();
        }
        $this->actingAs($this->admin());

        $response = $this->getJson('/api/v1/admin/users')
            ->assertOk()
            ->assertJsonPath('meta.total', 18)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(15, 'data');

        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertSame($ids, collect($ids)->sortDesc()->values()->all());

        $this->getJson('/api/v1/admin/users?page=2')
            ->assertOk()
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonCount(3, 'data');
    }

    public static function invalidFilters(): array
    {
        return [
            'search must be a string' => [['search' => ['x']], 'search'],
            'search max length' => [['search' => str_repeat('x', 256)], 'search'],
            'unknown role' => [['role' => 'superuser'], 'role'],
            'unknown status' => [['status' => 'deleted'], 'status'],
            'array role' => [['role' => ['admin']], 'role'],
            'array status' => [['status' => ['active']], 'status'],
        ];
    }

    #[DataProvider('invalidFilters')]
    public function test_invalid_filters_return_422(array $filters, string $field): void
    {
        $this->actingAs($this->admin());

        $this->getJson('/api/v1/admin/users?'.http_build_query($filters))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    }
}
