<?php

namespace Tests\Feature\Api\V1\EventSubmission;

use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class MyEventSubmissionsTest extends EventSubmissionTestCase
{
    public function test_guest_cannot_list_submissions(): void
    {
        $this->getJson('/api/v1/my-event-submissions')->assertUnauthorized();
    }

    public static function authenticatedRoles(): array
    {
        return [
            'organizer' => [UserRole::ORGANIZER],
            'admin' => [UserRole::ADMIN],
        ];
    }

    #[DataProvider('authenticatedRoles')]
    public function test_each_role_sees_only_submissions_they_submitted(UserRole $role): void
    {
        $submitter = $this->makeUser($role);
        $other = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $submitter);
        $own = $this->makeSubmission($event, $submitter);
        $otherEvent = $this->makeEvent(owner: $other);
        $foreign = $this->makeSubmission($otherEvent, $other);
        $this->actingAs($submitter);

        $response = $this->getJson('/api/v1/my-event-submissions')->assertOk();

        $this->assertSame([$own->id], collect($response->json('data'))->pluck('id')->all());
        $this->assertSame(1, $response->json('meta.total'));
        $this->assertNotContains($foreign->id, collect($response->json('data'))->pluck('id')->all());
        $this->assertSame($submitter->id, $response->json('data.0.attributes.submitted_by'));
        $this->assertSame($submitter->name, $response->json('data.0.relationships.submitter.name'));
    }

    public function test_submitter_list_includes_review_metadata_for_completed_submissions(): void
    {
        $submitter = $this->makeUser(UserRole::ORGANIZER);
        $reviewer = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(owner: $submitter);
        $submission = $this->makeSubmission($event, $submitter, status: EventSubmissionStatus::APPROVED);
        $submission->update(['reviewed_by' => $reviewer->id, 'reviewed_at' => now()]);
        $this->actingAs($submitter);

        $this->getJson('/api/v1/my-event-submissions')
            ->assertOk()
            ->assertJsonPath('data.0.id', $submission->id)
            ->assertJsonPath('data.0.attributes.status', 'approved')
            ->assertJsonPath('data.0.relationships.reviewer.id', $reviewer->id)
            ->assertJsonPath('data.0.relationships.reviewer.name', $reviewer->name);
    }

    public function test_customer_cannot_list_submissions_even_if_legacy_rows_exist_for_them(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent(owner: $customer);
        $this->makeSubmission($event, $customer);
        $this->actingAs($customer);

        $this->getJson('/api/v1/my-event-submissions')
            ->assertForbidden()
            ->assertJsonPath('errors.0.message', 'Only organizers and administrators can view their event submissions.');
    }

    public function test_submitter_list_paginates_at_fifteen(): void
    {
        $submitter = $this->makeUser(UserRole::ORGANIZER);
        for ($number = 1; $number <= 16; $number++) {
            $event = $this->makeEvent(owner: $submitter);
            $this->makeSubmission($event, $submitter);
        }
        $this->actingAs($submitter);

        $this->getJson('/api/v1/my-event-submissions')
            ->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.total', 16)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_submitter_sees_when_a_pending_submission_was_cancelled_with_its_event(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $submission = $this->makeSubmission($event, $owner);
        $this->actingAs($owner);

        $this->deleteJson("/api/v1/events/{$event->slug}")->assertOk();

        $this->getJson('/api/v1/my-event-submissions')
            ->assertOk()
            ->assertJsonPath('data.0.id', $submission->id)
            ->assertJsonPath('data.0.attributes.status', 'cancelled')
            ->assertJsonPath('data.0.attributes.cancelled_at', $submission->fresh()->cancelled_at->toISOString());
    }
}
