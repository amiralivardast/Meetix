<?php

namespace Tests\Feature\Api\V1\EventSubmission;

use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class AdminIndexEventSubmissionsTest extends EventSubmissionTestCase
{
    public function test_guest_cannot_list_admin_submissions(): void
    {
        $this->getJson('/api/v1/admin/event-submissions')->assertUnauthorized();
    }

    public static function nonAdminRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_only_admin_can_list_all_submissions(UserRole $role): void
    {
        $this->actingAs($this->makeUser($role));

        $this->getJson('/api/v1/admin/event-submissions')
            ->assertForbidden()
            ->assertJsonPath('errors.0.message', 'You are not authorized to view event submissions.');
    }

    public function test_admin_sees_all_submissions_with_pending_first_and_full_relationships(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $pendingEvent = $this->makeEvent(owner: $organizer);
        $pending = $this->makeSubmission($pendingEvent, $organizer);
        $completedEvent = $this->makeEvent(owner: $organizer);
        $approved = $this->makeSubmission($completedEvent, $organizer, status: EventSubmissionStatus::APPROVED);
        $approved->update(['reviewed_by' => $admin->id, 'reviewed_at' => now()->subDay()]);
        $cancelledEvent = $this->makeEvent(owner: $organizer);
        $cancelled = $this->makeSubmission($cancelledEvent, $organizer, status: EventSubmissionStatus::CANCELLED);
        $cancelled->update(['submitted_at' => now()->subDays(3)]);
        $this->actingAs($admin);

        $response = $this->getJson('/api/v1/admin/event-submissions')->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$pending->id, $approved->id, $cancelled->id], $ids);
        $this->assertSame($pending->id, $ids[0]);
        $this->assertSame('pending', $response->json('data.0.attributes.status'));
        $this->assertSame($organizer->name, $response->json('data.0.relationships.submitter.name'));
        $this->assertSame($pendingEvent->id, $response->json('data.0.relationships.event.id'));
        $this->assertSame($admin->name, collect($response->json('data'))->firstWhere('id', $approved->id)['relationships']['reviewer']['name']);
        $this->assertSame('cancelled', collect($response->json('data'))->firstWhere('id', $cancelled->id)['attributes']['status']);
        $this->assertSame(3, $response->json('meta.total'));
    }

    public function test_admin_submission_list_paginates(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);
        $owner = $this->makeUser(UserRole::ORGANIZER);
        for ($number = 1; $number <= 16; $number++) {
            $event = $this->makeEvent(owner: $owner);
            $this->makeSubmission($event, $owner);
        }
        $this->actingAs($admin);

        $this->getJson('/api/v1/admin/event-submissions')
            ->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.total', 16)
            ->assertJsonPath('meta.last_page', 2);
    }

    public function test_admin_can_filter_by_status_and_type_and_search_related_records_and_snapshot(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $organizer, attributes: [
            'title' => 'Current concert name',
            'location' => 'North Hall',
        ]);
        $create = $this->makeSubmission(
            $event,
            $organizer,
            EventSubmissionType::CREATE,
            snapshot: $this->snapshot($event, ['title' => 'Proposed secret concert'])
        );
        $updateEvent = $this->makeEvent(owner: $organizer);
        $update = $this->makeSubmission($updateEvent, $organizer, EventSubmissionType::UPDATE);
        $this->actingAs($admin);

        $this->getJson('/api/v1/admin/event-submissions?status=pending&type=create&search=secret')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $create->id);

        $this->getJson('/api/v1/admin/event-submissions?status=pending&type=create&search=North')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $create->id);

        $this->getJson('/api/v1/admin/event-submissions?status=pending&type=update')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $update->id);

        $this->getJson('/api/v1/admin/event-submissions?search=Current concert')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $create->id);

        $this->getJson('/api/v1/admin/event-submissions?search='.$organizer->email)
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson('/api/v1/admin/event-submissions?status=unknown')
            ->assertUnprocessable()
            ->assertApiValidationErrors('status');

        $this->assertModelExists($update);
    }

    public function test_admin_submission_filters_reject_invalid_type_and_search_with_422(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->getJson('/api/v1/admin/event-submissions?type=unknown')
            ->assertUnprocessable()
            ->assertApiValidationErrors('type');

        $this->getJson('/api/v1/admin/event-submissions?search%5B%5D=event')
            ->assertUnprocessable()
            ->assertApiValidationErrors('search');

        $this->getJson('/api/v1/admin/event-submissions?search='.str_repeat('a', 256))
            ->assertUnprocessable()
            ->assertApiValidationErrors('search');
    }

    public function test_non_admin_is_forbidden_before_invalid_filter_values_are_validated(): void
    {
        $this->actingAs($this->makeUser(UserRole::CUSTOMER));

        $this->getJson('/api/v1/admin/event-submissions?status=unknown')
            ->assertForbidden()
            ->assertJsonPath('errors.0.message', 'You are not authorized to view event submissions.');
    }
}
