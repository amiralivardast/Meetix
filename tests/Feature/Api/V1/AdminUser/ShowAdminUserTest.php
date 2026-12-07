<?php

namespace Tests\Feature\Api\V1\AdminUser;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use PHPUnit\Framework\Attributes\DataProvider;

class ShowAdminUserTest extends AdminUserTestCase
{
    public function test_show_requires_authentication(): void
    {
        $target = $this->makeUser();

        $this->getJson("/api/v1/admin/users/{$target->id}")->assertUnauthorized();
    }

    public static function nonAdminRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_roles_cannot_view_users(UserRole $role): void
    {
        $target = $this->makeUser();
        $this->actingAs($this->makeUser($role));

        $this->getJson("/api/v1/admin/users/{$target->id}")->assertForbidden();
    }

    public function test_suspended_admin_cannot_view_users(): void
    {
        $target = $this->makeUser();
        $this->actingAs($this->makeUser(UserRole::ADMIN, UserStatus::SUSPENDED));

        $this->getJson("/api/v1/admin/users/{$target->id}")->assertForbidden();
    }

    public function test_admin_can_view_an_active_or_suspended_account_without_sensitive_data(): void
    {
        $target = $this->makeUser(UserRole::ORGANIZER, UserStatus::SUSPENDED);
        $this->actingAs($this->admin());

        $response = $this->getJson("/api/v1/admin/users/{$target->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $target->id)
            ->assertJsonPath('data.role', 'organizer')
            ->assertJsonPath('data.status', 'suspended')
            ->assertJsonPath('data.email', $target->email);

        $this->assertSame([
            'id', 'name', 'email', 'role', 'status',
            'email_verified_at', 'created_at', 'updated_at',
        ], array_keys($response->json('data')));
    }

    public function test_admin_can_view_another_admin_account(): void
    {
        $target = $this->admin();
        $this->actingAs($this->admin());

        $this->getJson("/api/v1/admin/users/{$target->id}")
            ->assertOk()
            ->assertJsonPath('data.role', 'admin');
    }

    public function test_missing_and_soft_deleted_users_are_not_found(): void
    {
        $this->actingAs($this->admin());
        $this->getJson('/api/v1/admin/users/999999')->assertNotFound();

        $deleted = $this->makeUser();
        $deletedId = $deleted->id;
        $deleted->delete();

        $this->getJson("/api/v1/admin/users/{$deletedId}")->assertNotFound();
    }
}
