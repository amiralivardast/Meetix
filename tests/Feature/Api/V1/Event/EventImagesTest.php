<?php

namespace Tests\Feature\Api\V1\Event;

use App\Enums\EventSubmissionStatus;
use App\Enums\UserRole;
use App\Models\EventImage;
use App\Models\EventSubmission;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class EventImagesTest extends EventTestCase
{
    public function test_admin_can_create_an_event_with_multiple_images_and_first_is_primary(): void
    {
        Storage::fake('public');
        $this->actingAs($this->makeUser(UserRole::ADMIN));
        $payload = $this->validEventPayload();
        $payload['images'] = [
            UploadedFile::fake()->image('first.png'),
            UploadedFile::fake()->image('second.jpg'),
        ];

        $response = $this->post('/api/v1/events', $payload)
            ->assertCreated()
            ->assertJsonPath('data.relationships.images.0.position', 0)
            ->assertJsonPath('data.relationships.images.0.is_primary', true)
            ->assertJsonPath('data.relationships.images.1.position', 1)
            ->assertJsonPath('data.relationships.images.1.is_primary', false);

        $eventId = $response->json('data.id');
        $images = EventImage::query()->where('event_id', $eventId)->orderBy('position')->get();

        $this->assertCount(2, $images);
        $this->assertDatabaseCount('event_submissions', 0);
        $this->assertSame(
            $response->json('data.relationships.images.0.url'),
            $response->json('data.attributes.image_url')
        );
        Storage::disk('public')->assertExists($images[0]->path);
        Storage::disk('public')->assertExists($images[1]->path);
    }

    public function test_organizer_created_event_images_stay_private_until_the_submission_is_approved(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $payload = $this->validEventPayload();
        $payload['images'] = [UploadedFile::fake()->image('proposed-image.png')];
        $this->actingAs($organizer);

        $response = $this->post('/api/v1/events', $payload)
            ->assertCreated()
            ->assertJsonPath('submission.attributes.snapshot.images.0.is_primary', true);

        $submission = EventSubmission::findOrFail($response->json('submission.id'));
        $image = EventImage::query()
            ->where('event_submission_id', $submission->id)
            ->firstOrFail();
        $previewUrl = $response->json('submission.attributes.snapshot.images.0.url');

        Storage::disk('local')->assertExists($image->path);
        Storage::disk('public')->assertMissing($image->path);
        $this->get($previewUrl)->assertOk();
        $this->actingAs($this->makeUser(UserRole::ORGANIZER))
            ->get($previewUrl)
            ->assertForbidden();
        $this->actingAs($this->makeUser(UserRole::ADMIN))
            ->get($previewUrl)
            ->assertOk();

        $this->actingAs($this->makeUser(UserRole::ADMIN))
            ->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/approve")
            ->assertOk();

        Storage::disk('public')->assertExists($image->path);
        Storage::disk('local')->assertMissing($image->path);
        $this->assertDatabaseHas('event_images', [
            'id' => $image->id,
            'event_submission_id' => null,
        ]);
    }

    public function test_organizer_image_addition_remains_pending_until_approved(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $organizer);
        $existing = $this->makeEventImage($event, 0);
        Storage::disk('public')->put($existing->path, 'existing image');
        $this->actingAs($organizer);

        $response = $this->post("/api/v1/events/{$event->slug}/images", [
            'images' => [UploadedFile::fake()->image('new-image.png')],
        ])
            ->assertAccepted()
            ->assertJsonPath('message', 'Event image changes submitted for review.')
            ->assertJsonPath('data.attributes.snapshot.images.0.ulid', $existing->ulid)
            ->assertJsonPath('data.attributes.snapshot.images.1.position', 1);

        $submission = EventSubmission::findOrFail($response->json('data.id'));
        $newImageUlid = $submission->snapshot['images'][1];
        $newImage = EventImage::query()->where('ulid', $newImageUlid)->firstOrFail();

        $this->assertSame(EventSubmissionStatus::PENDING, $submission->status);
        $this->assertDatabaseHas('event_images', [
            'ulid' => $existing->ulid,
            'event_submission_id' => null,
        ]);
        $this->assertDatabaseHas('event_images', [
            'ulid' => $newImageUlid,
            'event_submission_id' => $submission->id,
        ]);
        Storage::disk('public')->assertMissing($newImage->path);
        Storage::disk('local')->assertExists($newImage->path);

        $previewUrl = $response->json('data.attributes.snapshot.images.1.url');
        $this->get($previewUrl)->assertOk();
        $this->actingAs($this->makeUser(UserRole::ORGANIZER))
            ->get($previewUrl)
            ->assertForbidden();

        $this->actingAs($this->makeUser(UserRole::ADMIN))
            ->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/approve")
            ->assertOk();

        $this->assertDatabaseHas('event_images', [
            'ulid' => $newImageUlid,
            'event_submission_id' => null,
            'position' => 1,
        ]);
        Storage::disk('public')->assertExists($newImage->path);
        Storage::disk('local')->assertMissing($newImage->path);
    }

    public function test_organizer_cannot_add_images_that_would_exceed_the_event_limit(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $organizer);

        foreach (range(0, 3) as $position) {
            $this->makeEventImage($event, $position);
        }

        $this->actingAs($organizer)
            ->post("/api/v1/events/{$event->slug}/images", [
                'images' => [
                    UploadedFile::fake()->image('fifth.png'),
                    UploadedFile::fake()->image('sixth.png'),
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'EVENT_IMAGE_LIMIT_EXCEEDED')
            ->assertJsonPath('errors.0.details.fields.images.0', 'The event image limit has been reached.');

        $this->assertDatabaseCount('event_images', 4);
        $this->assertDatabaseCount('event_submissions', 0);
        Storage::disk('public')->assertDirectoryEmpty('events/'.$event->getKey());
        Storage::disk('local')->assertDirectoryEmpty('events/'.$event->getKey());
    }

    public function test_image_larger_than_two_megabytes_is_rejected_without_storage(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $organizer);
        $this->actingAs($organizer);

        $this->post("/api/v1/events/{$event->slug}/images", [
            'images' => [UploadedFile::fake()->image('large.png')->size(2049)],
        ])
            ->assertUnprocessable()
            ->assertApiValidationErrors('images.0');

        $this->assertDatabaseCount('event_images', 0);
        $this->assertDatabaseCount('event_submissions', 0);
        Storage::disk('public')->assertDirectoryEmpty('events/'.$event->getKey());
        Storage::disk('local')->assertDirectoryEmpty('events/'.$event->getKey());
    }

    public function test_organizer_image_reordering_and_removal_apply_only_after_approval(): void
    {
        Storage::fake('public');
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(owner: $organizer);
        $images = collect(range(0, 2))->map(function (int $position) use ($event) {
            $image = $this->makeEventImage($event, $position);
            Storage::disk('public')->put($image->path, "image {$position}");

            return $image;
        });
        $this->actingAs($organizer);

        $reorderResponse = $this->putJson("/api/v1/events/{$event->slug}/images/order", [
            'image_ulids' => [
                $images[2]->ulid,
                $images[0]->ulid,
                $images[1]->ulid,
            ],
        ])
            ->assertAccepted()
            ->assertJsonPath('data.attributes.snapshot.images.0.ulid', $images[2]->ulid)
            ->assertJsonPath('data.attributes.snapshot.images.0.is_primary', true);

        $reorderSubmission = EventSubmission::findOrFail($reorderResponse->json('data.id'));
        $this->assertSame(0, $images[0]->fresh()->position);
        $this->assertSame(2, $images[2]->fresh()->position);

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/event-submissions/{$reorderSubmission->ulid}/approve")
            ->assertOk();

        $this->assertSame(0, $images[2]->fresh()->position);
        $this->assertSame(1, $images[0]->fresh()->position);
        $this->assertSame(2, $images[1]->fresh()->position);

        $this->actingAs($organizer)
            ->deleteJson("/api/v1/events/{$event->slug}/images/{$images[2]->ulid}")
            ->assertAccepted()
            ->assertJsonPath('message', 'Event image changes submitted for review.');

        $removeSubmission = EventSubmission::query()
            ->where('event_id', $event->id)
            ->where('status', EventSubmissionStatus::PENDING)
            ->firstOrFail();

        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/event-submissions/{$removeSubmission->ulid}/approve")
            ->assertOk();

        $this->assertDatabaseMissing('event_images', ['id' => $images[2]->id]);
        $this->assertSame(0, $images[0]->fresh()->position);
        $this->assertSame(1, $images[1]->fresh()->position);
        Storage::disk('public')->assertMissing($images[2]->path);
    }

    public function test_rejected_image_submission_removes_staged_files_and_preserves_live_gallery(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(owner: $organizer);
        $existing = $this->makeEventImage($event, 0);
        Storage::disk('public')->put($existing->path, 'existing image');
        $this->actingAs($organizer);

        $response = $this->post("/api/v1/events/{$event->slug}/images", [
            'images' => [UploadedFile::fake()->image('proposed.png')],
        ])->assertAccepted();

        $submission = EventSubmission::findOrFail($response->json('data.id'));
        $stagedImage = EventImage::query()
            ->where('event_submission_id', $submission->id)
            ->firstOrFail();
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/reject", [
                'rejection_reason' => 'Image is unsuitable.',
            ])
            ->assertOk();

        $this->assertDatabaseMissing('event_images', ['id' => $stagedImage->id]);
        $this->assertDatabaseHas('event_images', [
            'id' => $existing->id,
            'event_submission_id' => null,
        ]);
        Storage::disk('local')->assertMissing($stagedImage->path);
        Storage::disk('public')->assertMissing($stagedImage->path);
        Storage::disk('public')->assertExists($existing->path);
    }

    public function test_cancelling_an_event_removes_pending_images_but_keeps_approved_images(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $organizer);
        $existing = $this->makeEventImage($event, 0);
        Storage::disk('public')->put($existing->path, 'existing image');
        $this->actingAs($organizer);

        $response = $this->post("/api/v1/events/{$event->slug}/images", [
            'images' => [UploadedFile::fake()->image('proposed.png')],
        ])->assertAccepted();
        $submission = EventSubmission::findOrFail($response->json('data.id'));
        $pendingImage = EventImage::query()
            ->where('event_submission_id', $submission->id)
            ->firstOrFail();

        $this->deleteJson("/api/v1/events/{$event->slug}")
            ->assertOk();

        $this->assertDatabaseMissing('event_images', ['id' => $pendingImage->id]);
        $this->assertDatabaseHas('event_images', [
            'id' => $existing->id,
            'event_submission_id' => null,
        ]);
        $this->assertSame(EventSubmissionStatus::CANCELLED, $submission->fresh()->status);
        Storage::disk('local')->assertMissing($pendingImage->path);
        Storage::disk('public')->assertExists($existing->path);
    }

    public function test_admin_can_manage_published_images_immediately(): void
    {
        Storage::fake('public');
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent();
        $existing = $this->makeEventImage($event, 0);
        Storage::disk('public')->put($existing->path, 'existing image');
        $this->actingAs($admin);

        $response = $this->post("/api/v1/events/{$event->slug}/images", [
            'images' => [UploadedFile::fake()->image('added.png')],
        ])
            ->assertOk()
            ->assertJsonPath('data.images.1.position', 1);

        $addedUlid = $response->json('data.images.1.ulid');
        $addedImage = EventImage::query()->where('ulid', $addedUlid)->firstOrFail();
        $this->assertNull($addedImage->event_submission_id);

        $this->deleteJson("/api/v1/events/{$event->slug}/images/{$existing->ulid}")
            ->assertOk()
            ->assertJsonPath('data.images.0.ulid', $addedUlid)
            ->assertJsonPath('data.images.0.is_primary', true);

        $this->assertDatabaseMissing('event_images', ['id' => $existing->id]);
        $this->assertSame(0, $addedImage->fresh()->position);
        Storage::disk('public')->assertMissing($existing->path);
        $this->assertDatabaseCount('event_submissions', 0);
    }

    public function test_organizer_cannot_reorder_a_gallery_with_missing_or_duplicate_images(): void
    {
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $organizer);
        $first = $this->makeEventImage($event, 0);
        $second = $this->makeEventImage($event, 1);
        $this->actingAs($organizer);

        foreach ([[$first->ulid], [$first->ulid, $first->ulid]] as $imageUlids) {
            $this->putJson("/api/v1/events/{$event->slug}/images/order", [
                'image_ulids' => $imageUlids,
            ])
                ->assertUnprocessable()
                ->assertJsonPath('errors.0.code', 'EVENT_IMAGE_ORDER_INVALID');
        }

        $this->assertSame(0, $first->fresh()->position);
        $this->assertSame(1, $second->fresh()->position);
        $this->assertDatabaseCount('event_submissions', 0);
    }

    public function test_admin_cannot_change_images_while_a_submission_is_pending(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $organizer);
        $this->makeSubmission($event, $organizer);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->postJson("/api/v1/events/{$event->slug}/images", [
            'images' => [UploadedFile::fake()->image('blocked.png')],
        ])
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'PENDING_SUBMISSION_MUST_BE_RESOLVED');

        $this->assertDatabaseCount('event_images', 0);
        $this->assertDatabaseCount('event_submissions', 1);
    }

    public function test_missing_event_image_returns_the_domain_not_found_code(): void
    {
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $organizer);
        $this->actingAs($organizer);

        $this->deleteJson("/api/v1/events/{$event->slug}/images/01arz3ndektsv4rrffq69g5fav")
            ->assertNotFound()
            ->assertJsonPath('errors.0.code', 'NOT_FOUND');
    }

    public function test_pending_event_image_with_a_missing_file_returns_event_image_not_found(): void
    {
        Storage::fake('local');
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $organizer);
        $submission = $this->makeSubmission($event, $organizer);
        $image = $this->makeEventImage($event, 0, $submission);
        $this->actingAs($organizer);

        $this->getJson(route('api.v1.event-images.show', $image->ulid))
            ->assertNotFound()
            ->assertJsonPath('errors.0.code', 'EVENT_IMAGE_NOT_FOUND');
    }
}
