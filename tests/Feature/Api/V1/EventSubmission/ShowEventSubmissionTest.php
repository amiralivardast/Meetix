<?php

namespace Tests\Feature\Api\V1\EventSubmission;

use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Enums\UserRole;

class ShowEventSubmissionTest extends EventSubmissionTestCase
{
    public function test_admin_can_view_another_users_submission_and_relationships(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $reviewer = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(owner: $owner);
        $submission = $this->makeSubmission(
            $event,
            $owner,
            EventSubmissionType::UPDATE,
            EventSubmissionStatus::APPROVED
        );
        $submission->update(['reviewed_by' => $reviewer->id, 'reviewed_at' => now()]);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->getJson("/api/v1/event-submissions/{$submission->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $submission->id)
            ->assertJsonPath('data.attributes.submitted_by', $owner->id)
            ->assertJsonPath('data.attributes.status', 'approved')
            ->assertJsonPath('data.relationships.event.id', $event->id)
            ->assertJsonPath('data.relationships.submitter.name', $owner->name)
            ->assertJsonPath('data.relationships.reviewer.name', $reviewer->name);
    }

    public function test_organizer_can_view_their_own_submission(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner);
        $submission = $this->makeSubmission($event, $owner);
        $this->actingAs($owner);

        $this->getJson("/api/v1/event-submissions/{$submission->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $submission->id)
            ->assertJsonPath('data.relationships.submitter.id', $owner->id);
    }

    public function test_customer_can_still_view_a_legacy_submission_that_belongs_to_them(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent(owner: $customer);
        $submission = $this->makeSubmission($event, $customer);
        $this->actingAs($customer);

        $this->getJson("/api/v1/event-submissions/{$submission->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $submission->id)
            ->assertJsonPath('data.attributes.submitted_by', $customer->id);
    }

    public function test_customer_cannot_discover_another_users_submission(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner);
        $submission = $this->makeSubmission($event, $owner);
        $this->actingAs($this->makeUser(UserRole::CUSTOMER));

        $this->getJson("/api/v1/event-submissions/{$submission->id}")
            ->assertNotFound()
            ->assertJsonPath('message', 'Event submission not found.');
    }

    public function test_organizer_cannot_view_another_users_submission_or_learn_if_it_exists(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $other = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner);
        $submission = $this->makeSubmission($event, $owner);
        $this->actingAs($other);

        $existing = $this->getJson("/api/v1/event-submissions/{$submission->id}")
            ->assertNotFound()
            ->assertJsonPath('message', 'Event submission not found.');
        $missing = $this->getJson('/api/v1/event-submissions/999999')
            ->assertNotFound()
            ->assertJsonPath('message', 'Event submission not found.');

        $this->assertSame($existing->json('message'), $missing->json('message'));
    }

    public function test_guest_gets_unauthorized_and_admin_gets_not_found_for_missing_submission(): void
    {
        $this->getJson('/api/v1/event-submissions/999999')->assertUnauthorized();
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->getJson('/api/v1/event-submissions/999999')->assertNotFound();
    }
}
