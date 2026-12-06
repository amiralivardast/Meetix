<?php

namespace App\Actions\V1\Event;

use App\Models\Event;
use Illuminate\Support\Str;

class UpdateEventDirectly
{
    public function __construct(
        private readonly SyncEventTicketTypes $syncTicketTypes,
        private readonly GenerateUniqueEventSlug $generateSlug
    ) {}

    public function execute(
        Event $event,
        array $data,
        ?array $ticketTypes
    ): Event {
        $this->updateSlug($data, $event);
        $event->update($data);

        if ($ticketTypes !== null) {
            $this->syncTicketTypes->execute($event, $ticketTypes);
        }

        return $event->refresh();
    }

    private function updateSlug(array &$data, Event $event): void
    {
        if (
            ! isset($data['title']) ||
            $data['title'] === $event->title
        ) {
            return;
        }

        $data['slug'] = $this->generateSlug->execute(
            Str::slug($data['title']),
            $event
        );
    }
}
