<?php

namespace App\Console\Commands;

use App\Actions\V1\Booking\ExpirePendingBookings;
use Illuminate\Console\Command;

class ExpireBookings extends Command
{
    protected $signature = 'bookings:expire';

    protected $description = 'Expire stale bookings and cancel bookings for ended events';

    public function handle(ExpirePendingBookings $expirePendingBookings): int
    {
        $count = $expirePendingBookings->execute();

        $this->info("Expired {$count} pending booking(s).");

        return self::SUCCESS;
    }
}
