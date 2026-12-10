<?php

namespace Tests\Feature\Actions\V1\Event;

use App\Actions\V1\Event\CreateEvent;
use App\Enums\UserRole;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Tests\Feature\Api\V1\Event\EventTestCase;

class CreateEventTest extends EventTestCase
{
    public function test_it_rechecks_category_activity_before_creating_an_event(): void
    {
        $category = $this->makeCategory(['is_active' => false]);
        $organizer = $this->makeUser(UserRole::ORGANIZER);

        try {
            $this->app->make(CreateEvent::class)->execute(
                $this->validEventPayload($category),
                $organizer
            );

            $this->fail('An event was created with an inactive category.');
        } catch (ApiErrorException $exception) {
            $this->assertSame(ApiErrorCode::EVENT_CATEGORY_INACTIVE, $exception->errorCode);
            $this->assertSame(422, $exception->errorCode->httpStatus());
        }

        $this->assertDatabaseCount('events', 0);
        $this->assertDatabaseCount('event_submissions', 0);
    }
}
