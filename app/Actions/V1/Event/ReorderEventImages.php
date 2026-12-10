<?php

namespace App\Actions\V1\Event;

use App\Models\Event;
use App\Models\EventImage;
use App\Models\EventSubmission;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReorderEventImages
{
    public function __construct(
        private readonly LockEditableEvent $lockEditableEvent,
        private readonly FindPendingEventSubmission $findPendingSubmission,
        private readonly ResolveEventImageSubmission $resolveSubmission,
        private readonly GetEventSubmissionImageUlids $getSubmissionImageUlids,
        private readonly EnsureNoPendingEventSubmissionForAdmin $ensureNoPendingSubmission,
        private readonly AssertEventImageOrder $assertImageOrder
    ) {}

    /**
     * @param  array<string>  $imageUlids
     * @return array{event: Event, images: \Illuminate\Support\Collection<int, EventImage>, submission: ?EventSubmission}
     */
    public function execute(User $user, Event $event, array $imageUlids): array
    {
        return DB::transaction(function () use ($user, $event, $imageUlids): array {
            $lockedEvent = $this->lockEditableEvent->execute($event);
            $submission = $this->findPendingSubmission->execute($lockedEvent);

            if ($user->role->hasAdminAccess()) {
                $this->ensureNoPendingSubmission->execute($submission);
                $currentImages = $lockedEvent->publishedImages()->get();
                $this->assertImageOrder->execute(
                    $currentImages->pluck('ulid')->all(),
                    $imageUlids
                );

                foreach ($imageUlids as $position => $ulid) {
                    $currentImages->firstWhere('ulid', $ulid)->update(['position' => $position]);
                }

                return [
                    'event' => $lockedEvent->refresh()->load('publishedImages'),
                    'images' => $lockedEvent->publishedImages()->get(),
                    'submission' => null,
                ];
            }

            $submission = $this->resolveSubmission->execute($user, $lockedEvent, $submission);
            $currentImageUlids = $this->getSubmissionImageUlids->execute($submission, $lockedEvent);
            $this->assertImageOrder->execute($currentImageUlids, $imageUlids);
            $submission->snapshot = [
                ...$submission->snapshot,
                'images' => $imageUlids,
            ];
            $submission->submitted_at = now();
            $submission->save();

            return [
                'event' => $lockedEvent->refresh()->load('images'),
                'images' => $lockedEvent->images()->get(),
                'submission' => $submission->refresh()->setRelation(
                    'event',
                    $lockedEvent->refresh()->load('images')
                ),
            ];
        }, 3);
    }
}
