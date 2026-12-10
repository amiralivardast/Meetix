<?php

namespace Tests\Feature\Actions\V1\Event;

use App\Actions\V1\Event\SubmitEventUpdateForReview;
use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Enums\UserRole;
use App\Models\EventSubmission;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Tests\Feature\Api\V1\Event\EventTestCase;

class SubmitEventUpdateForReviewTest extends EventTestCase
{
    public function test_it_rejects_a_pending_event_without_a_pending_create_submission(): void
    {
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $organizer, status: EventStatus::PENDING);

        try {
            $this->action()->execute($organizer, $event, ['title' => 'Proposed title'], null);
            $this->fail('A pending event without its pending create submission was accepted.');
        } catch (ApiErrorException $exception) {
            $this->assertSame(ApiErrorCode::PENDING_EVENT_SUBMISSION_NOT_FOUND, $exception->errorCode);
            $this->assertSame(404, $exception->errorCode->httpStatus());
        }

        $this->assertDatabaseCount('event_submissions', 0);
    }

    public function test_it_rejects_a_pending_update_submission_for_a_pending_event(): void
    {
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $organizer, status: EventStatus::PENDING);
        $this->makeSubmission($event, $organizer, EventSubmissionType::UPDATE);

        try {
            $this->action()->execute($organizer, $event, ['title' => 'Proposed title'], null);
            $this->fail('A pending update was used for a pending event.');
        } catch (ApiErrorException $exception) {
            $this->assertSame(ApiErrorCode::PENDING_EVENT_SUBMISSION_NOT_FOUND, $exception->errorCode);
            $this->assertSame(404, $exception->errorCode->httpStatus());
        }

        $this->assertDatabaseCount('event_submissions', 1);
    }

    public function test_it_rejects_a_second_pending_submission_for_a_published_event(): void
    {
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $organizer);
        $pending = $this->makeSubmission($event, $organizer, EventSubmissionType::UPDATE);

        try {
            $this->action()->execute($organizer, $event, ['title' => 'Second proposal'], null);
            $this->fail('A second pending submission was created.');
        } catch (ApiErrorException $exception) {
            $this->assertSame(ApiErrorCode::EVENT_ALREADY_HAS_PENDING_SUBMISSION, $exception->errorCode);
            $this->assertSame(409, $exception->errorCode->httpStatus());
        }

        $this->assertDatabaseCount('event_submissions', 1);
        $this->assertSame(EventSubmissionStatus::PENDING, $pending->fresh()->status);
    }

    public function test_rejected_event_resubmission_uses_the_most_recent_rejected_create_snapshot(): void
    {
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $organizer, status: EventStatus::REJECTED);
        $olderSubmission = $this->makeSubmission(
            $event,
            $organizer,
            EventSubmissionType::CREATE,
            EventSubmissionStatus::REJECTED,
            $this->snapshot($event, [
                'title' => 'Older title',
                'description' => 'Older description',
            ])
        );
        $olderSubmission->update(['submitted_at' => now()->subDays(2)]);
        $latestSubmission = $this->makeSubmission(
            $event,
            $organizer,
            EventSubmissionType::CREATE,
            EventSubmissionStatus::REJECTED,
            $this->snapshot($event, [
                'title' => 'Latest title',
                'description' => 'Latest description',
            ])
        );
        $latestSubmission->update(['submitted_at' => now()->subDay()]);

        $submission = $this->action()->execute(
            $organizer,
            $event,
            ['title' => 'Updated title'],
            null
        );

        $this->assertSame(EventSubmissionType::CREATE, $submission->type);
        $this->assertSame('Updated title', $submission->snapshot['title']);
        $this->assertSame('Latest description', $submission->snapshot['description']);
        $this->assertSame(3, EventSubmission::query()->count());
    }

    private function action(): SubmitEventUpdateForReview
    {
        return $this->app->make(SubmitEventUpdateForReview::class);
    }
}
