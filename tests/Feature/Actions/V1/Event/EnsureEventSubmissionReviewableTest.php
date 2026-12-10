<?php

namespace Tests\Feature\Actions\V1\Event;

use App\Actions\V1\Event\EnsureEventSubmissionReviewable;
use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\UserRole;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Api\V1\Event\EventTestCase;

class EnsureEventSubmissionReviewableTest extends EventTestCase
{
    public function test_admin_cannot_approve_their_own_submission(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(owner: $admin, status: EventStatus::PENDING);
        $submission = $this->makeSubmission($event, $admin);

        $this->assertApiError(ApiErrorCode::EVENT_SELF_APPROVAL_FORBIDDEN, fn () => app(
            EnsureEventSubmissionReviewable::class
        )->execute($submission, $event, $admin, true));
    }

    public static function unapprovableEventTimes(): array
    {
        return [
            'start time has arrived' => ['start_at', 0],
            'start time has passed' => ['start_at', -1],
            'end time has arrived' => ['end_at', 0],
            'end time has passed' => ['end_at', -1],
        ];
    }

    #[DataProvider('unapprovableEventTimes')]
    public function test_admin_cannot_approve_when_proposed_event_time_is_not_in_future(
        string $field,
        int $offsetSeconds
    ): void {
        $this->travelTo('2026-06-01 10:00:00');
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $submission = $this->makeSubmission($event, $owner, snapshot: $this->snapshot($event, [
            $field => now()->addSeconds($offsetSeconds)->toISOString(),
        ]));

        $this->assertApiError(ApiErrorCode::EVENT_SUBMISSION_NOT_ACTIONABLE, fn () => app(
            EnsureEventSubmissionReviewable::class
        )->execute($submission, $event, $admin, true));
    }

    public function test_admin_can_reject_a_pending_submission_after_the_event_started(): void
    {
        $this->travelTo('2026-06-01 10:00:00');
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(owner: $owner, attributes: [
            'start_at' => now()->subMinute(),
            'end_at' => now()->addHour(),
        ]);
        $submission = $this->makeSubmission($event, $owner);

        app(EnsureEventSubmissionReviewable::class)->execute($submission, $event, $admin, false);

        $this->assertSame(EventSubmissionStatus::PENDING, $submission->status);
    }

    private function assertApiError(ApiErrorCode $expectedCode, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected {$expectedCode->value} to be thrown.");
        } catch (ApiErrorException $exception) {
            $this->assertSame($expectedCode, $exception->errorCode);
        }
    }
}
