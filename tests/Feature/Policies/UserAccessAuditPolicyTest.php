<?php

namespace Tests\Feature\Policies;

use App\Enums\UserRole;
use App\Models\UserAccessAudit;

class UserAccessAuditPolicyTest extends PolicyTestCase
{
    public function test_only_admins_can_view_audit_history(): void
    {
        $admin = $this->makePolicyUser(UserRole::ADMIN, 1);
        $customer = $this->makePolicyUser(UserRole::CUSTOMER, 2);
        $organizer = $this->makePolicyUser(UserRole::ORGANIZER, 3);
        $audit = new UserAccessAudit();

        $this->assertTrue($admin->can('viewAny', UserAccessAudit::class));
        $this->assertTrue($admin->can('view', $audit));
        $this->assertFalse($customer->can('viewAny', UserAccessAudit::class));
        $this->assertFalse($customer->can('view', $audit));
        $this->assertFalse($organizer->can('viewAny', UserAccessAudit::class));
        $this->assertFalse($organizer->can('view', $audit));
    }
}
