<?php

namespace Tests\Feature\Actions\V1\Event;

use App\Actions\V1\Event\GenerateUniqueEventSlug;
use Tests\Feature\Api\V1\Event\EventTestCase;

class GenerateUniqueEventSlugTest extends EventTestCase
{
    public function test_it_skips_the_current_event_and_suffixes_other_collisions(): void
    {
        $event = $this->makeEvent(attributes: ['slug' => 'summer-show']);
        $this->makeEvent(attributes: ['slug' => 'summer-show-1']);
        $action = $this->app->make(GenerateUniqueEventSlug::class);

        $this->assertSame('summer-show', $action->execute('summer-show', $event));
        $this->assertSame('summer-show-2', $action->execute('summer-show'));
    }
}
