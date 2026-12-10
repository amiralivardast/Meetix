<?php

namespace App\Actions\V1\Event;

use App\Models\Event;
use App\Models\EventImage;
use App\Models\User;
use Illuminate\Http\UploadedFile;

class ManageEventImages
{
    public function __construct(
        private readonly AddEventImages $addImages,
        private readonly RemoveEventImage $removeImage,
        private readonly ReorderEventImages $reorderImages
    ) {}

    /**
     * @param  array<UploadedFile>  $files
     * @return array{event: Event, images: \Illuminate\Support\Collection<int, EventImage>, submission: ?\App\Models\EventSubmission}
     */
    public function append(User $user, Event $event, array $files): array
    {
        return $this->addImages->execute($user, $event, $files);
    }

    /**
     * @return array{event: Event, images: \Illuminate\Support\Collection<int, EventImage>, submission: ?\App\Models\EventSubmission}
     */
    public function remove(User $user, Event $event, EventImage $image): array
    {
        return $this->removeImage->execute($user, $event, $image);
    }

    /**
     * @param  array<string>  $imageUlids
     * @return array{event: Event, images: \Illuminate\Support\Collection<int, EventImage>, submission: ?\App\Models\EventSubmission}
     */
    public function reorder(User $user, Event $event, array $imageUlids): array
    {
        return $this->reorderImages->execute($user, $event, $imageUlids);
    }
}
