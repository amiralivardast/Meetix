<?php

namespace Tests\Feature\Actions\V1\Event;

use App\Actions\V1\Event\CreateEventSubmission;
use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Enums\UserRole;
use Tests\Feature\Api\V1\Event\EventTestCase;

class CreateEventSubmissionTest extends EventTestCase
{
    public function test_it_persists_a_pending_create_submission_and_keeps_the_event_relation_loaded(): void
    {
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $organizer, status: EventStatus::PENDING);
        $snapshot = ['title' => 'Draft event', 'ticket_types' => []];
        $action = $this->app->make(CreateEventSubmission::class);

        $submission = $action->execute($event, $organizer, $snapshot);

        $this->assertModelExists($submission);
        $this->assertSame($event->id, $submission->event_id);
        $this->assertSame($organizer->id, $submission->submitted_by);
        $this->assertSame(EventSubmissionType::CREATE, $submission->type);
        $this->assertSame(EventSubmissionStatus::PENDING, $submission->status);
        $this->assertSame($snapshot, $submission->snapshot);
        $this->assertSame($event, $submission->event);
    }
}
