<?php

namespace App\Console\Commands;

use App\Actions\V1\Event\FinalizeEndedEvents;
use Illuminate\Console\Command;

class FinalizeEndedEventsCommand extends Command
{
    protected $signature = 'events:finalize-ended';

    protected $description = 'Complete ended events and cancel expired event submissions';

    public function handle(FinalizeEndedEvents $finalizeEndedEvents): int
    {
        $result = $finalizeEndedEvents->execute();

        $this->info(sprintf(
            'Finalized %d event(s), cancelled %d submission(s), and released %d pending booking(s).',
            $result['events'],
            $result['submissions'],
            $result['bookings']
        ));

        return self::SUCCESS;
    }
}
