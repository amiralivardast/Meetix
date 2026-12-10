<?php

namespace Tests\Feature\Actions\V1\Event;

use App\Actions\V1\Event\ApplyEventSubmissionSnapshot;
use App\Actions\V1\Event\CleanupEventSubmissionImageFiles;
use App\Actions\V1\Event\EnsureEventSubmissionReviewable;
use App\Actions\V1\Event\RejectEventSubmission;
use App\Actions\V1\Event\ReviewEvent;
use App\Enums\EventStatus;
use App\Enums\EventSubmissionType;
use App\Enums\UserRole;
use App\Models\Event;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\Feature\Api\V1\Event\EventTestCase;

class ReviewEventCleanupTest extends EventTestCase
{
    public function test_failed_review_removes_already_published_image_copies_and_rolls_back_database_changes(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $submission = $this->makeSubmission($event, $owner, EventSubmissionType::CREATE);
        $path = "events/{$event->id}/staged-image.jpg";
        Storage::disk('local')->put($path, 'image contents');
        $publishedPath = "events/{$event->id}/copied-image.jpg";

        $applySnapshot = Mockery::mock(ApplyEventSubmissionSnapshot::class);
        $applySnapshot->shouldReceive('execute')
            ->once()
            ->andReturnUsing(function (Event $lockedEvent, $lockedSubmission, array &$publishedPaths) use ($publishedPath): array {
                Storage::disk('public')->put($publishedPath, 'image contents');
                $publishedPaths = [$publishedPath];

                throw new RuntimeException('Snapshot application failed after copying the image.');
            });
        $action = new ReviewEvent(
            app(EnsureEventSubmissionReviewable::class),
            $applySnapshot,
            app(RejectEventSubmission::class),
            app(CleanupEventSubmissionImageFiles::class)
        );

        try {
            $action->execute($submission, $admin, true);
            $this->fail('The snapshot failure should have been rethrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Snapshot application failed after copying the image.', $exception->getMessage());
        }

        Storage::disk('public')->assertMissing($publishedPath);
        Storage::disk('local')->assertExists($path);
        $this->assertSame(EventStatus::PENDING, $event->fresh()->status);
        $this->assertSame('pending', $submission->fresh()->status->value);
    }
}
