<?php

namespace Tests\Feature\Policies;

use App\Enums\UserRole;
use App\Models\EventSubmission;

class EventSubmissionPolicyTest extends PolicyTestCase
{
    public function test_only_admin_can_list_all_submissions_or_review_them(): void
    {
        foreach (UserRole::cases() as $role) {
            $user = $this->makePolicyUser($role);
            $expected = $role->hasAdminAccess();

            $this->assertSame($expected, $user->can('viewAny', EventSubmission::class));
            $this->assertSame($expected, $user->can('approveAny', EventSubmission::class));
            $this->assertSame($expected, $user->can('rejectAny', EventSubmission::class));
        }
    }

    public function test_only_organizers_and_admins_can_open_their_submission_list(): void
    {
        foreach (UserRole::cases() as $role) {
            $this->assertSame(
                in_array($role, [UserRole::ORGANIZER, UserRole::ADMIN, UserRole::PLATFORM_OWNER], true),
                $this->makePolicyUser($role)->can('viewOwn', EventSubmission::class)
            );
        }
    }

    public function test_users_can_view_only_their_own_submission_except_admins(): void
    {
        $submission = new EventSubmission(['submitted_by' => 10]);

        $this->assertTrue($this->makePolicyUser(UserRole::ADMIN)->can('view', $submission));
        $this->assertTrue($this->makePolicyUser(UserRole::ORGANIZER, 10)->can('view', $submission));
        $this->assertTrue($this->makePolicyUser(UserRole::CUSTOMER, 10)->can('view', $submission));
        $this->assertFalse($this->makePolicyUser(UserRole::ORGANIZER, 11)->can('view', $submission));
    }

    public function test_admin_can_reach_approval_action_for_any_submission_and_action_blocks_self_approval(): void
    {
        $ownSubmission = new EventSubmission(['submitted_by' => 10]);
        $otherSubmission = new EventSubmission(['submitted_by' => 11]);

        $this->assertTrue(
            $this->makePolicyUser(UserRole::ADMIN, 10)->can('approve', $ownSubmission)
        );
        $this->assertTrue(
            $this->makePolicyUser(UserRole::ADMIN, 10)->can('approve', $otherSubmission)
        );
        $this->assertFalse(
            $this->makePolicyUser(UserRole::ORGANIZER, 11)->can('approve', $otherSubmission)
        );
    }
}
