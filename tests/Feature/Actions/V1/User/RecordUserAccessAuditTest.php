<?php

namespace Tests\Feature\Actions\V1\User;

use App\Actions\V1\User\RecordUserAccessAudit;
use App\Enums\UserRole;
use App\Models\User;
use App\Models\UserAccessAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RecordUserAccessAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_records_actor_subject_event_and_role_status_changes(): void
    {
        $actor = User::factory()->create(['role' => UserRole::ADMIN]);
        $subject = User::factory()->create(['role' => UserRole::CUSTOMER]);

        $audit = app(RecordUserAccessAudit::class)->execute($actor, $subject, [
            'role' => ['from' => 'customer', 'to' => 'organizer'],
            'status' => ['from' => 'active', 'to' => 'suspended'],
        ]);

        $this->assertSame($actor->id, $audit->actor_id);
        $this->assertSame($subject->id, $audit->subject_id);
        $this->assertSame(UserAccessAudit::EVENT_ACCESS_UPDATED, $audit->event_type);
        $this->assertSame([
            'role' => ['from' => 'customer', 'to' => 'organizer'],
            'status' => ['from' => 'active', 'to' => 'suspended'],
        ], $audit->changes);
        $this->assertNotNull($audit->created_at);
        $this->assertSame($actor->id, $audit->actor->id);
        $this->assertSame($subject->id, $audit->subject->id);
        $this->assertSame($audit->id, $actor->recordedAccessAudits()->firstOrFail()->id);
        $this->assertSame($audit->id, $subject->accessAudits()->firstOrFail()->id);
        $this->assertDatabaseCount('user_access_audits', 1);
    }

    public function test_it_supports_a_specific_source_event_type(): void
    {
        $actor = User::factory()->create(['role' => UserRole::ADMIN]);
        $subject = User::factory()->create();

        $audit = app(RecordUserAccessAudit::class)->execute(
            $actor,
            $subject,
            ['role' => ['from' => 'customer', 'to' => 'organizer']],
            UserAccessAudit::EVENT_ORGANIZER_REQUEST_APPROVED
        );

        $this->assertSame(UserAccessAudit::EVENT_ORGANIZER_REQUEST_APPROVED, $audit->event_type);
    }
}
