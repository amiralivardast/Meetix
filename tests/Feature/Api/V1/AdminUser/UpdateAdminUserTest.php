<?php

namespace Tests\Feature\Api\V1\AdminUser;

use App\Enums\OrganizerRequestStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\OrganizerRequest;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;

class UpdateAdminUserTest extends AdminUserTestCase
{
    public function test_update_requires_authentication(): void
    {
        $target = $this->makeUser();

        $this->patchJson("/api/v1/admin/users/{$target->id}", ['status' => 'suspended'])
            ->assertUnauthorized();
    }

    public static function nonAdminRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_roles_cannot_update_accounts(UserRole $role): void
    {
        $target = $this->makeUser();
        $this->actingAs($this->makeUser($role));

        $this->patchJson("/api/v1/admin/users/{$target->id}", ['status' => 'suspended'])
            ->assertForbidden();

        $this->assertSame(UserStatus::ACTIVE, $target->fresh()->status);
    }

    public function test_suspended_admin_cannot_update_accounts(): void
    {
        $target = $this->makeUser();
        $this->actingAs($this->makeUser(UserRole::ADMIN, UserStatus::SUSPENDED));

        $this->patchJson("/api/v1/admin/users/{$target->id}", ['status' => 'suspended'])
            ->assertForbidden();

        $this->assertSame(UserStatus::ACTIVE, $target->fresh()->status);
    }

    public static function assignableRoles(): array
    {
        return [
            'demote organizer to customer' => [UserRole::CUSTOMER, UserRole::ORGANIZER],
            'promote customer to organizer' => [UserRole::ORGANIZER, UserRole::CUSTOMER],
        ];
    }

    #[DataProvider('assignableRoles')]
    public function test_admin_can_assign_any_defined_role_to_a_non_admin(
        UserRole $role,
        UserRole $initialRole
    ): void {
        $target = $this->makeUser($initialRole);
        $this->actingAs($this->admin());

        $this->patchJson("/api/v1/admin/users/{$target->id}", ['role' => $role->value])
            ->assertOk()
            ->assertJsonPath('message', 'User account updated successfully.')
            ->assertJsonPath('data.role', $role->value)
            ->assertJsonPath('data.status', 'active');

        $this->assertSame($role, $target->fresh()->role);
    }

    public function test_admin_cannot_promote_a_customer_to_admin(): void
    {
        $target = $this->makeUser(UserRole::CUSTOMER);
        $this->actingAs($this->admin());

        $this->patchJson("/api/v1/admin/users/{$target->id}", ['role' => UserRole::ADMIN->value])
            ->assertForbidden()
            ->assertJsonPath('errors.0.code', 'PLATFORM_OWNER_REQUIRED');

        $this->assertSame(UserRole::CUSTOMER, $target->fresh()->role);
    }

    public function test_platform_owner_can_promote_a_customer_to_admin(): void
    {
        $owner = $this->makeUser(UserRole::PLATFORM_OWNER);
        $target = $this->makeUser(UserRole::CUSTOMER);
        $this->actingAs($owner);

        $this->patchJson("/api/v1/admin/users/{$target->id}", ['role' => UserRole::ADMIN->value])
            ->assertOk()
            ->assertJsonPath('data.role', UserRole::ADMIN->value);

        $this->assertSame(UserRole::ADMIN, $target->fresh()->role);
    }

    public function test_platform_owner_can_manage_another_platform_owner(): void
    {
        $owner = $this->makeUser(UserRole::PLATFORM_OWNER);
        $otherOwner = $this->makeUser(UserRole::PLATFORM_OWNER);
        $this->actingAs($owner);

        $this->patchJson("/api/v1/admin/users/{$otherOwner->id}", ['role' => UserRole::ADMIN->value])
            ->assertOk()
            ->assertJsonPath('data.role', UserRole::ADMIN->value);

        $this->assertSame(UserRole::ADMIN, $otherOwner->fresh()->role);
    }

