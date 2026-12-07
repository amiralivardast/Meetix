<?php

namespace Tests\Feature\Actions\V1\User;

use App\Actions\V1\User\RejectPendingOrganizerRequestsAfterRoleChange;
use App\Enums\OrganizerRequestStatus;
use App\Enums\UserRole;
use App\Models\OrganizerRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RejectPendingOrganizerRequestsAfterRoleChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_rejects_all_pending_requests_and_preserves_review_metadata(): void
    {
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $subject = User::factory()->create();
        $first = $this->makeRequest($subject, OrganizerRequestStatus::PENDING);
        $second = $this->makeRequest($subject, OrganizerRequestStatus::PENDING);
        $approved = $this->makeRequest($subject, OrganizerRequestStatus::APPROVED);

        $changed = app(RejectPendingOrganizerRequestsAfterRoleChange::class)
            ->execute($subject, $admin);

        $this->assertSame(2, $changed);
        foreach ([$first, $second] as $request) {
            $request->refresh();
            $this->assertSame(OrganizerRequestStatus::REJECTED, $request->status);
            $this->assertSame(
                RejectPendingOrganizerRequestsAfterRoleChange::REJECTION_REASON,
                $request->rejection_reason
            );
            $this->assertSame($admin->id, $request->reviewed_by);
            $this->assertNotNull($request->reviewed_at);
        }

        $this->assertSame(OrganizerRequestStatus::APPROVED, $approved->fresh()->status);
        $this->assertNull($approved->fresh()->rejection_reason);
    }

    private function makeRequest(User $user, OrganizerRequestStatus $status): OrganizerRequest
    {
        return OrganizerRequest::create([
            'user_id' => $user->id,
            'message' => 'I want to organize technology events.',
            'status' => $status,
        ]);
    }
}
