<?php

namespace Tests\Feature\Actions\V1\Event;

use App\Actions\V1\Event\ApplyEventSubmissionSnapshot;
use App\Enums\EventStatus;
use App\Enums\EventSubmissionType;
use App\Enums\UserRole;
use Tests\Feature\Api\V1\Event\EventTestCase;

class ApplyEventSubmissionSnapshotTest extends EventTestCase
{
    public function test_it_applies_event_fields_slug_and_ticket_type_changes_from_the_snapshot(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $ticketType = $this->makeTicketType($event);
        $submission = $this->makeSubmission($event, $owner, EventSubmissionType::UPDATE, snapshot: $this->snapshot($event, [
            'title' => 'Approved title',
            'slug' => 'approved-title',
            'description' => 'Approved description',
            'location' => 'Approved venue',
            'ticket_types' => [[
                'id' => $ticketType->id,
                'name' => 'Premium',
                'description' => 'Premium seating.',
                'price' => 2500,
                'capacity' => 30,
                'sales_start_at' => now()->toISOString(),
                'sales_end_at' => now()->addDays(8)->toISOString(),
                'is_active' => true,
            ]],
            'images' => [],
        ]));

        $publishedImagePaths = [];
        $result = app(ApplyEventSubmissionSnapshot::class)->execute($event, $submission, $publishedImagePaths);

        $this->assertSame([], $result['removed_assets']);
        $this->assertSame([], $result['published_paths']);
        $this->assertSame('Approved title', $event->fresh()->title);
        $this->assertSame('approved-title', $event->fresh()->slug);
        $this->assertSame('Approved description', $event->fresh()->description);
        $this->assertSame('Approved venue', $event->fresh()->location);
        $this->assertSame('Premium', $ticketType->fresh()->name);
        $this->assertSame(2500, $ticketType->fresh()->price);
        $this->assertSame(30, $ticketType->fresh()->capacity);
    }
}
