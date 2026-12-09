<?php

namespace App\Actions\V1\Booking;

use App\Enums\PaymentStatus;
use App\Models\Booking;

class FailPendingPayments
{
    public function execute(Booking $booking, string $failureReason): int
    {
        return $booking->payments()
            ->where('status', PaymentStatus::PENDING->value)
            ->update([
                'status' => PaymentStatus::FAILED->value,
                'failure_reason' => $failureReason,
            ]);
    }
}