    public function test_platform_owner_cannot_change_own_account(): void
    {
        $owner = $this->makeUser(UserRole::PLATFORM_OWNER);
        $this->actingAs($owner);

        $this->patchJson("/api/v1/admin/users/{$owner->id}", ['role' => UserRole::ADMIN->value])
            ->assertForbidden();

        $this->assertSame(UserRole::PLATFORM_OWNER, $owner->fresh()->role);
    }

    public static function roleChanges(): array
    {
        return [
            'customer promoted to organizer' => [UserRole::CUSTOMER, UserRole::ORGANIZER],
            'organizer demoted to customer' => [UserRole::ORGANIZER, UserRole::CUSTOMER],
        ];
    }

    #[DataProvider('roleChanges')]
    public function test_changing_a_role_revokes_all_existing_tokens(
        UserRole $initialRole,
        UserRole $newRole
    ): void {
        $target = $this->makeUser($initialRole);
        $oldToken = $target->createToken('before-role-change')->plainTextToken;
        $this->actingAs($this->admin());

        $this->patchJson("/api/v1/admin/users/{$target->id}", ['role' => $newRole->value])
            ->assertOk()
            ->assertJsonPath('data.role', $newRole->value);

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $target->id,
            'tokenable_type' => $target->getMorphClass(),
        ]);

        Auth::forgetGuards();
        $this->withToken($oldToken)
            ->getJson('/api/v1/my-favorites')
            ->assertUnauthorized();
    }

    public function test_submitting_the_existing_role_does_not_revoke_tokens(): void
    {
        $target = $this->makeUser(UserRole::CUSTOMER);
        $token = $target->createToken('unchanged-role')->plainTextToken;
        $this->actingAs($this->admin());

        $this->patchJson("/api/v1/admin/users/{$target->id}", ['role' => 'customer'])
            ->assertOk();

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $target->id,
            'tokenable_type' => $target->getMorphClass(),
            'name' => 'unchanged-role',
        ]);

        Auth::forgetGuards();
        $this->withToken($token)
            ->getJson('/api/v1/my-favorites')
            ->assertOk();
    }

    public static function rolesThatCanReplaceCustomer(): array
    {
        return [
            'organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('rolesThatCanReplaceCustomer')]
    public function test_role_change_rejects_the_users_pending_organizer_request(
        UserRole $newRole
    ): void {
        $target = $this->makeUser();
        $request = OrganizerRequest::create([
            'user_id' => $target->id,
            'message' => 'I want to organize technology events.',
            'status' => OrganizerRequestStatus::PENDING,
        ]);
        $admin = $this->admin();
        $this->actingAs($admin);

        $this->patchJson("/api/v1/admin/users/{$target->id}", ['role' => $newRole->value])
            ->assertOk()
            ->assertJsonPath('data.role', $newRole->value);

        $request->refresh();
        $this->assertSame(OrganizerRequestStatus::REJECTED, $request->status);
        $this->assertSame(
            'This request was rejected because an administrator changed the account role before review.',
            $request->rejection_reason
        );
        $this->assertSame($admin->id, $request->reviewed_by);
        $this->assertNotNull($request->reviewed_at);
    }

    public function test_setting_the_same_role_does_not_reject_a_pending_organizer_request(): void
    {
        $target = $this->makeUser(UserRole::CUSTOMER);
        $request = OrganizerRequest::create([
            'user_id' => $target->id,
            'message' => 'I want to organize technology events.',
            'status' => OrganizerRequestStatus::PENDING,
        ]);
        $this->actingAs($this->admin());

        $this->patchJson("/api/v1/admin/users/{$target->id}", ['role' => 'customer'])
            ->assertOk();

        $this->assertSame(OrganizerRequestStatus::PENDING, $request->fresh()->status);
        $this->assertNull($request->fresh()->rejection_reason);
        $this->assertNull($request->fresh()->reviewed_by);
    }

    public static function validStatuses(): array
    {
        return [
            'active' => [UserStatus::ACTIVE],
            'suspended' => [UserStatus::SUSPENDED],
        ];
    }

    #[DataProvider('validStatuses')]
    public function test_admin_can_activate_or_suspend_non_admin_accounts(UserStatus $status): void
    {
        $initialStatus = $status === UserStatus::ACTIVE
            ? UserStatus::SUSPENDED
            : UserStatus::ACTIVE;
        $target = $this->makeUser(UserRole::ORGANIZER, $initialStatus);
        $this->actingAs($this->admin());

        $this->patchJson("/api/v1/admin/users/{$target->id}", ['status' => $status->value])
            ->assertOk()
            ->assertJsonPath('data.status', $status->value);

        $this->assertSame($status, $target->fresh()->status);
    }

    public function test_suspending_a_user_revokes_every_token_they_own(): void
    {
        $target = $this->makeUser();
        $target->createToken('first-token');
        $target->createToken('second-token');
        $this->actingAs($this->admin());

        $this->patchJson("/api/v1/admin/users/{$target->id}", ['status' => 'suspended'])
            ->assertOk()
            ->assertJsonPath('data.status', 'suspended');

        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $target->id,
            'tokenable_type' => $target->getMorphClass(),
        ]);
    }

    public function test_reactivation_does_not_restore_revoked_tokens(): void
    {
        $target = $this->makeUser();
        $oldToken = $target->createToken('old-token')->plainTextToken;
        $this->actingAs($this->admin());

        $this->patchJson("/api/v1/admin/users/{$target->id}", ['status' => 'suspended'])
            ->assertOk();
        $this->patchJson("/api/v1/admin/users/{$target->id}", ['status' => 'active'])
            ->assertOk();

        Auth::forgetGuards();
        $this->withToken($oldToken)
            ->getJson('/api/v1/me')
            ->assertUnauthorized();
    }

    public function test_role_and_status_can_be_changed_in_one_request(): void
    {
        $target = $this->makeUser();
        $this->actingAs($this->admin());

        $this->patchJson("/api/v1/admin/users/{$target->id}", [
            'role' => 'organizer',
            'status' => 'suspended',
        ])
            ->assertOk()
            ->assertJsonPath('data.role', 'organizer')
            ->assertJsonPath('data.status', 'suspended');
    }

    public function test_admin_cannot_promote_and_suspend_an_account_in_the_same_update(): void
    {
        $target = $this->makeUser();
        $this->actingAs($this->admin());

        $this->patchJson("/api/v1/admin/users/{$target->id}", [
            'role' => 'admin',
            'status' => 'suspended',
        ])
            ->assertForbidden()
            ->assertJsonPath('errors.0.code', 'PLATFORM_OWNER_REQUIRED');

        $this->assertSame(UserRole::CUSTOMER, $target->fresh()->role);
        $this->assertSame(UserStatus::ACTIVE, $target->fresh()->status);
    }

    public function test_suspended_account_cannot_be_promoted_to_admin_without_reactivation(): void
    {
        $target = $this->makeUser(UserRole::CUSTOMER, UserStatus::SUSPENDED);
        $this->actingAs($this->makeUser(UserRole::PLATFORM_OWNER));

        $this->patchJson("/api/v1/admin/users/{$target->id}", ['role' => 'admin'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'ADMIN_MUST_REMAIN_ACTIVE')
            ->assertApiValidationErrors('status');

        $this->assertSame(UserRole::CUSTOMER, $target->fresh()->role);
        $this->assertSame(UserStatus::SUSPENDED, $target->fresh()->status);
    }

    public function test_admin_cannot_change_own_role_or_status(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        foreach ([['role' => 'customer'], ['status' => 'suspended']] as $payload) {
            $this->patchJson("/api/v1/admin/users/{$admin->id}", $payload)
                ->assertForbidden()
                ->assertJsonPath('errors.0.code', 'USER_ACCESS_CHANGE_NOT_ALLOWED');
        }

        $this->assertSame(UserRole::ADMIN, $admin->fresh()->role);
        $this->assertSame(UserStatus::ACTIVE, $admin->fresh()->status);
    }

    public function test_admin_cannot_change_another_admins_role_or_status(): void
    {
        $targetAdmin = $this->admin();
        $targetAdmin->createToken('admin-token');
        $this->actingAs($this->admin());

        foreach ([['role' => 'customer'], ['status' => 'suspended']] as $payload) {
            $this->patchJson("/api/v1/admin/users/{$targetAdmin->id}", $payload)
                ->assertConflict()
                ->assertJsonPath('errors.0.code', 'ADMIN_ACCOUNT_PROTECTED');
        }

        $this->assertSame(UserRole::ADMIN, $targetAdmin->fresh()->role);
        $this->assertSame(UserStatus::ACTIVE, $targetAdmin->fresh()->status);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $targetAdmin->id,
            'tokenable_type' => $targetAdmin->getMorphClass(),
            'name' => 'admin-token',
        ]);
    }

    public function test_fields_outside_the_update_contract_are_ignored(): void
    {
        $target = $this->makeUser(attributes: [
            'name' => 'Original Name',
            'email' => 'original@example.test',
        ]);
        $this->actingAs($this->admin());

        $this->patchJson("/api/v1/admin/users/{$target->id}", [
            'role' => 'organizer',
            'name' => 'Changed Name',
            'email' => 'changed@example.test',
            'password' => 'attacker-controlled-password',
        ])->assertOk();

        $this->assertSame('Original Name', $target->fresh()->name);
        $this->assertSame('original@example.test', $target->fresh()->email);
        $this->assertSame(UserRole::ORGANIZER, $target->fresh()->role);
    }

    public function test_empty_update_payload_is_rejected(): void
    {
        $target = $this->makeUser();
        $this->actingAs($this->admin());

        $this->patchJson("/api/v1/admin/users/{$target->id}", [])
            ->assertUnprocessable()
            ->assertApiValidationErrors('user');
    }

    public static function invalidUpdateValues(): array
    {
        return [
            'unknown role' => [['role' => 'superuser'], 'role'],
            'null role' => [['role' => null], 'role'],
            'array role' => [['role' => ['admin']], 'role'],
            'unknown status' => [['status' => 'deleted'], 'status'],
            'null status' => [['status' => null], 'status'],
            'array status' => [['status' => ['active']], 'status'],
        ];
    }

    #[DataProvider('invalidUpdateValues')]
    public function test_invalid_update_values_return_422(array $payload, string $field): void
    {
        $target = $this->makeUser();
        $this->actingAs($this->admin());

        $this->patchJson("/api/v1/admin/users/{$target->id}", $payload)
            ->assertUnprocessable()
            ->assertApiValidationErrors($field);

        $this->assertSame(UserRole::CUSTOMER, $target->fresh()->role);
        $this->assertSame(UserStatus::ACTIVE, $target->fresh()->status);
    }

    public function test_missing_and_soft_deleted_target_users_return_404(): void
    {
        $this->actingAs($this->admin());
        $this->patchJson('/api/v1/admin/users/999999', ['status' => 'suspended'])
            ->assertNotFound();

        $target = $this->makeUser();
        $targetId = $target->id;
        $target->delete();

        $this->patchJson("/api/v1/admin/users/{$targetId}", ['status' => 'suspended'])
            ->assertNotFound();
    }

    public function test_there_is_no_user_delete_route(): void
    {
        $target = $this->makeUser();
        $adminTarget = $this->admin();
        $this->actingAs($this->admin());

        $this->deleteJson("/api/v1/admin/users/{$target->id}")
            ->assertMethodNotAllowed();
        $this->deleteJson("/api/v1/admin/users/{$adminTarget->id}")
            ->assertMethodNotAllowed();

        $this->assertDatabaseHas('users', ['id' => $target->id, 'deleted_at' => null]);
        $this->assertDatabaseHas('users', ['id' => $adminTarget->id, 'deleted_at' => null]);
    }
}
