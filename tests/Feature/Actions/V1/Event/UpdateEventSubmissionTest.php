<?php

namespace Tests\Feature\Actions\V1\Event;

use App\Actions\V1\Event\UpdateEventSubmission;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Enums\UserRole;
use Tests\Feature\Api\V1\Event\EventTestCase;

class UpdateEventSubmissionTest extends EventTestCase
{
    public function test_it_updates_the_existing_pending_submission_without_creating_another(): void
    {
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $organizer);
        $pending = $this->makeSubmission(
            $event,
            $organizer,
            EventSubmissionType::CREATE,
            EventSubmissionStatus::PENDING,
            ['title' => 'Old snapshot']
        );
        $snapshot = ['title' => 'Updated snapshot'];
        $action = $this->app->make(UpdateEventSubmission::class);

        $updated = $action->execute(
            $event,
            $organizer,
            EventSubmissionType::CREATE,
            $snapshot,
            $pending
        );

        $this->assertSame($pending->id, $updated->id);
        $this->assertSame($snapshot, $updated->snapshot);
        $this->assertDatabaseCount('event_submissions', 1);
    }

    public function test_it_creates_a_new_pending_submission_when_none_exists(): void
    {
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $organizer);
        $snapshot = ['title' => 'New snapshot'];
        $action = $this->app->make(UpdateEventSubmission::class);

        $submission = $action->execute(
            $event,
            $organizer,
            EventSubmissionType::UPDATE,
            $snapshot
        );

        $this->assertModelExists($submission);
        $this->assertSame(EventSubmissionType::UPDATE, $submission->type);
        $this->assertSame(EventSubmissionStatus::PENDING, $submission->status);
        $this->assertSame($snapshot, $submission->snapshot);
        $this->assertDatabaseCount('event_submissions', 1);
    }
}
