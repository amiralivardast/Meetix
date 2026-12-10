<?php

namespace Tests\Feature\Api\V1\Event;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;

class IndexEventsTest extends EventTestCase
{
    public function test_guest_can_only_list_published_events_with_active_ticket_types(): void
    {
        $visible = $this->makeEvent();
        $this->makeTicketType($visible);
        $inactiveOnly = $this->makeEvent();
        $this->makeTicketType($inactiveOnly, ['is_active' => false]);
        $pending = $this->makeEvent(status: EventStatus::PENDING);
        $this->makeTicketType($pending);

        $response = $this->getJson('/api/v1/events')->assertOk();

        $this->assertSame([$visible->id], collect($response->json('data'))->pluck('id')->all());
        $this->assertSame(1, $response->json('meta.total'));
    }

    public function test_guest_listing_excludes_published_events_whose_end_time_has_arrived(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $ended = $this->makeEvent(attributes: [
            'start_at' => now()->subHours(2),
            'end_at' => now(),
        ]);
        $this->makeTicketType($ended);

        $this->getJson('/api/v1/events')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonCount(0, 'data');

        $this->assertSame(EventStatus::PUBLISHED, $ended->fresh()->status);
    }

    public static function roles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
            'admin' => [UserRole::ADMIN],
        ];
    }

    #[DataProvider('roles')]
    public function test_authenticated_roles_receive_the_same_public_event_listing(UserRole $role): void
    {
        $event = $this->makeEvent();
        $this->makeTicketType($event);
        $this->actingAs($this->makeUser($role));

        $this->getJson('/api/v1/events')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $event->id);
    }

    public function test_event_filters_apply_without_exposing_unpublished_events(): void
    {
        $matches = $this->makeEvent(attributes: ['title' => 'Jazz by the River', 'location' => 'River Hall']);
        $this->makeTicketType($matches);
        $unmatched = $this->makeEvent(attributes: ['title' => 'Rock Night']);
        $this->makeTicketType($unmatched);
        $pending = $this->makeEvent(status: EventStatus::PENDING, attributes: ['title' => 'Jazz Pending']);
        $this->makeTicketType($pending);

        $this->getJson('/api/v1/events?search=Jazz&location=River&status=pending')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->getJson('/api/v1/events?search=Jazz&location=River')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $matches->id);
    }

    public function test_event_date_filters_accept_jalali_dates_and_persian_digits(): void
    {
        $this->travelTo(Carbon::parse('2026-12-01 10:00:00'));
        $matching = $this->makeEvent(attributes: [
            'start_at' => '2026-12-10 09:00:00',
            'end_at' => '2026-12-10 10:00:00',
        ]);
        $this->makeTicketType($matching);
        $outsideRange = $this->makeEvent(attributes: [
            'start_at' => '2026-12-11 09:00:00',
            'end_at' => '2026-12-11 10:00:00',
        ]);
        $this->makeTicketType($outsideRange);

        $this->getJson('/api/v1/events?start_from=۱۴۰۵-۰۹-۱۹&start_to=1405-09-19')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $matching->id);
    }

    public function test_listing_paginates_at_fifteen_events(): void
    {
        foreach (range(1, 16) as $number) {
            $event = $this->makeEvent(attributes: ['title' => "Public Event {$number}"]);
            $this->makeTicketType($event);
        }

        $this->getJson('/api/v1/events')
            ->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.total', 16)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.last_page', 2);
    }

    public static function invalidFilters(): array
    {
        return [
            'search must be a string' => [['search' => ['Jazz']], 'search'],
            'search cannot exceed 255 characters' => [['search' => str_repeat('a', 256)], 'search'],
            'category id must be an integer' => [['category_id' => 'invalid'], 'category_id'],
            'location must be a string' => [['location' => ['River']], 'location'],
            'start from must be a valid Jalali date' => [['start_from' => 'not-a-date'], 'start_from'],
            'start to must be a valid Jalali date' => [['start_to' => '۱۴۰۵-۱۲-۳۱'], 'start_to'],
            'status must be a known event status' => [['status' => 'unknown'], 'status'],
            'organizer id must be an integer' => [['organizer_id' => 'invalid'], 'organizer_id'],
        ];
    }

    #[DataProvider('invalidFilters')]
    public function test_invalid_event_filter_is_rejected_with_422(array $filters, string $field): void
    {
        $response = $this->getJson('/api/v1/events?'.http_build_query($filters))
            ->assertUnprocessable()
            ->assertApiValidationErrors($field);

        if ($field === 'status') {
            $response->assertJsonPath('errors.0.details.fields.status.0', 'The selected status is invalid.');
        }

        if (in_array($field, ['start_from', 'start_to'], true)) {
            $response->assertJsonPath(
                "errors.0.details.fields.{$field}.0",
                'The '.str_replace('_', ' ', $field).' must be a valid Jalali date in YYYY-MM-DD format.'
            );
        }
    }

    public function test_unknown_status_is_rejected_on_personal_and_admin_event_lists(): void
    {
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $admin = $this->makeUser(UserRole::ADMIN);

        $this->actingAs($organizer)
            ->getJson('/api/v1/my-events?status=unknown')
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.details.fields.status.0', 'The selected status is invalid.');

        $this->actingAs($admin)
            ->getJson('/api/v1/admin/events?status=unknown')
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.details.fields.status.0', 'The selected status is invalid.');
    }

    public function test_unauthorized_roles_are_rejected_before_event_filters_are_validated(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);

        $this->actingAs($customer)
            ->getJson('/api/v1/my-events?status=unknown')
            ->assertForbidden()
            ->assertJsonPath('errors.0.message', 'This action is unauthorized.');

        $this->getJson('/api/v1/admin/events?status=unknown')
            ->assertForbidden()
            ->assertJsonPath('errors.0.message', 'This action is unauthorized.');
    }
}
