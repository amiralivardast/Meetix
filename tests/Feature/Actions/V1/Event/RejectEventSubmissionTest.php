<?php

namespace Tests\Feature\Actions\V1\Event;

use App\Actions\V1\Event\RejectEventSubmission;
use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Enums\UserRole;
use Tests\Feature\Api\V1\Event\EventTestCase;

class RejectEventSubmissionTest extends EventTestCase
{
    public function test_rejecting_a_create_submission_marks_event_and_submission_and_returns_staged_assets(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $submission = $this->makeSubmission($event, $owner, EventSubmissionType::CREATE);
        $pendingImage = $this->makeEventImage($event, 0, $submission);
        $submission->snapshot = [...$submission->snapshot, 'images' => [$pendingImage->ulid]];
        $submission->save();

        $removedAssets = app(RejectEventSubmission::class)->execute(
            $event,
            $submission,
            'The event details need more information.'
        );

        $this->assertSame(EventStatus::REJECTED, $event->fresh()->status);
        $this->assertSame('The event details need more information.', $event->fresh()->rejection_reason);
        $this->assertSame(EventSubmissionStatus::REJECTED, $submission->fresh()->status);
        $this->assertSame('The event details need more information.', $submission->fresh()->rejection_reason);
        $this->assertSame([], $submission->fresh()->snapshot['images']);
        $this->assertModelMissing($pendingImage);
        $this->assertSame([[
            'path' => $pendingImage->path,
            'disk' => 'local',
        ]], $removedAssets);
    }

    public function test_rejecting_an_update_does_not_change_the_published_event_status(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::PUBLISHED);
        $submission = $this->makeSubmission($event, $owner, EventSubmissionType::UPDATE);

        app(RejectEventSubmission::class)->execute($event, $submission, 'Needs revision.');

        $this->assertSame(EventStatus::PUBLISHED, $event->fresh()->status);
        $this->assertNull($event->fresh()->rejection_reason);
        $this->assertSame(EventSubmissionStatus::REJECTED, $submission->fresh()->status);
    }
}
