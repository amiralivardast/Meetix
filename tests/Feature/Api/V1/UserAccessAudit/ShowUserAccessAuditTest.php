<?php

namespace Tests\Feature\Api\V1\UserAccessAudit;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use PHPUnit\Framework\Attributes\DataProvider;

class ShowUserAccessAuditTest extends UserAccessAuditTestCase
{
    public function test_show_requires_authentication(): void
    {
        $actor = $this->makeUser(UserRole::ADMIN);
        $audit = $this->makeAudit($actor, $this->makeUser());

        $this->getJson("/api/v1/admin/user-access-audits/{$audit->id}")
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
    public function test_non_admin_roles_cannot_view_audit_details(UserRole $role): void
    {
        $audit = $this->makeAudit($this->makeUser(UserRole::ADMIN), $this->makeUser());
        $this->actingAs($this->makeUser($role));

        $this->getJson("/api/v1/admin/user-access-audits/{$audit->id}")
            ->assertForbidden();
    }

    public function test_admin_can_view_audit_details(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);
        $subject = $this->makeUser();
        $audit = $this->makeAudit($admin, $subject);
        $this->actingAs($admin);

        $this->getJson("/api/v1/admin/user-access-audits/{$audit->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $audit->id)
            ->assertJsonPath('data.actor_id', $admin->id)
            ->assertJsonPath('data.subject_id', $subject->id)
            ->assertJsonPath('data.event_type', 'access_updated')
            ->assertJsonPath('data.changes.role.from', 'customer')
            ->assertJsonPath('data.changes.role.to', 'organizer');
    }

    public function test_suspended_admin_cannot_view_audit_details(): void
    {
        $audit = $this->makeAudit($this->makeUser(UserRole::ADMIN), $this->makeUser());
        $this->actingAs($this->makeUser(UserRole::ADMIN, UserStatus::SUSPENDED));

        $this->getJson("/api/v1/admin/user-access-audits/{$audit->id}")
            ->assertForbidden();
    }

    public function test_missing_audit_entry_returns_not_found(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->getJson('/api/v1/admin/user-access-audits/999999')->assertNotFound();
    }

    public function test_audit_history_has_no_write_routes(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);
        $audit = $this->makeAudit($admin, $this->makeUser());
        $this->actingAs($admin);

        $this->postJson('/api/v1/admin/user-access-audits')->assertMethodNotAllowed();
        $this->patchJson("/api/v1/admin/user-access-audits/{$audit->id}", [])->assertMethodNotAllowed();
        $this->deleteJson("/api/v1/admin/user-access-audits/{$audit->id}")->assertMethodNotAllowed();
    }
}
